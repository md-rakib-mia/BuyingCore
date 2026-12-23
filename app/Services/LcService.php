<?php

namespace App\Services;

use App\Models\BackToBackLc;
use App\Models\ExportLc;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Master L/C (or sales contract) and Back-to-Back L/C records.
 *
 * Policy (also in docs/ASSUMPTIONS.md):
 *  - Amounts are in the L/C's currency (USD, EUR or BDT). The BDT accounting ledger is not touched.
 *  - A Back-to-Back L/C always has its Master's currency. All non-cancelled Back-to-Back L/Cs together
 *    can never exceed the Master amount; an optional percentage cap is applied when LC_B2B_MAX_PERCENT is set.
 *  - Dates must run issue date <= latest shipment date <= expiry date.
 *  - L/C number, buyer and (once anything depends on it) currency never change after creation.
 *  - The amount can never be lowered below what is already committed (Back-to-Back L/Cs, invoiced value).
 *  - Closed and cancelled L/Cs are read-only. Cancelling needs a reason and no active dependants.
 *  - Row locks are taken before any read of the totals they protect (MySQL REPEATABLE READ).
 *
 * Callers must authorize first (ExportLcPolicy); this class contains no permission checks.
 */
class LcService
{
    use CleansInput;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    // ------------------------------------------------------------ master L/C

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, User $actor): ExportLc
    {
        $clean = $this->cleanMaster($data, null);

        try {
            return DB::transaction(function () use ($clean, $actor) {
                $lc = new ExportLc($clean);
                $lc->forceFill(['status' => ExportLc::STATUS_OPEN, 'created_by' => $actor->id])->save();

                $this->audit->log('lc.created', $lc, ['lc_number' => $lc->lc_number, 'currency' => $lc->currency, 'amount' => (string) $lc->amount], $actor);

                return $lc;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['lc_number' => 'This L/C number is already recorded.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(ExportLc $lc, array $data, User $actor): ExportLc
    {
        return DB::transaction(function () use ($lc, $data, $actor) {
            $locked = $this->lockMaster($lc);
            $this->assertOpen($locked);

            // The L/C number and the buyer are the identity of the L/C; they are not editable, so the stored
            // values are used (a buyer deactivated later must not block an amendment of the L/C).
            $clean = $this->cleanMaster(['lc_number' => $locked->lc_number, 'customer_id' => $locked->customer_id] + $data, $locked, true);
            $errors = [];

            unset($clean['lc_number'], $clean['customer_id']);

            if ($clean['currency'] !== $locked->currency && $this->hasDependants($locked)) {
                $errors['currency'] = 'The currency cannot change once Back-to-Back L/Cs or shipments exist.';
            }

            $newMinor = Money::toMinor($clean['amount']);
            $committed = max($locked->activeB2bMinor(), $this->invoicedMinor($locked));

            if ($newMinor < $committed) {
                $errors['amount'] = 'The amount cannot be lower than the '.Money::fromMinor($committed).' already committed (Back-to-Back L/Cs and invoiced value).';
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $before = ['amount' => (string) $locked->amount, 'latest_shipment_date' => $locked->latest_shipment_date->toDateString(), 'expiry_date' => $locked->expiry_date->toDateString(), 'currency' => $locked->currency];
            $locked->fill($clean)->save();

            $this->audit->log('lc.updated', $locked, ['lc_number' => $locked->lc_number, 'before' => $before, 'after' => ['amount' => (string) $locked->amount, 'latest_shipment_date' => $locked->latest_shipment_date->toDateString(), 'expiry_date' => $locked->expiry_date->toDateString(), 'currency' => $locked->currency]], $actor);

            return $locked;
        });
    }

    /** @throws ValidationException */
    public function close(ExportLc $lc, mixed $reason, User $actor): ExportLc
    {
        return DB::transaction(function () use ($lc, $reason, $actor) {
            $locked = $this->lockMaster($lc);
            $this->assertOpen($locked);

            $locked->forceFill(['status' => ExportLc::STATUS_CLOSED, 'status_reason' => $this->text($reason, 255)])->save();
            $this->audit->log('lc.closed', $locked, ['lc_number' => $locked->lc_number], $actor);

            return $locked;
        });
    }

    /** @throws ValidationException */
    public function cancel(ExportLc $lc, mixed $reason, User $actor): ExportLc
    {
        $why = $this->text($reason, 255);

        if ($why === null) {
            throw ValidationException::withMessages(['reason' => 'Write why this L/C is being cancelled.']);
        }

        return DB::transaction(function () use ($lc, $why, $actor) {
            $locked = $this->lockMaster($lc);
            $this->assertOpen($locked);

            if ($this->hasDependants($locked)) {
                throw ValidationException::withMessages(['reason' => 'Cancel or settle its Back-to-Back L/Cs and cancel its shipments first.']);
            }

            $locked->forceFill(['status' => ExportLc::STATUS_CANCELLED, 'status_reason' => $why])->save();
            $this->audit->log('lc.cancelled', $locked, ['lc_number' => $locked->lc_number, 'reason' => $why], $actor);

            return $locked;
        });
    }

    // ------------------------------------------------------- back-to-back L/C

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function addBackToBack(ExportLc $lc, array $data, User $actor): BackToBackLc
    {
        try {
            return DB::transaction(function () use ($lc, $data, $actor) {
                // Lock the Master first: two Back-to-Back L/Cs saved together must see each other's totals.
                $locked = $this->lockMaster($lc);
                $this->assertOpen($locked);

                $clean = $this->cleanBackToBack($data, $locked, null);

                $b2b = new BackToBackLc($clean);
                $b2b->forceFill(['export_lc_id' => $locked->id, 'currency' => $locked->currency, 'status' => BackToBackLc::STATUS_OPEN, 'created_by' => $actor->id])->save();

                $this->audit->log('lc.b2b_created', $b2b, ['master' => $locked->lc_number, 'lc_number' => $b2b->lc_number, 'amount' => (string) $b2b->amount, 'currency' => $b2b->currency], $actor);

                return $b2b;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['lc_number' => 'This L/C number is already recorded.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function updateBackToBack(BackToBackLc $b2b, array $data, User $actor): BackToBackLc
    {
        return DB::transaction(function () use ($b2b, $data, $actor) {
            $master = $this->lockMasterId((int) $b2b->export_lc_id);
            $locked = BackToBackLc::query()->whereKey($b2b->getKey())->lockForUpdate()->firstOrFail();

            $this->assertOpen($master);
            $this->assertB2bOpen($locked);

            $clean = $this->cleanBackToBack($data, $master, $locked);
            unset($clean['lc_number']);

            $before = ['amount' => (string) $locked->amount, 'expiry_date' => $locked->expiry_date->toDateString()];
            $locked->fill($clean)->save();

            $this->audit->log('lc.b2b_updated', $locked, ['lc_number' => $locked->lc_number, 'before' => $before, 'after' => ['amount' => (string) $locked->amount, 'expiry_date' => $locked->expiry_date->toDateString()]], $actor);

            return $locked;
        });
    }

    /** @throws ValidationException */
    public function settleBackToBack(BackToBackLc $b2b, mixed $date, User $actor): BackToBackLc
    {
        $errors = [];
        $on = $this->parseDate($date ?: today()->toDateString(), 'settled_on', $errors);

        return DB::transaction(function () use ($b2b, $on, $errors, $actor) {
            $locked = BackToBackLc::query()->whereKey($b2b->getKey())->lockForUpdate()->firstOrFail();
            $this->assertB2bOpen($locked);

            if ($on !== null && $on->gt(today())) {
                $errors['settled_on'] = 'The settlement date cannot be in the future.';
            } elseif ($on !== null && $on->lt($locked->issue_date)) {
                $errors['settled_on'] = 'The settlement date cannot be before the L/C was issued.';
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $locked->forceFill(['status' => BackToBackLc::STATUS_SETTLED, 'settled_on' => $on])->save();
            $this->audit->log('lc.b2b_settled', $locked, ['lc_number' => $locked->lc_number, 'settled_on' => $on->toDateString()], $actor);

            return $locked;
        });
    }

    /** @throws ValidationException */
    public function cancelBackToBack(BackToBackLc $b2b, mixed $reason, User $actor): BackToBackLc
    {
        $why = $this->text($reason, 255);

        if ($why === null) {
            throw ValidationException::withMessages(['reason' => 'Write why this L/C is being cancelled.']);
        }

        return DB::transaction(function () use ($b2b, $why, $actor) {
            $locked = BackToBackLc::query()->whereKey($b2b->getKey())->lockForUpdate()->firstOrFail();
            $this->assertB2bOpen($locked);

            $locked->forceFill(['status' => BackToBackLc::STATUS_CANCELLED, 'status_reason' => $why])->save();
            $this->audit->log('lc.b2b_cancelled', $locked, ['lc_number' => $locked->lc_number, 'reason' => $why], $actor);

            return $locked;
        });
    }

    // --------------------------------------------------------------- helpers

    /** Value invoiced (issued and shipped) against the L/C so far. */
    public function invoicedMinor(ExportLc $lc): int
    {
        return $lc->invoicedMinor();
    }

    public function hasDependants(ExportLc $lc): bool
    {
        if ($lc->backToBackLcs()->where('status', '!=', BackToBackLc::STATUS_CANCELLED)->exists()) {
            return true;
        }

        return $lc->shipments()->where('status', '!=', 'cancelled')->exists();
    }

    private function lockMaster(ExportLc $lc): ExportLc
    {
        return $this->lockMasterId((int) $lc->getKey());
    }

    /** Must be the first read of the transaction (a plain SELECT first would fix the MySQL snapshot before the lock). */
    private function lockMasterId(int $id): ExportLc
    {
        return ExportLc::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** @throws ValidationException */
    private function assertOpen(ExportLc $lc): void
    {
        if (! $lc->isOpen()) {
            throw ValidationException::withMessages(['lc_number' => 'A '.strtolower($lc->statusLabel()).' L/C is read-only.']);
        }
    }

    /** @throws ValidationException */
    private function assertB2bOpen(BackToBackLc $b2b): void
    {
        if (! $b2b->isOpen()) {
            throw ValidationException::withMessages(['lc_number' => 'A '.strtolower($b2b->statusLabel()).' Back-to-Back L/C is read-only.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function cleanMaster(array $data, ?ExportLc $existing, bool $keepIdentity = false): array
    {
        $errors = [];

        $number = $this->lcNumber($data['lc_number'] ?? null, 'lc_number', $errors);

        if ($number !== null && $existing === null && ExportLc::query()->where('lc_number', $number)->exists()) {
            $errors['lc_number'] = 'This L/C number is already recorded.';
        }

        $kind = (string) ($data['kind'] ?? ExportLc::KIND_MASTER_LC);
        if (! array_key_exists($kind, ExportLc::KIND_LABELS)) {
            $errors['kind'] = 'Choose Master L/C or sales contract.';
        }

        $customerId = (int) ($data['customer_id'] ?? 0);
        if (! $keepIdentity && ! User::query()->where('role', User::ROLE_CUSTOMER)->where('is_active', true)->whereKey($customerId)->exists()) {
            $errors['customer_id'] = 'Choose an active buyer.';
        }

        $bank = $this->text($data['issuing_bank'] ?? null, 150);
        $bank === null && $errors['issuing_bank'] = 'Enter the issuing bank.';

        $currency = strtoupper((string) ($data['currency'] ?? ''));
        if (! array_key_exists($currency, (array) config('buyingcore.currencies'))) {
            $errors['currency'] = 'Choose a currency.';
        }

        $amount = $this->positiveAmount($data['amount'] ?? null, 'amount', $errors, 'L/C amount');

        $tolerance = trim((string) ($data['tolerance_percent'] ?? '0'));
        $tolerance === '' && $tolerance = '0';
        if (! preg_match('/^\d{1,2}(\.\d{1,2})?$/', $tolerance) || (float) $tolerance > 10) {
            $errors['tolerance_percent'] = 'Enter a tolerance from 0 to 10 percent.';
        }

        $issue = $this->requiredDate($data['issue_date'] ?? null, 'issue_date', 'issue date', $errors);
        $latest = $this->requiredDate($data['latest_shipment_date'] ?? null, 'latest_shipment_date', 'latest shipment date', $errors);
        $expiry = $this->requiredDate($data['expiry_date'] ?? null, 'expiry_date', 'expiry date', $errors);

        if ($issue !== null && $issue->gt(today())) {
            $errors['issue_date'] = 'The issue date cannot be in the future.';
        }

        if ($issue !== null && $latest !== null && $latest->lt($issue)) {
            $errors['latest_shipment_date'] = 'The latest shipment date cannot be before the issue date.';
        }

        if ($latest !== null && $expiry !== null && $expiry->lt($latest)) {
            $errors['expiry_date'] = 'The expiry date cannot be before the latest shipment date.';
        }

        $terms = (string) ($data['payment_terms'] ?? ExportLc::TERMS_AT_SIGHT);
        $usance = null;

        if (! in_array($terms, [ExportLc::TERMS_AT_SIGHT, ExportLc::TERMS_USANCE], true)) {
            $errors['payment_terms'] = 'Choose At sight or Usance.';
        } elseif ($terms === ExportLc::TERMS_USANCE) {
            $usance = $this->positiveInt($data['usance_days'] ?? null, 'usance_days', $errors, 360, 'number of usance days');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'lc_number' => $number,
            'kind' => $kind,
            'customer_id' => $customerId,
            'issuing_bank' => $bank,
            'advising_bank' => $this->text($data['advising_bank'] ?? null, 150),
            'currency' => $currency,
            'amount' => $amount,
            'tolerance_percent' => number_format((float) $tolerance, 2, '.', ''),
            'issue_date' => $issue->toDateString(),
            'latest_shipment_date' => $latest->toDateString(),
            'expiry_date' => $expiry->toDateString(),
            'payment_terms' => $terms,
            'usance_days' => $usance,
            'notes' => $this->text($data['notes'] ?? null, 2000),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function cleanBackToBack(array $data, ExportLc $master, ?BackToBackLc $existing): array
    {
        $errors = [];

        $number = $this->lcNumber($data['lc_number'] ?? ($existing?->lc_number), 'lc_number', $errors);

        if ($number !== null && $existing === null && BackToBackLc::query()->where('lc_number', $number)->exists()) {
            $errors['lc_number'] = 'This L/C number is already recorded.';
        }

        $supplierId = (int) ($data['supplier_id'] ?? 0);
        if (! Supplier::query()->where('type', Supplier::TYPE_MATERIAL)->where('is_active', true)->whereKey($supplierId)->exists()) {
            $errors['supplier_id'] = 'Choose an active material supplier.';
        }

        $purpose = (string) ($data['purpose'] ?? '');
        if (! array_key_exists($purpose, BackToBackLc::PURPOSE_LABELS)) {
            $errors['purpose'] = 'Choose what the L/C buys.';
        }

        $bank = $this->text($data['issuing_bank'] ?? null, 150);
        $bank === null && $errors['issuing_bank'] = 'Enter the issuing bank.';

        $amount = $this->positiveAmount($data['amount'] ?? null, 'amount', $errors, 'L/C amount');

        $issue = $this->requiredDate($data['issue_date'] ?? null, 'issue_date', 'issue date', $errors);
        $expiry = $this->requiredDate($data['expiry_date'] ?? null, 'expiry_date', 'expiry date', $errors);
        $maturity = $this->parseDate($data['maturity_date'] ?? null, 'maturity_date', $errors);

        if ($issue !== null && $issue->gt(today())) {
            $errors['issue_date'] = 'The issue date cannot be in the future.';
        }

        if ($issue !== null && $expiry !== null && $expiry->lt($issue)) {
            $errors['expiry_date'] = 'The expiry date cannot be before the issue date.';
        }

        if ($issue !== null && $maturity !== null && $maturity->lt($issue)) {
            $errors['maturity_date'] = 'The maturity date cannot be before the issue date.';
        }

        if ($amount !== null) {
            $others = $master->activeB2bMinor($existing?->id);
            $total = $others + Money::toMinor($amount);
            $masterMinor = Money::toMinor((string) $master->amount);

            if ($total > $masterMinor) {
                $errors['amount'] = 'Back-to-Back L/Cs would total '.Money::fromMinor($total).' '.$master->currency.', more than the Master L/C value of '.Money::fromMinor($masterMinor).' '.$master->currency.'. The most this one can be is '.Money::fromMinor(max(0, $masterMinor - $others)).'.';
            } elseif (($cap = config('buyingcore.lc.b2b_max_percent')) !== null) {
                $capMinor = intdiv($masterMinor * (int) round(((float) $cap) * 100), 10000);

                if ($total > $capMinor) {
                    $errors['amount'] = 'Back-to-Back L/Cs would total '.Money::fromMinor($total).' '.$master->currency.', more than the configured '.rtrim(rtrim(number_format((float) $cap, 2, '.', ''), '0'), '.').'% of the Master L/C ('.Money::fromMinor($capMinor).').';
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'lc_number' => $number,
            'supplier_id' => $supplierId,
            'purpose' => $purpose,
            'issuing_bank' => $bank,
            'amount' => $amount,
            'issue_date' => $issue->toDateString(),
            'expiry_date' => $expiry->toDateString(),
            'maturity_date' => $maturity?->toDateString(),
            'notes' => $this->text($data['notes'] ?? null, 2000),
        ];
    }

    /** @param  array<string, string>  $errors */
    private function lcNumber(mixed $value, string $field, array &$errors): ?string
    {
        $text = strtoupper(trim(preg_replace('/\s+/', ' ', (string) ($value ?? '')) ?? ''));

        if ($text === '' || strlen($text) > 40 || ! preg_match('#^[A-Z0-9][A-Z0-9 /.\-]*$#', $text)) {
            $errors[$field] = 'Enter the L/C number (letters, digits, space, / . - only, up to 40 characters).';

            return null;
        }

        return $text;
    }

    /** @param  array<string, string>  $errors */
    private function requiredDate(mixed $value, string $field, string $label, array &$errors): ?\Carbon\Carbon
    {
        $date = $this->parseDate($value, $field, $errors);

        if ($date === null && ! isset($errors[$field])) {
            $errors[$field] = "Enter the {$label}.";
        }

        return $date;
    }
}
