<?php

namespace App\Services;

use App\Exceptions\OtpThrottledException;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Six-digit one-time codes.
 *
 * - The code is stored only as an HMAC-SHA256 keyed with APP_KEY and bound to the
 *   user and purpose, so a leaked table alone cannot be brute-forced offline.
 * - Expiry, attempt limit and resend interval come from config/buyingcore.php.
 * - A code works once; issuing a new one consumes any pending code.
 *
 * Callers must not reveal whether an account exists (account enumeration): show
 * the same message for unknown users and for failures.
 */
class OtpService
{
    public const PURPOSE_EMAIL = 'email_verification';

    public const RESULT_VERIFIED = 'verified';
    public const RESULT_INVALID = 'invalid';
    public const RESULT_EXPIRED = 'expired';
    public const RESULT_LOCKED = 'locked';

    /**
     * Create a new code and return the plain value for the caller to email.
     * The plain value is never stored or logged.
     *
     * @throws OtpThrottledException when asked again before the resend interval passed
     */
    public function issue(User $user, string $purpose = self::PURPOSE_EMAIL): string
    {
        return DB::transaction(function () use ($user, $purpose) {
            // Serialise concurrent requests for one user, also when no pending code exists yet.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $pending = OtpCode::query()
                ->where('user_id', $user->id)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->lockForUpdate()
                ->get();

            $latest = $pending->sortByDesc('id')->first();

            if ($latest !== null) {
                $retryAt = $latest->last_sent_at->copy()->addSeconds((int) config('buyingcore.otp.resend_seconds'));

                if ($retryAt->isFuture()) {
                    throw new OtpThrottledException(max(1, $retryAt->timestamp - now()->timestamp));
                }

                OtpCode::query()->whereIn('id', $pending->pluck('id'))->update(['consumed_at' => now()]);
            }

            $code = str_pad((string) random_int(0, 999999), (int) config('buyingcore.otp.length'), '0', STR_PAD_LEFT);

            OtpCode::create([
                'user_id' => $user->id,
                'purpose' => $purpose,
                'code_hash' => $this->hash($user, $purpose, $code),
                'attempts' => 0,
                'last_sent_at' => now(),
                'expires_at' => now()->addMinutes((int) config('buyingcore.otp.expiry_minutes')),
            ]);

            return $code;
        });
    }

    /**
     * Check a submitted code. Every check of a pending code counts as an attempt,
     * including malformed input. Returns one of the RESULT_* constants.
     */
    public function verify(User $user, string $code, string $purpose = self::PURPOSE_EMAIL): string
    {
        return DB::transaction(function () use ($user, $code, $purpose) {
            $otp = OtpCode::query()
                ->where('user_id', $user->id)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($otp === null) {
                return self::RESULT_INVALID;
            }

            if ($otp->isExpired()) {
                return self::RESULT_EXPIRED;
            }

            if (! $otp->hasAttemptsLeft()) {
                return self::RESULT_LOCKED;
            }

            $otp->attempts++;

            $submitted = trim($code);
            $matches = preg_match('/^\d{6}$/', $submitted) === 1
                && hash_equals($otp->code_hash, $this->hash($user, $purpose, $submitted));

            if ($matches) {
                $otp->consumed_at = now();
                $otp->save();

                return self::RESULT_VERIFIED;
            }

            $otp->save();

            return $otp->hasAttemptsLeft() ? self::RESULT_INVALID : self::RESULT_LOCKED;
        });
    }

    /** Verify an email-verification code and, on success, mark the email verified. */
    public function verifyEmail(User $user, string $code): string
    {
        return DB::transaction(function () use ($user, $code) {
            $result = $this->verify($user, $code, self::PURPOSE_EMAIL);

            if ($result === self::RESULT_VERIFIED) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            return $result;
        });
    }

    /** Housekeeping for the scheduler: delete codes expired more than a day ago. */
    public function purgeExpired(): int
    {
        return OtpCode::query()->where('expires_at', '<', now()->subDay())->delete();
    }

    private function hash(User $user, string $purpose, string $code): string
    {
        return hash_hmac('sha256', $user->id.'|'.$purpose.'|'.$code, (string) config('app.key'));
    }
}
