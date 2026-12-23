<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Time-based one-time passwords (RFC 6238) with HMAC-SHA1, 30-second steps and 6 digits: the
 * combination every authenticator app (Google, Microsoft, Aegis, 2FAS, ...) supports.
 *
 * Verified against the RFC 6238 test vectors in tests/Unit/TotpTest.php.
 */
final class Totp
{
    public const STEP_SECONDS = 30;
    public const DIGITS = 6;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** A new random 160-bit secret as 32 base32 characters. */
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /** The code for a time step (a step is floor(unix time / 30)). */
    public static function codeForStep(string $secret, int $step, int $digits = self::DIGITS): string
    {
        $key = self::base32Decode($secret);
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($binary % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function currentStep(?int $time = null): int
    {
        return intdiv($time ?? time(), self::STEP_SECONDS);
    }

    /**
     * Check a submitted code against the steps around now (one step either side, for clock drift).
     * Returns the matching step, or null. A step at or before $afterStep is refused, so a code that
     * was already accepted cannot be used a second time.
     */
    public static function verify(string $secret, string $code, ?int $time = null, int $window = 1, ?int $afterStep = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $code)) {
            return null;
        }

        $now = self::currentStep($time);
        $matched = null;

        // Every candidate is compared, without stopping early, so timing does not reveal which one matched.
        for ($step = $now - $window; $step <= $now + $window; $step++) {
            if ($step < 0) {
                continue;
            }

            if (hash_equals(self::codeForStep($secret, $step), $code) && ($afterStep === null || $step > $afterStep)) {
                $matched = $step;
            }
        }

        return $matched;
    }

    /** The otpauth:// address authenticator apps read from a QR code or "enter setup key" screens. */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account)
            .'?secret='.$secret
            .'&issuer='.rawurlencode($issuer)
            .'&algorithm=SHA1&digits='.self::DIGITS.'&period='.self::STEP_SECONDS;
    }

    public static function base32Encode(string $binary): string
    {
        $bits = '';
        foreach (str_split($binary) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper(preg_replace('/[\s=-]+/', '', $text) ?? '');

        if ($text === '' || strspn($text, self::ALPHABET) !== strlen($text)) {
            throw new InvalidArgumentException('Not a valid base32 secret.');
        }

        $bits = '';
        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
