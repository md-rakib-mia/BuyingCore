<?php

namespace App\Services;

use App\Models\Enquiry;
use App\Models\Quotation;
use App\Models\Style;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enquiries and their styles: the start of the merchandising flow.
 *
 * Policy (also in docs/ASSUMPTIONS.md):
 *  - A buyer (customer) submits an enquiry in the portal, or staff enters one on the buyer's behalf.
 *  - An enquiry lists 1 to 20 styles (garment, fabric, colours, sizes, quantity, optional target price).
 *  - Staff can edit the request and its styles while it is New or In review. Once a quotation has been
 *    sent the request is frozen, so the buyer is never quoted for something that silently changed.
 *  - A style that already has a cost sheet, a sample or a quotation line cannot be deleted.
 *  - No MOQ is enforced here: it applies when a quotation becomes an order.
 *
 * Callers must authorize first; this class contains no permission checks.
 */
class EnquiryService
{
    use CleansInput;

    public const MAX_STYLES = 20;
    public const MAX_QUANTITY = 1_000_000;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MerchandisingNumberGenerator $numbers,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data  title, description, target_date, styles[]
     *
     * @throws ValidationException
     */
    public function create(User $customer, array $data, User $actor, string $source = Enquiry::SOURCE_PORTAL): Enquiry
    {
        $errors = [];

        if (! $customer->isCustomer() || ! $customer->is_active) {
            $errors['customer_id'] = 'Choose an active customer.';
        }

        $header = $this->validateHeader($data, $errors);

        $rows = array_values(array_filter((array) ($data['styles'] ?? []), 'is_array'));
        $styles = [];

        if ($rows === []) {
            $errors['styles'] = 'Add at least one style.';
        } elseif (count($rows) > self::MAX_STYLES) {
            $errors['styles'] = 'An enquiry can have at most '.self::MAX_STYLES.' styles.';
        } else {
            foreach ($rows as $i => $row) {
                $clean = $this->validateStyle($row, "styles.{$i}", $errors);

                if ($clean !== null) {
                    $styles[] = $clean;
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($customer, $header, $styles, $actor, $source) {
            $enquiry = new Enquiry($header);
            $enquiry->forceFill([
                'enquiry_number' => $this->numbers->enquiry(),
                'customer_id' => $customer->id,
                'status' => Enquiry::STATUS_NEW,
                'source' => $source === Enquiry::SOURCE_STAFF ? Enquiry::SOURCE_STAFF : Enquiry::SOURCE_PORTAL,
                'created_by' => $actor->id,
            ])->save();

            foreach ($styles as $style) {
                $enquiry->styles()->create($style);
            }

            $this->audit->log('enquiry.created', $enquiry, [
                'enquiry_number' => $enquiry->enquiry_number,
                'styles' => count($styles),
                'source' => $enquiry->source,
            ], $actor);

            return $enquiry;
        });
    }

    /**
     * @param  array<string, mixed>  $data  title, description, target_date
     *
     * @throws ValidationException
     */
    public function update(Enquiry $enquiry, array $data, User $actor): Enquiry
    {
        $errors = [];
        $header = $this->validateHeader($data, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($enquiry, $header, $actor) {
            $enquiry = $this->lockEditable($enquiry);
            $enquiry->fill($header)->save();

            $this->audit->log('enquiry.updated', $enquiry, ['enquiry_number' => $enquiry->enquiry_number], $actor);

            return $enquiry;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function addStyle(Enquiry $enquiry, array $data, User $actor): Style
    {
        $errors = [];
        $clean = $this->validateStyle($data, '', $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($enquiry, $clean, $actor) {
            $enquiry = $this->lockEditable($enquiry);

            if ($enquiry->styles()->count() >= self::MAX_STYLES) {
                throw ValidationException::withMessages(['styles' => 'An enquiry can have at most '.self::MAX_STYLES.' styles.']);
            }

            $style = $enquiry->styles()->create($clean);

            $this->audit->log('style.added', $style, ['enquiry_number' => $enquiry->enquiry_number, 'name' => $style->name], $actor);

            return $style;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function updateStyle(Style $style, array $data, User $actor): Style
    {
        $errors = [];
        $clean = $this->validateStyle($data, '', $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($style, $clean, $actor) {
            $this->lockEditable(Enquiry::query()->findOrFail($style->enquiry_id));

            $style = Style::query()->whereKey($style->id)->lockForUpdate()->firstOrFail();
            $style->fill($clean)->save();

            $this->audit->log('style.updated', $style, ['name' => $style->name], $actor);

            return $style;
        });
    }

    /** @throws ValidationException */
    public function deleteStyle(Style $style, User $actor): void
    {
        DB::transaction(function () use ($style, $actor) {
            $enquiry = $this->lockEditable(Enquiry::query()->findOrFail($style->enquiry_id));
            $style = Style::query()->whereKey($style->id)->lockForUpdate()->firstOrFail();

            if ($style->costing()->exists() || $style->samples()->exists() || $style->quotationItems()->exists()) {
                throw ValidationException::withMessages(['style' => 'This style already has a cost sheet, sample or quotation line, so it cannot be deleted.']);
            }

            if ($enquiry->styles()->count() <= 1) {
                throw ValidationException::withMessages(['style' => 'An enquiry needs at least one style.']);
            }

            $name = $style->name;
            $style->delete();

            $this->audit->log('style.deleted', $enquiry, ['enquiry_number' => $enquiry->enquiry_number, 'name' => $name], $actor);
        });
    }

    /** New -> In review. A no-op for any other status. */
    public function markInReview(Enquiry $enquiry, User $actor): Enquiry
    {
        return DB::transaction(function () use ($enquiry, $actor) {
            $enquiry = Enquiry::query()->whereKey($enquiry->id)->lockForUpdate()->firstOrFail();

            if ($enquiry->status === Enquiry::STATUS_NEW) {
                $enquiry->forceFill(['status' => Enquiry::STATUS_IN_REVIEW])->save();
                $this->audit->log('enquiry.in_review', $enquiry, ['enquiry_number' => $enquiry->enquiry_number], $actor);
            }

            return $enquiry;
        });
    }

    /**
     * Close (staff) or withdraw (buyer) an enquiry. Any quotation still waiting for an answer is rejected.
     *
     * @throws ValidationException
     */
    public function close(Enquiry $enquiry, mixed $reason, User $actor): Enquiry
    {
        $why = $this->text($reason, 255);

        if ($why === null) {
            throw ValidationException::withMessages(['reason' => 'Enter a reason.']);
        }

        return DB::transaction(function () use ($enquiry, $why, $actor) {
            $enquiry = Enquiry::query()->whereKey($enquiry->id)->lockForUpdate()->firstOrFail();

            if (in_array($enquiry->status, [Enquiry::STATUS_CONVERTED, Enquiry::STATUS_CLOSED], true)) {
                throw ValidationException::withMessages(['enquiry' => 'This enquiry is already '.strtolower($enquiry->statusLabel()).'.']);
            }

            Quotation::query()
                ->where('enquiry_id', $enquiry->id)
                ->where('status', Quotation::STATUS_SENT)
                ->get()
                ->each(function (Quotation $quotation) use ($actor) {
                    $quotation->forceFill([
                        'status' => Quotation::STATUS_REJECTED,
                        'decided_at' => now(),
                        'decision_source' => 'staff',
                        'decision_note' => 'Enquiry closed',
                    ])->save();
                });

            $enquiry->forceFill(['status' => Enquiry::STATUS_CLOSED, 'closed_reason' => $why])->save();

            $this->audit->log('enquiry.closed', $enquiry, ['enquiry_number' => $enquiry->enquiry_number, 'reason' => $why], $actor);

            return $enquiry;
        });
    }

    // ----- Internals -----

    private function lockEditable(Enquiry $enquiry): Enquiry
    {
        $enquiry = Enquiry::query()->whereKey($enquiry->id)->lockForUpdate()->firstOrFail();

        if (! $enquiry->isEditable()) {
            throw ValidationException::withMessages(['enquiry' => 'This enquiry can no longer be edited because it has been '.strtolower($enquiry->statusLabel()).'.']);
        }

        return $enquiry;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $errors
     * @return array{title: string, description: ?string, target_date: ?string}
     */
    private function validateHeader(array $data, array &$errors): array
    {
        $title = $this->text($data['title'] ?? null, 150);

        if ($title === null) {
            $errors['title'] = 'Enter a short title for the enquiry.';
        }

        $target = $this->parseDate($data['target_date'] ?? null, 'target_date', $errors);

        if ($target !== null && $target->lt(today())) {
            $errors['target_date'] = 'The target date cannot be in the past.';
        }

        return [
            'title' => (string) $title,
            'description' => $this->text($data['description'] ?? null, 4000),
            'target_date' => $target?->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $errors
     * @return array<string, mixed>|null
     */
    private function validateStyle(array $row, string $prefix, array &$errors): ?array
    {
        $key = fn (string $field) => $prefix === '' ? $field : "{$prefix}.{$field}";
        $before = count($errors);

        $name = $this->text($row['name'] ?? null, 150);

        if ($name === null) {
            $errors[$key('name')] = 'Name the style.';
        }

        $type = (string) ($row['garment_type'] ?? '');

        if (! array_key_exists($type, Style::GARMENT_TYPES)) {
            $errors[$key('garment_type')] = 'Choose a garment type.';
        }

        $quantity = $this->positiveInt($row['quantity'] ?? null, $key('quantity'), $errors, self::MAX_QUANTITY);

        $target = null;

        if (trim((string) ($row['target_price'] ?? '')) !== '') {
            $target = $this->positiveAmount($row['target_price'], $key('target_price'), $errors, 'target price');
        }

        if (count($errors) > $before) {
            return null;
        }

        return [
            'name' => $name,
            'garment_type' => $type,
            'description' => $this->text($row['description'] ?? null, 2000),
            'fabric' => $this->text($row['fabric'] ?? null, 200),
            'colors' => $this->text($row['colors'] ?? null, 200),
            'size_range' => $this->text($row['size_range'] ?? null, 100),
            'quantity' => $quantity,
            'target_price' => $target,
        ];
    }
}
