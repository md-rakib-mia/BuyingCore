<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserPermission;
use App\Support\PhoneNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Privileged account management. Only the Owner Admin may create, re-permission or
 * reset privileged accounts, and the Owner Admin role itself can never be granted
 * through this service (there is exactly one Owner Admin, created by the installer).
 *
 * New privileged accounts must change their password at first login.
 * Passwords are never written to the audit log.
 */
class UserAdminService
{
    public const MIN_PASSWORD_LENGTH = 12;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param  array<string, mixed>  $data  role (admin|staff), name, email, username, phone,
     *                                      password (temporary), permissions[] (staff only)
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function createPrivileged(array $data, User $actor): User
    {
        $this->assertOwner($actor, 'create privileged accounts');

        $errors = [];

        $role = (string) ($data['role'] ?? '');

        if (! in_array($role, [User::ROLE_ADMIN, User::ROLE_STAFF], true)) {
            $errors['role'] = 'Role must be Admin or Staff.';
        }

        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'Enter a name (up to 120 characters).';
        }

        $email = trim((string) ($data['email'] ?? ''));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            $errors['email'] = 'Enter a valid email address.';
        } elseif (User::withTrashed()->where('email', $email)->exists()) {
            $errors['email'] = 'This email address is already in use.';
        }

        $username = trim((string) ($data['username'] ?? ''));

        if (! preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $username)) {
            $errors['username'] = 'Username must be 3-40 characters (letters, digits, _ . -).';
        } elseif (User::withTrashed()->where('username', $username)->exists()) {
            $errors['username'] = 'This username is already in use.';
        }

        $password = (string) ($data['password'] ?? '');

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $errors['password'] = 'The temporary password must be at least '.self::MIN_PASSWORD_LENGTH.' characters.';
        }

        $phone = null;

        if (isset($data['phone']) && trim((string) $data['phone']) !== '') {
            $phone = PhoneNumber::normalize((string) $data['phone']);

            if ($phone === null) {
                $errors['phone'] = 'Enter a valid Bangladeshi mobile number.';
            }
        }

        $permissions = $role === User::ROLE_STAFF ? $this->cleanPermissions($data['permissions'] ?? [], $errors) : [];

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($name, $email, $username, $password, $phone, $role, $permissions, $actor) {
            $attributes = [
                'name' => $name,
                'email' => $email,
                'username' => $username,
                'password' => $password,
                'terms_accepted_at' => now(),
            ];

            if ($phone !== null) {
                $attributes['phone'] = $phone;
            }

            $user = new User($attributes);

            // role and flags are intentionally not mass-assignable.
            try {
                $user->forceFill([
                    'role' => $role,
                    'is_active' => true,
                    'must_change_password' => true,
                    'email_verified_at' => now(),
                ])->save();
            } catch (UniqueConstraintViolationException) {
                // Another request created the same email or username between our check and the insert.
                throw ValidationException::withMessages(['email' => 'This email address or username is already in use.']);
            }

            foreach ($permissions as $permission) {
                UserPermission::create(['user_id' => $user->id, 'permission' => $permission]);
            }

            $this->audit->log('staff.created', $user, ['role' => $role, 'permissions' => $permissions], $actor);

            return $user;
        });
    }

    /**
     * Replace a staff member's module permissions.
     *
     * @param  array<int, string>  $permissions
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function syncPermissions(User $target, array $permissions, User $actor): User
    {
        $this->assertOwner($actor, 'change permissions');

        if (! $target->isStaff()) {
            throw ValidationException::withMessages(['permissions' => 'Permissions are granted to staff accounts only. Admins have every module except settings and staff management.']);
        }

        $errors = [];
        $clean = $this->cleanPermissions($permissions, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($target, $clean, $actor) {
            $before = $target->permissions()->pluck('permission')->sort()->values()->all();

            $target->permissions()->delete();

            foreach ($clean as $permission) {
                UserPermission::create(['user_id' => $target->id, 'permission' => $permission]);
            }

            $target->unsetRelation('permissions');

            $this->audit->log('staff.permissions_changed', $target, ['before' => $before, 'after' => $clean], $actor);

            return $target;
        });
    }

    /**
     * Activate or deactivate an account.
     *  - nobody can change their own status or the Owner Admin's;
     *  - privileged accounts: Owner Admin only;
     *  - customer accounts: anyone with the "customers" permission.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function setActive(User $target, bool $active, User $actor): User
    {
        if ($target->id === $actor->id) {
            throw ValidationException::withMessages(['account' => 'You cannot change the status of your own account.']);
        }

        if ($target->isOwnerAdmin()) {
            throw new AuthorizationException('The Owner Admin account cannot be deactivated.');
        }

        if ($target->isPrivileged()) {
            $this->assertOwner($actor, 'change the status of privileged accounts');
        } elseif (! $actor->hasPermission('customers')) {
            throw new AuthorizationException('You are not allowed to manage customer accounts.');
        }

        $target->forceFill(['is_active' => $active]);

        if (! $active) {
            // Invalidate remember-me cookies. Active sessions are cut off by the "active" middleware.
            $target->forceFill(['remember_token' => Str::random(60)]);
        }

        $target->save();

        $this->audit->log($active ? 'account.activated' : 'account.deactivated', $target, ['role' => $target->role], $actor);

        return $target;
    }

    /**
     * Set a new temporary password on an Admin or Staff account. The user must change
     * it at next login.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function resetPassword(User $target, string $temporaryPassword, User $actor): User
    {
        $this->assertOwner($actor, 'reset passwords');

        if (! $target->isPrivileged() || $target->isOwnerAdmin()) {
            throw ValidationException::withMessages(['account' => 'Only Admin and Staff passwords can be reset here.']);
        }

        if (mb_strlen($temporaryPassword) < self::MIN_PASSWORD_LENGTH) {
            throw ValidationException::withMessages(['password' => 'The temporary password must be at least '.self::MIN_PASSWORD_LENGTH.' characters.']);
        }

        $target->forceFill([
            'password' => $temporaryPassword,
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ])->save();

        $this->audit->log('staff.password_reset', $target, ['role' => $target->role], $actor);

        return $target;
    }

    /**
     * @param  mixed  $input
     * @param  array<string, string>  $errors
     * @return array<int, string>
     */
    private function cleanPermissions(mixed $input, array &$errors): array
    {
        $clean = [];

        foreach (is_array($input) ? $input : [] as $permission) {
            $permission = (string) $permission;

            if (! in_array($permission, User::PERMISSIONS, true)) {
                $errors['permissions'] = "Unknown permission '{$permission}'.";
            } elseif (in_array($permission, User::OWNER_ONLY_PERMISSIONS, true)) {
                $errors['permissions'] = "The '{$permission}' permission is reserved for the Owner Admin.";
            } else {
                $clean[] = $permission;
            }
        }

        return array_values(array_unique($clean));
    }

    /** @throws AuthorizationException */
    private function assertOwner(User $actor, string $what): void
    {
        if (! $actor->isOwnerAdmin() || ! $actor->is_active) {
            throw new AuthorizationException("Only the Owner Admin can {$what}.");
        }
    }
}
