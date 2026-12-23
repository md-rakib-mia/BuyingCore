<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Two-factor authentication with an authenticator app (TOTP) and one-time recovery codes.
 *
 * - Secrets are stored encrypted; activation requires verifying a live 6-digit TOTP code.
 * - Replay protection uses an atomic forward-only step update on `two_factor_last_step`.
 * - Recovery codes are generated with cryptographically uniform entropy and stored as hashes.
 * - All state mutations execute inside row-locked DB transactions to prevent race conditions.
 */
class TwoFactorService
{
    /** Unambiguous lowercase alphanumeric alphabet (excludes 0, 1, i, l, o). */
    private const RECOVERY_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Create and store a new unconfirmed secret. Returns it so it can be displayed for QR setup.
     */
    public function beginSetup(User $user): string
    {
        return DB::transaction(function () use ($user): string {
            $fresh = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($fresh->hasTwoFactor()) {
                throw ValidationException::withMessages([
                    'code' => 'Two-factor sign-in is already on for this account.',
                ]);
            }

            $secret = Totp::generateSecret();

            $fresh->forceFill([
                'two_factor_secret' => $secret,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_last_step' => null,
            ])->save();

            $user->forceFill($fresh->only([
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
                'two_factor_last_step',
            ]))->syncOriginal();

            return $secret;
        });
    }

    /**
     * Discard an unconfirmed pending setup so the user can restart cleanly.
     */
    public function cancelSetup(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $fresh = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($fresh->hasTwoFactor()) {
                throw ValidationException::withMessages([
                    'code' => 'Two-factor sign-in is already active. Use Disable to turn it off.',
                ]);
            }

            $this->clear($fresh);
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_last_step' => null,
            ])->syncOriginal();
        });
    }

    /**
     * Finish setup with a 6-digit code from the authenticator app.
     * Returns plain recovery codes (shown once).
     *
     * @return array<int, string>
     */
    public function confirm(User $user, string $code): array
    {
        $sanitized = $this->sanitizeTotpCode($code);

        return DB::transaction(function () use ($user, $sanitized): array {
            $fresh = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($fresh->hasTwoFactor() || blank($fresh->two_factor_secret)) {
                throw ValidationException::withMessages(['code' => 'Start the setup first.']);
            }

            $step = $sanitized !== null
                ? Totp::verify((string) $fresh->two_factor_secret, $sanitized)
                : null;

            if ($step === null) {
                throw ValidationException::withMessages([
                    'code' => 'That code is not correct. Enter the 6-digit code from your app and ensure your phone clock is automatic.',
                ]);
            }

            [$plain, $hashes] = $this->newRecoveryCodes();

            $fresh->forceFill([
                'two_factor_confirmed_at' => now(),
                'two_factor_last_step' => $step,
                'two_factor_recovery_codes' => $hashes,
            ])->save();

            $user->forceFill($fresh->only([
                'two_factor_confirmed_at',
                'two_factor_last_step',
                'two_factor_recovery_codes',
            ]))->syncOriginal();

            $this->audit->log('auth.2fa_enabled', $fresh, [], $fresh);

            return $plain;
        });
    }

    /**
     * Verify a 6-digit TOTP code or one-time recovery code during login or sensitive operations.
     */
    public function verifyLogin(User $user, string $input): bool
    {
        $input = trim($input);

        if (! $user->hasTwoFactor() || $input === '') {
            return false;
        }

        $sanitized = $this->sanitizeTotpCode($input);
        if ($sanitized !== null) {
            return $this->verifyAppCode($user, $sanitized);
        }

        return $this->consumeRecoveryCode($user, $input);
    }

    /**
     * Disable 2FA after verifying password and a current TOTP or recovery code.
     */
    public function disable(User $user, string $password, string $code): void
    {
        if (Setting::twoFactorRequired() && $user->isPrivileged()) {
            throw ValidationException::withMessages([
                'code' => 'Two-factor sign-in is required for staff accounts and cannot be turned off.',
            ]);
        }

        $this->assertPassword($user, $password);

        DB::transaction(function () use ($user, $code): void {
            $fresh = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (! $fresh->hasTwoFactor()) {
                throw ValidationException::withMessages(['code' => 'Two-factor sign-in is already off.']);
            }

            if (! $this->verifyLogin($fresh, $code)) {
                throw ValidationException::withMessages(['code' => 'That code is not correct.']);
            }

            $this->clear($fresh);
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_last_step' => null,
            ])->syncOriginal();

            $this->audit->log('auth.2fa_disabled', $fresh, [], $fresh);
        });
    }

    /**
     * Replace all recovery codes atomically. Returns the new plain codes (shown once).
     *
     * @return array<int, string>
     */
    public function regenerateRecoveryCodes(User $user, string $password): array
    {
        $this->assertPassword($user, $password);

        return DB::transaction(function () use ($user): array {
            $fresh = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (! $fresh->hasTwoFactor()) {
                throw ValidationException::withMessages(['password' => 'Turn on two-factor sign-in first.']);
            }

            [$plain, $hashes] = $this->newRecoveryCodes();
            $fresh->forceFill(['two_factor_recovery_codes' => $hashes])->save();
            $user->forceFill(['two_factor_recovery_codes' => $hashes])->syncOriginal();

            $this->audit->log('auth.2fa_recovery_renewed', $fresh, [], $fresh);

            return $plain;
        });
    }

    /**
     * Owner Admin action: reset another account's 2FA (e.g. lost device).
     */
    public function resetFor(User $target, User $actor): void
    {
        DB::transaction(function () use ($target, $actor): void {
            $fresh = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();
            $this->clear($fresh);
            $this->audit->log('auth.2fa_reset', $fresh, ['by' => $actor->getKey()], $actor);
        });
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    private function sanitizeTotpCode(string $input): ?string
    {
        $compact = preg_replace('/[\s-]+/', '', trim($input)) ?? '';

        return preg_match('/^\d{6}$/', $compact) === 1 ? $compact : null;
    }

    private function verifyAppCode(User $user, string $code): bool
    {
        $step = Totp::verify((string) $user->two_factor_secret, $code, null, 1, $user->two_factor_last_step);

        if ($step === null) {
            return false;
        }

        // Atomic forward-only claim prevents parallel replay within the same 30-second step.
        $claimed = User::query()
            ->whereKey($user->getKey())
            ->where(fn ($q) => $q->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->update(['two_factor_last_step' => $step]);

        if ($claimed !== 1) {
            return false;
        }

        $user->forceFill(['two_factor_last_step' => $step])->syncOriginal();

        return true;
    }

    private function consumeRecoveryCode(User $user, string $input): bool
    {
        $candidate = Str::lower(preg_replace('/\s+/', '', $input) ?? '');

        if (preg_match('/^[a-z0-9]{5}-?[a-z0-9]{5}$/', $candidate) !== 1) {
            return false;
        }

        $candidate = substr($candidate, 0, 5).'-'.substr($candidate, -5);

        return DB::transaction(function () use ($user, $candidate): bool {
            $fresh = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $hashes = $fresh?->two_factor_recovery_codes ?? [];
            $matched = null;

            // Intentionally check all hashes without early break to minimise timing leakage.
            foreach ($hashes as $i => $hash) {
                if (Hash::check($candidate, $hash)) {
                    $matched = $i;
                }
            }

            if ($matched === null || $fresh === null) {
                return false;
            }

            unset($hashes[$matched]);
            $remaining = array_values($hashes);

            $fresh->forceFill(['two_factor_recovery_codes' => $remaining])->save();
            $user->forceFill(['two_factor_recovery_codes' => $remaining])->syncOriginal();

            $this->audit->log('auth.2fa_recovery_used', $fresh, ['remaining' => count($remaining)], $fresh);

            return true;
        });
    }

    private function assertPassword(User $user, string $password): void
    {
        if (! Hash::check($password, (string) $user->password)) {
            throw ValidationException::withMessages(['password' => 'The password is not correct.']);
        }
    }

    private function clear(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /**
     * Generate cryptographically uniform recovery codes (XXXXX-XXXXX) and their bcrypt hashes.
     *
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    private function newRecoveryCodes(): array
    {
        $count = max(4, (int) config('buyingcore.two_factor.recovery_codes', 8));
        $maxIndex = strlen(self::RECOVERY_ALPHABET) - 1;
        $plain = [];
        $hashes = [];

        for ($i = 0; $i < $count; $i++) {
            $part1 = '';
            $part2 = '';

            for ($c = 0; $c < 5; $c++) {
                $part1 .= self::RECOVERY_ALPHABET[random_int(0, $maxIndex)];
                $part2 .= self::RECOVERY_ALPHABET[random_int(0, $maxIndex)];
            }

            $code = "{$part1}-{$part2}";
            $plain[] = $code;
            $hashes[] = Hash::make($code);
        }

        return [$plain, $hashes];
    }
}