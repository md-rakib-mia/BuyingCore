<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use OverflowException;

/**
 * Exact money arithmetic using integer minor units (paisa).
 *
 * Amounts travel as canonical two-decimal strings ("3500.00"), matching DECIMAL(12,2) columns.
 * Rounding rule everywhere: half-up (half away from zero).
 */
final class Money
{
    public const SYMBOL = '৳';

    /** Largest accepted magnitude in paisa: 9,999,999,999.99 (DECIMAL(12,2) limit). */
    public const MAX_MINOR = 999_999_999_999;

    public static function toMinor(string|int|float|null $amount): int
    {
        if ($amount === null) {
            return 0;
        }

        if (is_float($amount)) {
            if (! is_finite($amount)) {
                throw new InvalidArgumentException('Not a valid money amount.');
            }

            $amount = sprintf('%.4F', $amount);
        }

        $text = trim((string) $amount);

        if ($text === '') {
            return 0;
        }

        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $text, $parts) !== 1) {
            throw new InvalidArgumentException('Not a valid money amount.');
        }

        $whole = ltrim($parts[2], '0');

        if (strlen($whole) > 10) {
            throw new OverflowException('Amount is too large.');
        }

        $fraction = $parts[3] ?? '';
        $cents = (int) str_pad(substr($fraction, 0, 2), 2, '0');

        if (strlen($fraction) > 2 && (int) $fraction[2] >= 5) {
            $cents++;
        }

        $minor = ((int) $whole) * 100 + $cents;
        self::assertInBounds($minor);

        return $parts[1] === '-' ? -$minor : $minor;
    }

    public static function fromMinor(int $minor): string
    {
        self::assertInBounds($minor);

        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);

        $whole = intdiv($abs, 100);
        $cents = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

        return $sign.$whole.'.'.$cents;
    }

    public static function normalize(string|int|float|null $amount): string
    {
        return self::fromMinor(self::toMinor($amount));
    }

    public static function add(
        string|int|float|null $a,
        string|int|float|null $b
    ): string {
        $left = self::toMinor($a);
        $right = self::toMinor($b);
        $result = $left + $right;
        self::assertInBounds($result);

        return self::fromMinor($result);
    }

    public static function sub(
        string|int|float|null $a,
        string|int|float|null $b
    ): string {
        $left = self::toMinor($a);
        $right = self::toMinor($b);
        $result = $left - $right;
        self::assertInBounds($result);

        return self::fromMinor($result);
    }

    /**
     * @param  iterable<int|string, string|int|float|null>  $amounts
     */
    public static function sum(iterable $amounts): string
    {
        $total = 0;

        foreach ($amounts as $amount) {
            $total += self::toMinor($amount);
            self::assertInBounds($total);
        }

        return self::fromMinor($total);
    }

    public static function mul(
        string|int|float|null $unitPrice,
        int $quantity
    ): string {
        if ($quantity < 0) {
            throw new InvalidArgumentException('Quantity cannot be negative.');
        }

        $unit = self::toMinor($unitPrice);

        if ($quantity !== 0 && abs($unit) > intdiv(self::MAX_MINOR, $quantity)) {
            throw new OverflowException('Amount is too large.');
        }

        return self::fromMinor($unit * $quantity);
    }

    public static function percentOf(
        string|int|float|null $amount,
        string $percent
    ): string {
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', trim($percent)) !== 1) {
            throw new InvalidArgumentException('A percentage must be a number with at most two decimals.');
        }

        $basisPoints = self::toMinor($percent);

        if ($basisPoints > 10_000) {
            throw new InvalidArgumentException('A percentage cannot be greater than 100.');
        }

        $minor = self::toMinor($amount);

        if ($minor < 0) {
            throw new InvalidArgumentException('Cannot take a percentage of a negative amount.');
        }

        return self::fromMinor(intdiv($minor * $basisPoints + 5_000, 10_000));
    }

    public static function cmp(
        string|int|float|null $a,
        string|int|float|null $b
    ): int {
        $left = self::toMinor($a);
        $right = self::toMinor($b);

        return $left <=> $right;
    }

    public static function compare(
        string|int|float|null $a,
        string|int|float|null $b
    ): int {
        return self::cmp($a, $b);
    }

    public static function isZero(string|int|float|null $amount): bool
    {
        return self::toMinor($amount) === 0;
    }

    public static function isPositive(string|int|float|null $amount): bool
    {
        return self::toMinor($amount) > 0;
    }

    public static function isValidInput(mixed $value): bool
    {
        if (! is_string($value) && ! is_int($value)) {
            return false;
        }

        return preg_match('/^\d{1,10}(\.\d{1,2})?$/', trim((string) $value)) === 1;
    }

    public static function format(
        string|int|float|null $amount,
        string $symbol = self::SYMBOL
    ): string {
        $minor = self::toMinor($amount);
        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);

        $whole = number_format(intdiv($abs, 100), 0, '.', ',');
        $cents = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

        return $sign.$symbol.$whole.'.'.$cents;
    }

    public static function short(
        string|int|float|null $amount,
        string $symbol = self::SYMBOL
    ): string {
        $formatted = self::format($amount, $symbol);

        return str_ends_with($formatted, '.00') ? substr($formatted, 0, -3) : $formatted;
    }

    private static function assertInBounds(int $minor): void
    {
        if ($minor === PHP_INT_MIN || abs($minor) > self::MAX_MINOR) {
            throw new OverflowException('Amount is too large.');
        }
    }
}