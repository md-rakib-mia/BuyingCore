<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class OwnerAdminSeeder extends Seeder
{
    /**
     * Creates the initial Owner Admin from ADMIN_* environment values.
     *
     * - Skips (with a warning) when the email or password is not configured.
     * - Never changes an existing account: no password reset, no role change.
     * - The new account must change its password at first login.
     * - The password is never printed or logged.
     */
    public function run(): void
    {
        $config = config('buyingcore.admin_bootstrap');

        $name = trim((string) ($config['name'] ?? ''));
        $email = trim((string) ($config['email'] ?? ''));
        $username = trim((string) ($config['username'] ?? ''));
        $password = (string) ($config['password'] ?? '');

        if ($email === '' || $password === '') {
            $this->command?->warn('Owner Admin not created: set ADMIN_EMAIL and ADMIN_INITIAL_PASSWORD in .env, then re-run.');

            return;
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->command?->error('Owner Admin not created: ADMIN_EMAIL is not a valid email address.');

            return;
        }

        if (! preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $username)) {
            $this->command?->error('Owner Admin not created: ADMIN_USERNAME must be 3-40 characters (letters, digits, _ . -).');

            return;
        }

        if (mb_strlen($password) < 12) {
            $this->command?->error('Owner Admin not created: ADMIN_INITIAL_PASSWORD must be at least 12 characters.');

            return;
        }

        $existing = User::withTrashed()
            ->where('email', $email)
            ->orWhere('username', $username)
            ->first();

        if ($existing !== null) {
            $message = $existing->role === User::ROLE_OWNER_ADMIN && $existing->email === $email
                ? 'Owner Admin already exists; left unchanged.'
                : 'Owner Admin not created: that email or username already belongs to another account.';

            $this->command?->warn($message);

            return;
        }

        $user = new User([
            'name' => $name !== '' ? $name : 'Owner Admin',
            'email' => $email,
            'username' => $username,
            'password' => $password,
            'terms_accepted_at' => now(),
        ]);

        // role and flags are intentionally not mass-assignable.
        $user->forceFill([
            'role' => User::ROLE_OWNER_ADMIN,
            'is_active' => true,
            'must_change_password' => true,
            'email_verified_at' => now(),
        ])->save();

        $this->command?->info('Owner Admin created. The password must be changed at first login.');
    }
}
