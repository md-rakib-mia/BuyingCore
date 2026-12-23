<?php

namespace App\Services;

use App\Models\FactoryCertificate;
use App\Models\Order;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Certificates and capacity of factories. Callers must authorize first. Compliance and capacity never block
 * an assignment; they produce warnings (see warningsFor).
 */
class FactoryComplianceService
{
    use CleansInput;

    public const MAX_CERTIFICATES = 40;
    public const MAX_DAILY_CAPACITY = 10_000_000;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param  array<string, mixed>  $data  type, reference, issued_on?, expires_on, notes? @throws ValidationException */
    public function addCertificate(Supplier $factory, array $data, User $actor): FactoryCertificate
    {
        if (! $factory->isFactory()) {
            throw ValidationException::withMessages(['supplier' => 'Certificates can be recorded for factories only.']);
        }

        $errors = [];
        $type = $this->text($data['type'] ?? null, 60);
        $ref = $this->text($data['reference'] ?? null, 80);
        $type === null && $errors['type'] = 'Enter the certificate type.';
        $ref === null && $errors['reference'] = 'Enter the certificate number.';

        $issued = $this->parseDate($data['issued_on'] ?? null, 'issued_on', $errors);
        $expires = $this->parseDate($data['expires_on'] ?? null, 'expires_on', $errors);
        if ($expires === null && ! isset($errors['expires_on'])) {
            $errors['expires_on'] = 'Enter the expiry date.';
        }
        if ($issued !== null && $issued->gt(today())) {
            $errors['issued_on'] = 'The issue date cannot be in the future.';
        }
        if ($issued !== null && $expires !== null && $expires->lte($issued)) {
            $errors['expires_on'] = 'The expiry date must be after the issue date.';
        }
        if ($expires !== null && ($expires->year > 2100 || $expires->year < 1990)) {
            $errors['expires_on'] = 'Enter a realistic expiry date.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($factory, $actor, $type, $ref, $issued, $expires, $data) {
            // Lock the factory row first: it serialises the duplicate and limit checks below.
            $locked = Supplier::query()->whereKey($factory->id)->lockForUpdate()->firstOrFail();

            if (FactoryCertificate::query()->where('supplier_id', $locked->id)->count() >= self::MAX_CERTIFICATES) {
                throw ValidationException::withMessages(['type' => 'At most '.self::MAX_CERTIFICATES.' certificates per factory.']);
            }
            if (FactoryCertificate::query()->where('supplier_id', $locked->id)->where('type', $type)->where('reference', $ref)->exists()) {
                throw ValidationException::withMessages(['reference' => 'This certificate is already recorded for the factory.']);
            }

            $cert = new FactoryCertificate([
                'type' => $type, 'reference' => $ref, 'issued_on' => $issued?->toDateString(),
                'expires_on' => $expires->toDateString(), 'notes' => $this->text($data['notes'] ?? null, 255),
            ]);
            $cert->forceFill(['supplier_id' => $locked->id])->save();

            $this->audit->log('factory.certificate_added', $locked, ['type' => $type, 'reference' => $ref, 'expires_on' => $expires->toDateString()], $actor);

            return $cert;
        });
    }

    public function removeCertificate(Supplier $factory, FactoryCertificate $cert, User $actor): void
    {
        if ($cert->supplier_id !== $factory->id) {
            throw ValidationException::withMessages(['certificate' => 'That certificate does not belong to this factory.']);
        }

        DB::transaction(function () use ($factory, $cert, $actor) {
            $cert->delete();
            $this->audit->log('factory.certificate_removed', $factory, ['type' => $cert->type, 'reference' => $cert->reference], $actor);
        });
    }

    /** @param  array<string, mixed>  $data  lines_count, workers_count, daily_capacity_pcs (each optional, whole numbers) @throws ValidationException */
    public function updateCapacity(Supplier $factory, array $data, User $actor): Supplier
    {
        if (! $factory->isFactory()) {
            throw ValidationException::withMessages(['supplier' => 'Capacity can be recorded for factories only.']);
        }

        $errors = [];
        $values = [];
        foreach (['lines_count' => [1000, 'production lines'], 'workers_count' => [100_000, 'workers'], 'daily_capacity_pcs' => [self::MAX_DAILY_CAPACITY, 'pieces per day']] as $field => [$max, $label]) {
            if (trim((string) ($data[$field] ?? '')) === '') {
                $values[$field] = null;

                continue;
            }
            $values[$field] = $this->positiveInt($data[$field], $field, $errors, $max, $label);
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $factory->forceFill($values)->save();
        $this->audit->log('factory.capacity_updated', $factory, $values, $actor);

        return $factory;
    }

    /** none (no certificate recorded), expired (none still valid), expiring (a valid one ends within 30 days, no longer-lived one) or valid. */
    public function complianceStatus(Supplier $factory): string
    {
        $certs = $factory->relationLoaded('certificates') ? $factory->certificates : $factory->certificates()->get();

        if ($certs->isEmpty()) {
            return 'none';
        }

        $statuses = $certs->map->status();

        return $statuses->contains('valid') ? 'valid' : ($statuses->contains('expiring') ? 'expiring' : 'expired');
    }

    /**
     * Non-blocking warnings for giving this order to this factory. Rough by design: the capacity check compares
     * the order quantity with the factory's stated daily output over the calendar days until the requested date.
     *
     * @return array<int, string>
     */
    public function warningsFor(Supplier $factory, Order $order): array
    {
        $warnings = [];
        $factory->loadMissing('certificates');

        $status = $this->complianceStatus($factory);
        $warnings[] = match ($status) {
            'none' => $factory->name.' has no compliance certificate on record.',
            'expired' => 'All certificates of '.$factory->name.' have expired.',
            'expiring' => 'The certificates of '.$factory->name.' expire within '.FactoryCertificate::EXPIRING_DAYS.' days.',
            default => null,
        };

        if ($factory->daily_capacity_pcs !== null && $order->requested_date !== null) {
            $order->loadMissing('items');
            $qty = $order->totalQuantity();
            $needed = (int) ceil($qty / $factory->daily_capacity_pcs);
            $available = today()->diffInDays($order->requested_date, false);

            if ($qty > 0 && $needed > $available) {
                $warnings[] = 'At '.number_format($factory->daily_capacity_pcs).' pcs/day, '.number_format($qty).' pcs need about '.$needed.' days; '.max(0, (int) $available).' days remain until the requested date.';
            }
        }

        return array_values(array_filter($warnings));
    }
}
