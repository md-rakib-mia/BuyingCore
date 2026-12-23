<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use RuntimeException;

/**
 * International (E.164) and Bangladeshi mobile number normalisation with HMAC blind indexing.
 *
 * - Bangladeshi numbers (017..., 88017..., +88017...) normalise to +8801XXXXXXXXX.
 * - International numbers (+14155552671, 00447911123456) normalise to E.164 (+[1-9]\d{6,14}).
 * - Blind indexes allow exact-match lookups on encrypted phone columns without decrypting rows.
 */
final class PhoneNumber
{
    private const BD_MOBILE_PATTERN = '/^\+8801[3-9]\d{8}$/';
    private const E164_PATTERN = '/^\+[1-9]\d{6,14}$/';

    /**
     * Normalise a local BD or international number to E.164 format, or return null if invalid.
     *
     * @param  bool  $bdOnly  Pass true for flows strictly limited to Bangladeshi mobile numbers.
     */
    public static function normalize(?string $raw, bool $bdOnly = false): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $hasPlus = str_starts_with($trimmed, '+');
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if ($digits === '') {
            return null;
        }

        // Convert "00" international call prefix (e.g. 0044...) into "+" form.
        if (! $hasPlus && str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $hasPlus = true;
        }

        // 1. Local Bangladeshi format: 01[3-9]XXXXXXXX (11 digits)
        if (! $hasPlus && str_starts_with($digits, '0') && strlen($digits) === 11) {
            $candidate = '+880'.substr($digits, 1);

            return preg_match(self::BD_MOBILE_PATTERN, $candidate) === 1 ? $candidate : null;
        }

        // 2. Bangladeshi format with country code (with or without leading +): 8801[3-9]XXXXXXXX
        if (str_starts_with($digits, '880')) {
            $candidate = '+'.$digits;

            return preg_match(self::BD_MOBILE_PATTERN, $candidate) === 1 ? $candidate : null;
        }

        // 3. Non-BD numbers are rejected when BD-only mode is requested.
        if ($bdOnly) {
            return null;
        }

        // 4. International E.164 number: requires explicit "+" or "00" prefix so ambiguous local
        //    numbers without country codes are not silently misrouted.
        if (! $hasPlus) {
            return null;
        }

        $candidate = '+'.$digits;

        return preg_match(self::E164_PATTERN, $candidate) === 1 ? $candidate : null;
    }

    public static function isValid(?string $raw, bool $bdOnly = false): bool
    {
        return self::normalize($raw, $bdOnly) !== null;
    }

    /**
     * Determine whether a valid number belongs to Bangladesh (+880).
     * Useful for deciding between local BD SMS gateways vs. Email OTP for foreign buyers.
     */
    public static function isBangladeshi(?string $raw): bool
    {
        $normalized = self::normalize($raw, bdOnly: true);

        return $normalized !== null;
    }

    /**
     * HMAC-SHA256 of an already-normalised E.164 number using the dedicated blind index key.
     */
    public static function blindIndex(string $normalized): string
    {
        if (preg_match(self::E164_PATTERN, $normalized) !== 1) {
            throw new InvalidArgumentException('PhoneNumber::blindIndex() requires a normalised E.164 phone number.');
        }

        $key = (string) config('buyingcore.blind_index_key');

        if ($key === '') {
            throw new RuntimeException('BLIND_INDEX_KEY is not configured. Set it in .env before storing phone numbers.');
        }

        return hash_hmac('sha256', $normalized, $key);
    }

    /**
     * Blind index for a raw user-supplied number, or null if the number is invalid.
     */
    public static function lookupIndex(?string $raw): ?string
    {
        $normalized = self::normalize($raw);

        return $normalized === null ? null : self::blindIndex($normalized);
    }

    /**
     * Constrain a query to rows whose indexed phone equals the given number.
     * An invalid number matches nothing (never "IS NULL").
     */
    public static function whereMatches(Builder $query, string $column, ?string $raw): Builder
    {
        $index = self::lookupIndex($raw);

        return $index === null
            ? $query->whereRaw('1 = 0')
            : $query->where($column, $index);
    }
}