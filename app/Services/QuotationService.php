<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Costing;
use App\Models\Enquiry;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Setting;
use App\Models\Style;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

/**
 * Quotations: price offers to a buyer, built from the styles of an enquiry.
 *
 * Policy (also in docs/ASSUMPTIONS.md):
 *  - A quotation line covers one style. Quantity defaults to the style's quantity and the unit price to
 *    the cost sheet's price per piece; both can be overridden while the quotation is a draft. If a style
 *    has no cost sheet, a price must be typed in.
 *  - draft -> sent -> accepted | rejected. A draft can be edited; a sent quotation cannot. Only one
 *    quotation per enquiry may be waiting for an answer at a time.
 *  - The buyer (portal) or staff (recording an answer received by phone or email) decides. An expired
 *    quotation (valid_until passed) can no longer be accepted; send a new one.
 *  - Accepting is not ordering. Staff then convert an accepted quotation into one order. Conversion
 *    creates a hidden, made-to-order product per style at the quoted price and places the order through
 *    OrderService, so the normal MOQ rule applies, unless staff give a written reason to override it, and a conversion that fails changes nothing.
 *  - Prices are in BDT with 2 decimals; line total = quantity x unit price; quotation total = sum of lines.
 *
 * Callers must authorize first; this class contains no permission checks.
 */
class QuotationService
{
    use CleansInput;

    public const MAX_VALIDITY_DAYS = 180;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MerchandisingNumberGenerator $numbers,
        private readonly OrderService $orders,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data  valid_until, notes?, items[style_id, quantity?, unit_price?]
     *
     * @throws ValidationException
     */
    public function createDraft(Enquiry $enquiry, array $data, User $actor): Quotation
    {
        return DB::transaction(function () use ($enquiry, $data, $actor) {
            $enquiry = $this->lockOpen($enquiry);
            $clean = $this->validate($enquiry, $data);

            $quotation = new Quotation(['valid_until' => $clean['valid_until'], 'notes' => $clean['notes']]);
            $quotation->forceFill([
                'quotation_number' => $this->numbers->quotation(),
                'enquiry_id' => $enquiry->id,
                'customer_id' => $enquiry->customer_id,
                'status' => Quotation::STATUS_DRAFT,
                'total' => $clean['total'],
                'created_by' => $actor->id,
            ])->save();

            $this->writeItems($quotation, $clean['items']);

            $this->audit->log('quotation.created', $quotation, [
                'quotation_number' => $quotation->quotation_number,
                'enquiry_number' => $enquiry->enquiry_number,
                'total' => $clean['total'],
            ], $actor);

            return $quotation;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function updateDraft(Quotation $quotation, array $data, User $actor): Quotation
    {
        return DB::transaction(function () use ($quotation, $data, $actor) {
            $quotation = $this->lock($quotation);

            if (! $quotation->isDraft()) {
                throw ValidationException::withMessages(['quotation' => 'Only a draft quotation can be edited.']);
            }

            $enquiry = $this->lockOpen(Enquiry::query()->findOrFail($quotation->enquiry_id));
            $clean = $this->validate($enquiry, $data);

            $quotation->fill(['valid_until' => $clean['valid_until'], 'notes' => $clean['notes']]);
            $quotation->forceFill(['total' => $clean['total']])->save();

            $quotation->items()->delete();
            $this->writeItems($quotation, $clean['items']);

            $this->audit->log('quotation.updated', $quotation, [
                'quotation_number' => $quotation->quotation_number,
                'total' => $clean['total'],
            ], $actor);

            return $quotation;
        });
    }

    /** @throws ValidationException */
    public function send(Quotation $quotation, User $actor): Quotation
    {
        $sent = DB::transaction(function () use ($quotation, $actor) {
            $quotation = $this->lock($quotation);

            if (! $quotation->isDraft()) {
                throw ValidationException::withMessages(['quotation' => 'Only a draft quotation can be sent.']);
            }

            $enquiry = $this->lockOpen(Enquiry::query()->findOrFail($quotation->enquiry_id));

            if (! $quotation->items()->exists()) {
                throw ValidationException::withMessages(['quotation' => 'Add at least one line before sending.']);
            }

            if ($quotation->valid_until->lt(today())) {
                throw ValidationException::withMessages(['valid_until' => 'The validity date has already passed. Edit the quotation first.']);
            }

            $waiting = Quotation::query()
                ->where('enquiry_id', $enquiry->id)
                ->where('status', Quotation::STATUS_SENT)
                ->where('id', '!=', $quotation->id)
                ->exists();

            if ($waiting) {
                throw ValidationException::withMessages(['quotation' => 'Another quotation for this enquiry is still waiting for an answer. Record its outcome first.']);
            }

            $quotation->forceFill(['status' => Quotation::STATUS_SENT, 'sent_at' => now()])->save();
            $enquiry->forceFill(['status' => Enquiry::STATUS_QUOTED])->save();

            $this->audit->log('quotation.sent', $quotation, [
                'quotation_number' => $quotation->quotation_number,
                'total' => (string) $quotation->total,
            ], $actor);

            return $quotation;
        });

        // After the transaction, so a mail problem can never undo the send.
        $id = $sent->id;
        DB::afterCommit(function () use ($id): void {
            $fresh = Quotation::query()->with('customer')->find($id);

            if ($fresh !== null) {
                app(Notifier::class)->quotationSent($fresh);
            }
        });

        return $sent;
    }

    /**
     * Record the answer to a sent quotation.
     *
     * @param  'accepted'|'rejected'  $decision
     * @param  'customer'|'staff'  $source
     *
     * @throws ValidationException
     */
    public function decide(Quotation $quotation, string $decision, string $source, mixed $note, User $actor): Quotation
    {
        if (! in_array($decision, [Quotation::STATUS_ACCEPTED, Quotation::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages(['decision' => 'Choose accept or reject.']);
        }

        return DB::transaction(function () use ($quotation, $decision, $source, $note, $actor) {
            $quotation = $this->lock($quotation);

            if ($quotation->isExpired()) {
                throw ValidationException::withMessages(['quotation' => 'This quotation expired on '.$quotation->valid_until->format('d M Y').'. Ask for a new one.']);
            }

            if (! $quotation->isSent()) {
                throw ValidationException::withMessages(['quotation' => 'This quotation is not waiting for an answer.']);
            }

            $enquiry = Enquiry::query()->whereKey($quotation->enquiry_id)->lockForUpdate()->firstOrFail();

            $quotation->forceFill([
                'status' => $decision,
                'decided_at' => now(),
                'decision_source' => $source === 'staff' ? 'staff' : 'customer',
                'decision_note' => $this->text($note, 255),
            ])->save();

            // Rejected: the enquiry goes back to review so a revised quotation can follow.
            $enquiry->forceFill([
                'status' => $decision === Quotation::STATUS_ACCEPTED ? Enquiry::STATUS_ACCEPTED : Enquiry::STATUS_IN_REVIEW,
            ])->save();

            $this->audit->log('quotation.'.$decision, $quotation, [
                'quotation_number' => $quotation->quotation_number,
                'source' => $quotation->decision_source,
            ], $actor);

            return $quotation;
        });
    }

    /**
     * Turn an accepted quotation into an order.
     *
     * @param  array<string, mixed>  $data  delivery_address, contact_number, requested_date, customer_name?, notes?
     *
     * @throws ValidationException
     */
    public function convertToOrder(Quotation $quotation, array $data, User $actor): Order
    {
        return DB::transaction(function () use ($quotation, $data, $actor) {
            $quotation = $this->lock($quotation);

            if (! $quotation->canConvert()) {
                throw ValidationException::withMessages(['quotation' => 'Only an accepted quotation that has not been ordered yet can be converted.']);
            }

            $customer = User::query()->findOrFail($quotation->customer_id);
            $enquiry = Enquiry::query()->whereKey($quotation->enquiry_id)->lockForUpdate()->firstOrFail();
            $items = $quotation->items()->with('style.costing')->get();

            // A style accepted below the MOQ needs an explicit staff decision with a written reason.
            $moq = Setting::moq();
            $belowMoq = $items->contains(fn ($item) => $item->quantity < $moq);
            $reason = trim((string) ($data['below_moq_reason'] ?? ''));

            if ($belowMoq && $reason === '') {
                throw ValidationException::withMessages([
                    'below_moq_reason' => "A quoted quantity is below the minimum order quantity of {$moq}. Enter a reason to convert it anyway.",
                ]);
            }

            $category = $this->customStylesCategory();
            $lines = [];
            $factoryIds = [];

            foreach ($items as $n => $item) {
                $product = $this->createStyleProduct($quotation, $item, $category, $n + 1);
                $lines[] = ['product_id' => $product->id, 'quantity' => $item->quantity];

                if ($item->style?->costing?->supplier_id !== null) {
                    $factoryIds[] = (int) $item->style->costing->supplier_id;
                }
            }

            $order = $this->orders->place($customer, [
                'customer_name' => $data['customer_name'] ?? $customer->name,
                'delivery_address' => $data['delivery_address'] ?? null,
                'contact_number' => $data['contact_number'] ?? null,
                'requested_date' => $data['requested_date'] ?? null,
                'notes' => $data['notes'] ?? 'From quotation '.$quotation->quotation_number,
                'items' => $lines,
            ], $actor, $belowMoq);

            // One factory across all styles: assign it. Mixed or none: staff choose on the order page.
            $unique = array_values(array_unique($factoryIds));

            if (count($unique) === 1 && count($factoryIds) === $items->count()) {
                $order->forceFill(['factory_id' => $unique[0]])->save();
            }

            $quotation->forceFill(['order_id' => $order->id])->save();
            $enquiry->forceFill(['status' => Enquiry::STATUS_CONVERTED])->save();

            $this->audit->log('quotation.converted', $quotation, [
                'quotation_number' => $quotation->quotation_number,
                'order_number' => $order->order_number,
                'lines' => count($lines),
                'moq_override' => $belowMoq,
                'moq_override_reason' => $belowMoq ? mb_substr($reason, 0, 255) : null,
            ], $actor);

            return $order;
        });
    }

    // ----- Internals -----

    /**
     * @param  array<string, mixed>  $data
     * @return array{valid_until: string, notes: ?string, items: array<int, array<string, mixed>>, total: string}
     */
    private function validate(Enquiry $enquiry, array $data): array
    {
        $errors = [];

        $until = $this->parseDate($data['valid_until'] ?? today()->addDays(14)->toDateString(), 'valid_until', $errors);

        if ($until === null && ! isset($errors['valid_until'])) {
            $errors['valid_until'] = 'Enter the date until which the offer is valid.';
        } elseif ($until !== null) {
            if ($until->lt(today())) {
                $errors['valid_until'] = 'The validity date cannot be in the past.';
            } elseif ($until->gt(today()->addDays(self::MAX_VALIDITY_DAYS))) {
                $errors['valid_until'] = 'A quotation can be valid for at most '.self::MAX_VALIDITY_DAYS.' days.';
            }
        }

        $styles = Style::query()->where('enquiry_id', $enquiry->id)->with('costing')->get()->keyBy('id');
        $rows = array_values(array_filter((array) ($data['items'] ?? []), 'is_array'));
        $items = [];
        $seen = [];
        $total = '0.00';

        if ($rows === []) {
            $errors['items'] = 'Add at least one line.';
        }

        foreach ($rows as $i => $row) {
            $style = $styles->get((int) ($row['style_id'] ?? 0));
            $before = count($errors);

            if ($style === null) {
                $errors["items.{$i}.style_id"] = 'That style does not belong to this enquiry.';

                continue;
            }

            if (isset($seen[$style->id])) {
                $errors["items.{$i}.style_id"] = 'Each style can appear only once.';

                continue;
            }

            $seen[$style->id] = true;

            $qty = trim((string) ($row['quantity'] ?? '')) === ''
                ? (int) $style->quantity
                : $this->positiveInt($row['quantity'], "items.{$i}.quantity", $errors, EnquiryService::MAX_QUANTITY);

            $rawPrice = trim((string) ($row['unit_price'] ?? ''));

            if ($rawPrice === '') {
                $costing = $style->costing;

                if ($costing === null || ! Money::isPositive((string) $costing->price_per_piece)) {
                    $errors["items.{$i}.unit_price"] = "Enter a price for {$style->name}, or save its cost sheet first.";
                    $price = null;
                } else {
                    $price = (string) $costing->price_per_piece;
                }
            } else {
                $price = $this->positiveAmount($rawPrice, "items.{$i}.unit_price", $errors, 'unit price');
            }

            if (count($errors) > $before || $qty === null || $price === null) {
                continue;
            }

            try {
                $line = Money::mul($price, $qty);
                $total = Money::add($total, $line);
            } catch (InvalidArgumentException|OverflowException) {
                $errors["items.{$i}.unit_price"] = 'This line total is too large.';

                continue;
            }

            $items[] = [
                'style_id' => $style->id,
                'description' => Str::limit($style->name.' ('.$style->garmentLabel().')', 200, ''),
                'quantity' => $qty,
                'unit_price' => $price,
                'line_total' => $line,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'valid_until' => $until->toDateString(),
            'notes' => $this->text($data['notes'] ?? null, 2000),
            'items' => $items,
            'total' => $total,
        ];
    }

    /** @param  array<int, array<string, mixed>>  $items */
    private function writeItems(Quotation $quotation, array $items): void
    {
        foreach ($items as $row) {
            $item = new QuotationItem($row);
            $item->forceFill(['quotation_id' => $quotation->id])->save();
        }
    }

    private function lock(Quotation $quotation): Quotation
    {
        return Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
    }

    /** The enquiry must still be open for quoting (new, in review or quoted). */
    private function lockOpen(Enquiry $enquiry): Enquiry
    {
        $enquiry = Enquiry::query()->whereKey($enquiry->id)->lockForUpdate()->firstOrFail();

        if (! $enquiry->isOpen()) {
            throw ValidationException::withMessages(['enquiry' => 'This enquiry is '.strtolower($enquiry->statusLabel()).', so it can no longer be quoted.']);
        }

        return $enquiry;
    }

    /** A hidden category that holds buyer-specific style products. */
    private function customStylesCategory(): Category
    {
        $category = Category::query()->where('slug', 'custom-styles')->first();

        if ($category !== null) {
            return $category;
        }

        $category = new Category;
        $category->forceFill([
            'name' => 'Custom styles',
            'slug' => 'custom-styles',
            'description' => 'Buyer-specific styles created from accepted quotations. Not shown in the catalogue.',
            'is_active' => false,
            'sort_order' => 9999,
        ])->save();

        return $category;
    }

    private function createStyleProduct(Quotation $quotation, QuotationItem $item, Category $category, int $n): Product
    {
        $sku = 'ST-'.$quotation->quotation_number.'-'.$n;

        $product = new Product([
            'category_id' => $category->id,
            'sku' => $sku,
            'name' => Str::limit((string) ($item->style?->name ?? $item->description), 150, ''),
            'slug' => Str::slug($sku),
            'description' => $item->style?->description,
            'unit_price' => $item->unit_price,
            'is_active' => true,
            'is_listed' => false,
            'is_made_to_order' => true,
        ]);
        $product->save();

        return $product;
    }
}
