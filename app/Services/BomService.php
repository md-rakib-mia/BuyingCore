<?php

namespace App\Services;

use App\Models\Enquiry;
use App\Models\Style;
use App\Models\StyleBomLine;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bill of materials of a style: what goes into one finished piece, and what it costs.
 *
 * Policy (also in docs/ASSUMPTIONS.md):
 *  - Line cost per piece = consumption x (1 + wastage%) x unit price, in BDT, computed in integers and rounded
 *    half-up to the paisa ONCE per line. The BOM total is the sum of the rounded line costs.
 *  - Limits keep every product inside 64-bit integers: consumption 0.0001 to 99.9999 per piece, wastage 0 to 100%
 *    (two decimals), unit price 0.0001 to 9,999.9999. A line must cost at least 0.01 per piece, because the cost
 *    sheet works in whole paisa (put a tiny item such as thread into a larger "set" line).
 *  - Saving replaces all lines. A BOM can be saved until the enquiry is converted to an order or closed.
 *  - The BOM is internal. It never changes a cost sheet by itself: the cost sheet form can be pre-filled from it,
 *    and the person still reviews and saves.
 *
 * Callers must authorize first; this class contains no permission checks.
 */
class BomService
{
    use CleansInput;

    public const MAX_LINES = 40;

    /** Material categories (a subset of the cost sheet categories). */
    public const CATEGORIES = ['fabric', 'trims', 'accessories', 'packaging'];

    public const UNITS = ['m' => 'metre', 'yd' => 'yard', 'kg' => 'kg', 'g' => 'gram', 'pcs' => 'piece', 'set' => 'set', 'cone' => 'cone', 'roll' => 'roll'];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Cost per piece in paisa. Inputs are plain decimals as strings (consumption 4 dp, wastage 2 dp, price 4 dp).
     */
    public static function lineCostMinor(string $consumption, string $wastagePercent, string $unitPrice): int
    {
        $c = self::scaled($consumption, 4);          // 1e-4 units
        $w = self::scaled($wastagePercent, 2);       // basis points
        $p = self::scaled($unitPrice, 4);            // 1e-4 BDT

        // BDT = c/1e4 * p/1e4 * (1e4 + w)/1e4 ; paisa = BDT * 100
        return intdiv($c * $p * (10_000 + $w) + 5_000_000_000, 10_000_000_000);
    }

    /** @return array<string, int> category => paisa, plus 'total' */
    public function totals(Style $style): array
    {
        $out = array_fill_keys(self::CATEGORIES, 0) + ['total' => 0];

        foreach ($style->bomLines()->get() as $line) {
            $cost = $line->costMinor();
            $out[$line->category] += $cost;
            $out['total'] += $cost;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data  lines[category, description, unit, consumption, wastage_percent, unit_price]
     *
     * @throws ValidationException
     */
    public function save(Style $style, array $data, User $actor): int
    {
        $errors = [];
        $clean = [];
        $seen = [];
        $total = 0;

        $rows = array_filter((array) ($data['lines'] ?? []), 'is_array');

        if (count($rows) > self::MAX_LINES) {
            $errors['lines'] = 'A BOM can have at most '.self::MAX_LINES.' lines.';
        }

        foreach ($rows as $i => $row) {
            $n = (is_int($i) ? $i : (int) $i) + 1;
            $key = "lines.{$i}.";
            $local = [];

            $category = (string) ($row['category'] ?? '');
            in_array($category, self::CATEGORIES, true) || $local['category'] = "Line {$n}: choose a category.";

            $description = $this->text($row['description'] ?? null, 150);
            $description === null && $local['description'] = "Line {$n}: describe the material.";

            $unit = (string) ($row['unit'] ?? '');
            array_key_exists($unit, self::UNITS) || $local['unit'] = "Line {$n}: choose a unit.";

            $consumption = $this->decimal($row['consumption'] ?? null, 2, 4);
            ($consumption === null || self::scaled($consumption, 4) < 1) && $local['consumption'] = "Line {$n}: enter the consumption per piece, above zero, up to 99.9999 with at most 4 decimals.";

            $wastage = trim((string) ($row['wastage_percent'] ?? ''));
            $wastage === '' && $wastage = '0';
            $wastage = $this->decimal($wastage, 3, 2);
            ($wastage === null || self::scaled($wastage, 2) > 10_000) && $local['wastage_percent'] = "Line {$n}: wastage is 0 to 100 percent with at most 2 decimals.";

            $price = $this->decimal($row['unit_price'] ?? null, 4, 4);
            ($price === null || self::scaled($price, 4) < 1) && $local['unit_price'] = "Line {$n}: enter the unit price in BDT, above zero, below 10,000 with at most 4 decimals.";

            if ($local === []) {
                $cost = self::lineCostMinor($consumption, $wastage, $price);

                if ($cost < 1) {
                    $local['unit_price'] = "Line {$n}: this material costs less than 0.01 BDT per piece. Put small items together in one \"set\" line.";
                }

                $dup = $category.'|'.mb_strtolower((string) $description);
                if (isset($seen[$dup])) {
                    $local['description'] = "Line {$n}: the same material is already on line {$seen[$dup]}.";
                }
                $seen[$dup] ??= $n;
            }

            foreach ($local as $field => $message) {
                $errors[$key.$field] = $message;
            }

            if ($local === []) {
                $clean[] = ['category' => $category, 'description' => $description, 'unit' => $unit, 'consumption' => $consumption, 'wastage_percent' => $wastage, 'unit_price' => $price];
                $total += $cost;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($style, $clean, $total, $actor) {
            $enquiry = Enquiry::query()->whereKey($style->enquiry_id)->lockForUpdate()->firstOrFail();

            if (in_array($enquiry->status, [Enquiry::STATUS_CONVERTED, Enquiry::STATUS_CLOSED], true)) {
                throw ValidationException::withMessages(['lines' => 'The BOM can no longer change because the enquiry is '.strtolower($enquiry->statusLabel()).'.']);
            }

            $style->bomLines()->delete();

            foreach ($clean as $row) {
                $line = new StyleBomLine($row);
                $line->forceFill(['style_id' => $style->id])->save();
            }

            $this->audit->log('bom.saved', $style, ['enquiry_number' => $enquiry->enquiry_number, 'lines' => count($clean), 'material_cost_per_piece' => Money::fromMinor($total)], $actor);

            return $total;
        });
    }

    /** "12.5" => 125000 at scale 4. The text must already be a valid plain decimal. */
    private static function scaled(string $value, int $scale): int
    {
        [$whole, $frac] = array_pad(explode('.', trim($value), 2), 2, '');

        return ((int) $whole) * (10 ** $scale) + (int) str_pad(substr($frac, 0, $scale), $scale, '0');
    }

    /** Returns the text if it is a plain non-negative decimal with at most $maxWhole whole and $maxFrac fraction digits. */
    private function decimal(mixed $value, int $maxWhole, int $maxFrac): ?string
    {
        $text = trim((string) ($value ?? ''));

        return preg_match('/^\d{1,'.$maxWhole.'}(\.\d{1,'.$maxFrac.'})?$/', $text) === 1 ? $text : null;
    }
}
