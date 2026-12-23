<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Supplier portal: logins for a supplier's people, and the delivery confirmation they give on a placed purchase order.
 *
 * A supplier login sees only the purchase orders of its own supplier (PortalController scopes every query by
 * users.supplier_id). It cannot see prices of other suppliers, payments, notes, customers or any other module.
 * Callers must authorize first (staff: "suppliers" permission) except confirmDelivery, which checks ownership itself.
 */
class SupplierPortalService
{
    use CleansInput;

    public const MAX_LOGINS = 5;
    public const MIN_PASSWORD_LENGTH = 12;
    public const MAX_PROMISE_DAYS = 365;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param  array<string, mixed>  $data  name, email, username, password (temporary) @throws ValidationException */
    public function createLogin(Supplier $supplier, array $data, User $actor): User
    {
        $errors = [];

        if (! $supplier->is_active) {
            $errors['supplier'] = 'This supplier is inactive.';
        }

        $name = $this->text($data['name'] ?? null, 120);
        $name === null && $errors['name'] = 'Enter a name (up to 120 characters).';

        $email = trim((string) ($data['email'] ?? ''));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            $errors['email'] = 'Enter a valid email address.';
        } elseif (User::withTrashed()->where('email', $email)->exists()) {
            $errors['email'] = 'This email address is already in use.';
        }

        $username = trim((string) ($data['username'] ?? ''));
        if (preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $username) !== 1) {
            $errors['username'] = 'Username must be 3-40 characters (letters, digits, _ . -).';
        } elseif (User::withTrashed()->where('username', $username)->exists()) {
            $errors['username'] = 'This username is already in use.';
        }

        $password = (string) ($data['password'] ?? '');
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $errors['password'] = 'The temporary password must be at least '.self::MIN_PASSWORD_LENGTH.' characters.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($supplier, $name, $email, $username, $password, $actor) {
            // Lock the supplier row first: it serialises the login-count limit.
            $locked = Supplier::query()->whereKey($supplier->id)->lockForUpdate()->firstOrFail();

            if (User::query()->where('supplier_id', $locked->id)->count() >= self::MAX_LOGINS) {
                throw ValidationException::withMessages(['name' => 'At most '.self::MAX_LOGINS.' portal logins per supplier.']);
            }

            $user = new User(['name' => $name, 'email' => $email, 'username' => $username, 'password' => $password, 'terms_accepted_at' => now()]);

            try {
                // role, supplier_id and flags are intentionally not mass-assignable.
                $user->forceFill([
                    'role' => User::ROLE_SUPPLIER, 'supplier_id' => $locked->id, 'is_active' => true,
                    'must_change_password' => true, 'email_verified_at' => now(),
                ])->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['email' => 'This email address or username is already in use.']);
            }

            $this->audit->log('supplier.login_created', $user, ['supplier_id' => $locked->id, 'username' => $username], $actor);

            return $user;
        });
    }

    public function setLoginActive(Supplier $supplier, User $login, bool $active, User $actor): User
    {
        if (! $login->isSupplier() || $login->supplier_id !== $supplier->id) {
            throw ValidationException::withMessages(['login' => 'That login does not belong to this supplier.']);
        }

        $login->forceFill(['is_active' => $active])->save();
        $this->audit->log($active ? 'supplier.login_activated' : 'supplier.login_deactivated', $login, ['supplier_id' => $supplier->id], $actor);

        return $login;
    }

    /**
     * The supplier says when it will deliver. Allowed on a placed PO that is not yet fully received; may be changed until then.
     *
     * @throws ValidationException
     */
    public function confirmDelivery(PurchaseOrder $po, User $login, mixed $promisedDate): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $login, $promisedDate) {
            // First read of the transaction.
            $locked = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if (! $login->isSupplier() || $login->supplier_id === null || $locked->supplier_id !== $login->supplier_id || ! $login->is_active) {
                abort(404);
            }

            if (! $locked->canReceive()) {
                throw ValidationException::withMessages(['promised_date' => 'A delivery date can be given only on a placed order that has not been fully received.']);
            }

            $errors = [];
            $date = $this->parseDate($promisedDate, 'promised_date', $errors);
            if ($date === null && ! isset($errors['promised_date'])) {
                $errors['promised_date'] = 'Enter the date you will deliver.';
            } elseif ($date !== null && $date->lt(today())) {
                $errors['promised_date'] = 'The delivery date cannot be in the past.';
            } elseif ($date !== null && $date->gt(today()->addDays(self::MAX_PROMISE_DAYS))) {
                $errors['promised_date'] = 'The delivery date is too far ahead.';
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $before = $locked->promised_date?->toDateString();
            $locked->forceFill([
                'promised_date' => $date->toDateString(), 'supplier_confirmed_at' => now(), 'supplier_confirmed_by' => $login->id,
            ])->save();

            $this->audit->log('purchase_order.supplier_confirmed', $locked, [
                'po_number' => $locked->po_number, 'from' => $before, 'to' => $date->toDateString(),
            ], $login);

            return $locked;
        });
    }
}
