<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\QcDefect;
use App\Models\QcInspection;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use App\Support\AqlPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quality-control inspection records against a customer order.
 *
 * Policy (also in docs/ASSUMPTIONS.md):
 *  - An inspection is a sampled check of a lot: lot size, sample size, and defects counted by class
 *    (critical, major, minor). Defect rate = total defects / sample size.
 *  - Result is chosen by the inspector, but one rule is enforced: any critical defect means the lot
 *    cannot be recorded as "passed". No AQL tables are applied (see docs/FUTURE_WORK.md).
 *  - Records are immutable once saved. A repeat inspection is a new record.
 *
 * Callers must authorize first; this class contains no permission checks.
 */
class QcService
{
    use CleansInput;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function record(Order $order, array $data, User $actor): QcInspection
    {
        $errors = [];

        if ($order->isCancelled()) {
            throw ValidationException::withMessages(['order' => 'A cancelled order cannot be inspected.']);
        }

        $type = (string) ($data['inspection_type'] ?? '');

        if (! array_key_exists($type, QcInspection::TYPE_LABELS)) {
            $errors['inspection_type'] = 'Choose an inspection type.';
        }

        $itemId = null;

        if (! empty($data['order_item_id'])) {
            $itemId = (int) $data['order_item_id'];

            if (! OrderItem::query()->whereKey($itemId)->where('order_id', $order->id)->exists()) {
                $errors['order_item_id'] = 'That line does not belong to this order.';
            }
        }

        $date = $this->parseDate($data['inspected_on'] ?? today()->toDateString(), 'inspected_on', $errors);

        if ($date === null && ! isset($errors['inspected_on'])) {
            $errors['inspected_on'] = 'Enter the inspection date.';
        } elseif ($date !== null && $date->gt(today())) {
            $errors['inspected_on'] = 'The inspection date cannot be in the future.';
        }

        $lot = $this->positiveInt($data['lot_size'] ?? null, 'lot_size', $errors, 10_000_000, 'lot size');
        $sample = $this->positiveInt($data['sample_size'] ?? null, 'sample_size', $errors, 10_000_000, 'sample size');
        $critical = $this->nonNegativeInt($data['critical_defects'] ?? null, 'critical_defects', $errors, 10_000_000);
        $major = $this->nonNegativeInt($data['major_defects'] ?? null, 'major_defects', $errors, 10_000_000);
        $minor = $this->nonNegativeInt($data['minor_defects'] ?? null, 'minor_defects', $errors, 10_000_000);

        if ($lot !== null && $sample !== null && $sample > $lot) {
            $errors['sample_size'] = 'The sample cannot be larger than the lot.';
        }

        if ($sample !== null && $critical !== null && $major !== null && $minor !== null && ($critical + $major + $minor) > $sample) {
            $errors['critical_defects'] = 'The defects counted cannot exceed the sample size.';
        }

        $result = (string) ($data['result'] ?? '');

        if (! array_key_exists($result, QcInspection::RESULT_LABELS)) {
            $errors['result'] = 'Choose a result.';
        } elseif ($result === QcInspection::RESULT_PASSED && ($critical ?? 0) > 0) {
            $errors['result'] = 'A lot with critical defects cannot be recorded as passed.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($order, $actor, $type, $itemId, $date, $lot, $sample, $critical, $major, $minor, $result, $data) {
            $inspection = new QcInspection([
                'order_id' => $order->id,
                'order_item_id' => $itemId,
                'inspection_type' => $type,
                'inspected_on' => $date->toDateString(),
                'lot_size' => $lot,
                'sample_size' => $sample,
                'critical_defects' => $critical,
                'major_defects' => $major,
                'minor_defects' => $minor,
                'result' => $result,
                'remarks' => $this->text($data['remarks'] ?? null, 2000),
            ]);
            $inspection->forceFill(['inspector_id' => $actor->id])->save();

            $this->audit->log('qc.recorded', $inspection, [
                'order_number' => $order->order_number,
                'type' => $type,
                'result' => $result,
                'sample_size' => $sample,
                'defects' => $critical + $major + $minor,
            ], $actor);

            return $inspection;
        });
    }

    public const MAX_DEFECT_LINES = 60;

    /**
     * An AQL inspection: the plan comes from the lot size, the defect counts from the defect lines and the
     * verdict from both. Nothing the inspector types can change the plan or the verdict.
     *
     * PASSED needs: no critical defect, major defects <= the Major accept number, minor defects <= the Minor
     * accept number. Anything else is FAILED. The plan and the AQL values are saved with the record.
     *
     * @param  array<string, mixed>  $data  inspection_type, inspected_on, order_item_id?, lot_size, aql_major, aql_minor, remarks?, defects[severity, description, quantity]
     *
     * @throws ValidationException
     */
    public function recordAql(Order $order, array $data, User $actor): QcInspection
    {
        $errors = [];

        if ($order->isCancelled()) {
            throw ValidationException::withMessages(['order' => 'A cancelled order cannot be inspected.']);
        }

        $type = (string) ($data['inspection_type'] ?? '');
        array_key_exists($type, QcInspection::TYPE_LABELS) || $errors['inspection_type'] = 'Choose an inspection type.';

        $itemId = null;
        if (! empty($data['order_item_id'])) {
            $itemId = (int) $data['order_item_id'];
            OrderItem::query()->whereKey($itemId)->where('order_id', $order->id)->exists() || $errors['order_item_id'] = 'That line does not belong to this order.';
        }

        $date = $this->parseDate($data['inspected_on'] ?? today()->toDateString(), 'inspected_on', $errors);
        if ($date === null && ! isset($errors['inspected_on'])) {
            $errors['inspected_on'] = 'Enter the inspection date.';
        } elseif ($date !== null && $date->gt(today())) {
            $errors['inspected_on'] = 'The inspection date cannot be in the future.';
        }

        $lot = $this->positiveInt($data['lot_size'] ?? null, 'lot_size', $errors, 10_000_000, 'lot size');
        $aqlMajor = trim((string) ($data['aql_major'] ?? ''));
        $aqlMinor = trim((string) ($data['aql_minor'] ?? ''));
        in_array($aqlMajor, AqlPlan::AQLS, true) || $errors['aql_major'] = 'Choose the Major AQL.';
        in_array($aqlMinor, AqlPlan::AQLS, true) || $errors['aql_minor'] = 'Choose the Minor AQL.';

        $majorPlan = $minorPlan = null;
        if ($lot !== null && ! isset($errors['aql_major'], $errors['aql_minor'])) {
            $majorPlan = AqlPlan::for($lot, $aqlMajor);
            $minorPlan = AqlPlan::for($lot, $aqlMinor);

            if ($majorPlan === null || $minorPlan === null) {
                $errors['lot_size'] = 'AQL plans are built in for lots of '.AqlPlan::MIN_LOT.' pieces or more. For a smaller lot, use the manual inspection form with the plan your buyer gave you.';
            }
        }

        // Both AQLs use the same sample. When the two plans differ in sample size (lots above 35,000), the larger one is inspected
        // and each class is judged against its own accept number.
        $sample = $majorPlan !== null && $minorPlan !== null ? max($majorPlan['sample'], $minorPlan['sample']) : null;

        $lines = [];
        $totals = ['critical' => 0, 'major' => 0, 'minor' => 0];
        // A spare row (no description and no quantity) is ignored, whatever severity its drop-down shows.
        $rows = array_filter((array) ($data['defects'] ?? []), fn ($r) => is_array($r)
            && (trim((string) ($r['description'] ?? '')) !== '' || trim((string) ($r['quantity'] ?? '')) !== ''));

        if (count($rows) > self::MAX_DEFECT_LINES) {
            $errors['defects'] = 'At most '.self::MAX_DEFECT_LINES.' defect lines.';
        }

        foreach ($rows as $i => $row) {
            $n = (int) $i + 1;
            $severity = (string) ($row['severity'] ?? '');
            $description = $this->text($row['description'] ?? null, 120);
            $before = count($errors);

            array_key_exists($severity, QcDefect::SEVERITIES) || $errors["defects.{$i}.severity"] = "Defect line {$n}: choose critical, major or minor.";
            $description === null && $errors["defects.{$i}.description"] = "Defect line {$n}: describe the defect.";
            $qty = $this->positiveInt($row['quantity'] ?? null, "defects.{$i}.quantity", $errors, 10_000_000, 'number of pieces');
            isset($errors["defects.{$i}.quantity"]) && $errors["defects.{$i}.quantity"] = "Defect line {$n}: enter the number of defective pieces, 1 or more.";

            if (count($errors) === $before) {
                $lines[] = ['severity' => $severity, 'description' => $description, 'quantity' => $qty];
                $totals[$severity] += $qty;
            }
        }

        if ($sample !== null && array_sum($totals) > $sample) {
            $errors['defects'] = 'The defects counted ('.array_sum($totals).') cannot exceed the sample size ('.$sample.').';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $passed = $totals['critical'] === 0 && $totals['major'] <= $majorPlan['accept'] && $totals['minor'] <= $minorPlan['accept'];

        return DB::transaction(function () use ($order, $actor, $type, $itemId, $date, $lot, $sample, $totals, $lines, $passed, $aqlMajor, $aqlMinor, $majorPlan, $data) {
            $inspection = new QcInspection([
                'order_id' => $order->id, 'order_item_id' => $itemId, 'inspection_type' => $type, 'inspected_on' => $date->toDateString(),
                'lot_size' => $lot, 'sample_size' => $sample,
                'critical_defects' => $totals['critical'], 'major_defects' => $totals['major'], 'minor_defects' => $totals['minor'],
                'result' => $passed ? QcInspection::RESULT_PASSED : QcInspection::RESULT_FAILED,
                'remarks' => $this->text($data['remarks'] ?? null, 2000),
            ]);
            $minorPlan = AqlPlan::for($lot, $aqlMinor);
            $inspection->forceFill([
                'inspector_id' => $actor->id, 'aql_major' => $aqlMajor, 'aql_minor' => $aqlMinor,
                'accept_major' => $majorPlan['accept'], 'accept_minor' => $minorPlan['accept'], 'code_letter' => $majorPlan['letter'],
            ])->save();

            foreach ($lines as $line) {
                $defect = new QcDefect($line);
                $defect->forceFill(['qc_inspection_id' => $inspection->id])->save();
            }

            $this->audit->log('qc.recorded', $inspection, [
                'order_number' => $order->order_number, 'type' => $type, 'result' => $inspection->result, 'sample_size' => $sample,
                'aql' => $aqlMajor.'/'.$aqlMinor, 'critical' => $totals['critical'], 'major' => $totals['major'], 'minor' => $totals['minor'],
            ], $actor);

            return $inspection;
        });
    }
}
