<?php

namespace App\Services\Concerns;

use App\Support\Money;
use Carbon\Carbon;
use InvalidArgumentException;
use OverflowException;
use Throwable;

/** Small input-normalising helpers shared by the purchasing, QC and expense services. */
trait CleansInput
{
    protected function text(mixed $value, int $max): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /** @param  array<string, string>  $errors */
    protected function parseDate(mixed $value, string $field, array &$errors): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value->copy()->startOfDay();
        }

        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->startOfDay();
        } catch (Throwable) {
            $errors[$field] = 'Enter a valid date.';

            return null;
        }
    }

    /**
     * Returns a normalised, strictly positive amount or null (and records an error).
     *
     * @param  array<string, string>  $errors
     */
    protected function positiveAmount(mixed $value, string $field, array &$errors, string $label = 'amount'): ?string
    {
        $raw = trim((string) ($value ?? ''));

        try {
            if (Money::isValidInput($raw) && Money::isPositive(Money::normalize($raw))) {
                return Money::normalize($raw);
            }
        } catch (InvalidArgumentException|OverflowException) {
            // fall through to the error below
        }

        $errors[$field] = "Enter a {$label} above zero with at most 2 decimals.";

        return null;
    }

    /** @param  array<string, string>  $errors */
    protected function positiveInt(mixed $value, string $field, array &$errors, int $max = 1_000_000, string $label = 'quantity'): ?int
    {
        $raw = is_string($value) ? trim($value) : $value;

        if (is_int($raw) || (is_string($raw) && preg_match('/^\d{1,9}$/', $raw) === 1)) {
            $int = (int) $raw;

            if ($int >= 1 && $int <= $max) {
                return $int;
            }
        }

        $errors[$field] = "Enter a whole {$label} from 1 to ".number_format($max).'.';

        return null;
    }

    /** @param  array<string, string>  $errors */
    protected function nonNegativeInt(mixed $value, string $field, array &$errors, int $max = 1_000_000): ?int
    {
        $raw = is_string($value) ? trim($value) : $value;

        if ($raw === null || $raw === '') {
            return 0;
        }

        if (is_int($raw) || (is_string($raw) && preg_match('/^\d{1,9}$/', $raw) === 1)) {
            $int = (int) $raw;

            if ($int >= 0 && $int <= $max) {
                return $int;
            }
        }

        $errors[$field] = 'Enter a whole number from 0 to '.number_format($max).'.';

        return null;
    }
}
