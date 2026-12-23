<?php

namespace App\Services;

use App\Models\Costing;
use App\Models\Enquiry;
use App\Models\Style;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

/**
 * The internal cost sheet of a style: cost per piece by category, a margin, and the resulting price.
 *
 * Policy (also in docs/ASSUMPTIONS.md):
 *  - cost per piece = sum of the lines. price per piece = cost + margin% of cost (a mark-up on cost,
 *    rounded half-up to the paisa). The margin is 0 to 100 percent with at most 2 decimals.
 *  - One cost sheet per style; saving replaces its lines. Costs are in BDT: no currency conversion.
 *  - Cost sheets are internal. No customer-facing screen reads them.
 *  - A cost sheet can be saved until the enquiry is converted to an order or closed.
 *
 * Callers must authorize first; this class contains no permission checks.
 */
class CostingService
{
    use CleansInput;

    public const MAX_LINES = 30;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param  array<string, mixed>  $data  supplier_id?, margin_percent, notes?, items[category, description, cost_per_piece]
     *
     * @throws ValidationException
     */
    public function save(Style $style, array $data, User $actor): Costing
    {
        $errors = [];

        $supplierId = null;

        if (! empty($data['supplier_id'])) {
            $supplierId = (int) $data['supplier_id'];
            $factory = Supplier::query()->find($supplierId);

            if ($factory === null || ! $factory->is_active || ! $factory->isFactory()) {
                $errors['supplier_id'] = 'Choose an active factory.';
            }
        }

        $margin = $this->margin($data['margin_percent'] ?? '0', $errors);

        $rows = array_values(array_filter((array) ($data['items'] ?? []), 'is_array'));
        $items = [];
        $cost = '0.00';

        if ($rows === []) {
            $errors['items'] = 'Add at least one cost line.';
        } elseif (count($rows) > self::MAX_LINES) {
            $errors['items'] = 'A cost sheet can have at most '.self::MAX_LINES.' lines.';
        } else {
            foreach ($rows as $i => $row) {
                $category = (string) ($row['category'] ?? '');
                $description = $this->text($row['description'] ?? null, 150);
                $before = count($errors);

                if (! array_key_exists($category, Costing::CATEGORIES)) {
                    $errors["items.{$i}.category"] = 'Choose a category.';
                }

                if ($description === null) {
                    $errors["items.{$i}.description"] = 'Describe the cost.';
                }

                $amount = $this->positiveAmount($row['cost_per_piece'] ?? null, "items.{$i}.cost_per_piece", $errors, 'cost');

                if (count($errors) > $before) {
                    continue;
                }

                try {
                    $cost = Money::add($cost, $amount);
                } catch (InvalidArgumentException|OverflowException) {
                    $errors["items.{$i}.cost_per_piece"] = 'The total cost is too large.';

                    continue;
                }

                $items[] = ['category' => $category, 'description' => $description, 'cost_per_piece' => $amount];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $price = Money::add($cost, Money::percentOf($cost, $margin));

        return DB::transaction(function () use ($style, $data, $supplierId, $margin, $items, $cost, $price, $actor) {
            $enquiry = Enquiry::query()->whereKey($style->enquiry_id)->lockForUpdate()->firstOrFail();

            if (in_array($enquiry->status, [Enquiry::STATUS_CONVERTED, Enquiry::STATUS_CLOSED], true)) {
                throw ValidationException::withMessages(['style' => 'The cost sheet can no longer change because the enquiry is '.strtolower($enquiry->statusLabel()).'.']);
            }

            $costing = Costing::query()->where('style_id', $style->id)->lockForUpdate()->first() ?? new Costing;
            $costing->fill(['notes' => $this->text($data['notes'] ?? null, 2000)]);
            $costing->forceFill([
                'style_id' => $style->id,
                'supplier_id' => $supplierId,
                'margin_percent' => $margin,
                'cost_per_piece' => $cost,
                'price_per_piece' => $price,
                'created_by' => $costing->created_by ?? $actor->id,
            ])->save();

            $costing->items()->delete();

            foreach ($items as $row) {
                $costing->items()->create($row);
            }

            $this->audit->log('costing.saved', $style, [
                'enquiry_number' => $enquiry->enquiry_number,
                'cost_per_piece' => $cost,
                'margin_percent' => $margin,
                'price_per_piece' => $price,
            ], $actor);

            return $costing;
        });
    }

    /** @param  array<string, string>  $errors */
    private function margin(mixed $value, array &$errors): string
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return '0.00';
        }

        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $raw) !== 1 || Money::toMinor($raw) > 10_000) {
            $errors['margin_percent'] = 'Enter a markup from 0 to 100 with at most 2 decimals.';

            return '0.00';
        }

        return Money::normalize($raw);
    }
}
