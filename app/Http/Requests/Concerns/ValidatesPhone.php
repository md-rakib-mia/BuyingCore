<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Support\PhoneNumber;
use Closure;

trait ValidatesPhone
{
    /**
     * Shared validation rule supporting both Bangladeshi mobile numbers and international E.164 numbers.
     */
    protected function phoneRule(bool $bdOnly = false): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($bdOnly): void {
            $raw = is_scalar($value) ? (string) $value : null;

            if (! PhoneNumber::isValid($raw, $bdOnly)) {
                $fail(
                    $bdOnly
                        ? 'Enter a valid Bangladeshi mobile number, for example 01712345678.'
                        : 'Enter a valid phone number with country code (e.g. +14155552671) or a BD mobile number (e.g. 01712345678).'
                );
            }
        };
    }

    /**
     * Combine an optional separate country_code input with phone into a single E.164-ready string.
     */
    protected function mergePhoneWithCountryCode(string $phoneField = 'phone', string $codeField = 'country_code'): void
    {
        $rawPhone = $this->input($phoneField);
        if (! is_string($rawPhone)) {
            return;
        }

        $phone = trim($rawPhone);
        $code = is_string($this->input($codeField)) ? trim($this->input($codeField)) : '';

        if ($phone !== '' && $code !== '' && ! str_starts_with($phone, '+') && ! str_starts_with($phone, '00')) {
            $cleanCode = '+'.ltrim(preg_replace('/\D+/', '', $code) ?? '', '0');
            $localDigits = preg_replace('/\D+/', '', $phone) ?? '';

            // Strip trunk leading zero when combining with country code (e.g. +880 + 017... -> +88017...).
            if ($cleanCode !== '+' && str_starts_with($localDigits, '0')) {
                $localDigits = substr($localDigits, 1);
            }

            $phone = $cleanCode.$localDigits;
        }

        $this->merge([$phoneField => $phone]);
    }
}