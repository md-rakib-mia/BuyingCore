<?php

namespace App\Services;

use App\Models\Enquiry;
use App\Models\Sample;
use App\Models\Style;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sample tracking for a style: proto, fit, pre-production and shipment samples.
 *
 * Policy (also in docs/ASSUMPTIONS.md):
 *  - Status moves forward only: requested -> in development -> sent -> approved or rejected.
 *    (requested may also go straight to sent.) Approved and rejected are final; a revision is a new sample.
 *  - "Approved" and "rejected" record the buyer's decision as told to staff: the buyer does not approve
 *    samples inside the portal in this version. Buyers can see the status and dates, not the internal comments.
 *  - Dates cannot be in the future (the due date can).
 *
 * Callers must authorize first; this class contains no permission checks.
 */
class SampleService
{
    use CleansInput;

    public const TRANSITIONS = [
        Sample::STATUS_REQUESTED => [Sample::STATUS_IN_DEVELOPMENT, Sample::STATUS_SENT],
        Sample::STATUS_IN_DEVELOPMENT => [Sample::STATUS_SENT],
        Sample::STATUS_SENT => [Sample::STATUS_APPROVED, Sample::STATUS_REJECTED],
    ];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param  array<string, mixed>  $data  sample_type, supplier_id?, due_date?, comments?
     *
     * @throws ValidationException
     */
    public function request(Style $style, array $data, User $actor): Sample
    {
        $errors = [];

        $type = (string) ($data['sample_type'] ?? '');

        if (! array_key_exists($type, Sample::TYPE_LABELS)) {
            $errors['sample_type'] = 'Choose a sample type.';
        }

        $supplierId = $this->factoryId($data['supplier_id'] ?? null, $errors);
        $due = $this->parseDate($data['due_date'] ?? null, 'due_date', $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($style, $type, $supplierId, $due, $data, $actor) {
            $enquiry = Enquiry::query()->whereKey($style->enquiry_id)->lockForUpdate()->firstOrFail();

            if ($enquiry->status === Enquiry::STATUS_CLOSED) {
                throw ValidationException::withMessages(['style' => 'The enquiry is closed, so no new sample can be requested.']);
            }

            $sample = new Sample([
                'style_id' => $style->id,
                'sample_type' => $type,
                'due_date' => $due?->toDateString(),
                'comments' => $this->text($data['comments'] ?? null, 2000),
            ]);
            $sample->forceFill([
                'status' => Sample::STATUS_REQUESTED,
                'supplier_id' => $supplierId,
                'created_by' => $actor->id,
            ])->save();

            $this->audit->log('sample.requested', $sample, [
                'enquiry_number' => $enquiry->enquiry_number,
                'style' => $style->name,
                'type' => $type,
            ], $actor);

            return $sample;
        });
    }

    /**
     * @param  array<string, mixed>  $data  status, sent_on?, decided_on?, comments?
     *
     * @throws ValidationException
     */
    public function updateStatus(Sample $sample, array $data, User $actor): Sample
    {
        $new = (string) ($data['status'] ?? '');

        return DB::transaction(function () use ($sample, $new, $data, $actor) {
            $sample = Sample::query()->whereKey($sample->id)->lockForUpdate()->firstOrFail();

            if (! in_array($new, self::TRANSITIONS[$sample->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => "A sample that is {$sample->statusLabel()} cannot be moved to that status."]);
            }

            $errors = [];
            $changes = ['status' => $new];

            if ($new === Sample::STATUS_SENT) {
                $sent = $this->parseDate($data['sent_on'] ?? today()->toDateString(), 'sent_on', $errors) ?? today();

                if ($sent->gt(today())) {
                    $errors['sent_on'] = 'The sent date cannot be in the future.';
                }

                $changes['sent_on'] = $sent->toDateString();
            }

            if (in_array($new, [Sample::STATUS_APPROVED, Sample::STATUS_REJECTED], true)) {
                $decided = $this->parseDate($data['decided_on'] ?? today()->toDateString(), 'decided_on', $errors) ?? today();

                if ($decided->gt(today())) {
                    $errors['decided_on'] = 'The decision date cannot be in the future.';
                } elseif ($sample->sent_on !== null && $decided->lt($sample->sent_on)) {
                    $errors['decided_on'] = 'The decision date cannot be before the sent date.';
                }

                $changes['decided_on'] = $decided->toDateString();
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            if (array_key_exists('comments', $data)) {
                $changes['comments'] = $this->text($data['comments'], 2000);
            }

            $from = $sample->status;
            $sample->forceFill($changes)->save();

            $this->audit->log('sample.status_changed', $sample, ['from' => $from, 'to' => $new], $actor);

            return $sample;
        });
    }

    /** @param  array<string, string>  $errors */
    private function factoryId(mixed $value, array &$errors): ?int
    {
        if (empty($value)) {
            return null;
        }

        $factory = Supplier::query()->find((int) $value);

        if ($factory === null || ! $factory->is_active || ! $factory->isFactory()) {
            $errors['supplier_id'] = 'Choose an active factory.';

            return null;
        }

        return $factory->id;
    }
}
