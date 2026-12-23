<?php

namespace App\Services;

use App\Support\Money;
use InvalidArgumentException;
use OverflowException;

/**
 * Converts a BDT amount to English words, for example
 * 101000 => "Taka One Hundred One Thousand Only".
 *
 * Fractions: the amount is first rounded half-up to 2 decimals, then the
 * fractional part is written as paisa:
 *   1250.50 => "Taka One Thousand Two Hundred Fifty and Fifty Paisa Only"
 *   0.99    => "Taka Zero and Ninety Nine Paisa Only"
 *
 * Systems (config buyingcore.amount_words_system):
 *   international => Thousand, Million, Billion   (default, matches the spec example)
 *   south_asian   => Thousand, Lakh, Crore
 *
 * Accepts non-negative decimal strings or integers up to 999,999,999,999.99.
 * Floats are rejected on purpose.
 */
class AmountInWords
{
    private const ONES = [
        'Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen',
    ];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public function toWords(string|int $amount, ?string $system = null): string
    {
        $system ??= (string) config('buyingcore.amount_words_system', 'international');

        if (! in_array($system, ['international', 'south_asian'], true)) {
            throw new InvalidArgumentException("Unknown numbering system '{$system}'.");
        }

        $value = trim((string) $amount);

        if (! preg_match('/^\d+(\.\d+)?$/', $value)) {
            throw new InvalidArgumentException('Amount must be a non-negative decimal number.');
        }

        try {
            $rounded = Money::normalize($value); // half-up to two decimals, no bcmath needed
        } catch (OverflowException) {
            throw new InvalidArgumentException('Amount is too large to convert to words.');
        }

        [$wholePart, $paisaPart] = explode('.', $rounded);
        $taka = (int) $wholePart;
        $paisa = (int) $paisaPart;

        $words = 'Taka '.($taka === 0 ? 'Zero' : $this->spell($taka, $system));

        if ($paisa > 0) {
            $words .= ' and '.$this->belowThousand($paisa).' Paisa';
        }

        return $words.' Only';
    }

    /**
     * Words for a commercial document in any configured currency, in the style used on export
     * documents: 45000.50 USD => "Say Forty-Five Thousand US Dollars and Fifty Cents Only".
     * Always uses the international system (Thousand, Million, Billion) and hyphenates tens.
     *
     * @throws InvalidArgumentException for an unknown currency or a bad amount
     */
    public function toCommercialWords(string|int $amount, string $currency): string
    {
        $names = config('buyingcore.currencies.'.$currency);

        if (! is_array($names)) {
            throw new InvalidArgumentException("Unknown currency '{$currency}'.");
        }

        $value = trim((string) $amount);

        if (! preg_match('/^\d+(\.\d+)?$/', $value)) {
            throw new InvalidArgumentException('Amount must be a non-negative decimal number.');
        }

        try {
            $rounded = Money::normalize($value);
        } catch (OverflowException) {
            throw new InvalidArgumentException('Amount is too large to convert to words.');
        }

        [$wholePart, $minorPart] = explode('.', $rounded);
        $whole = (int) $wholePart;
        $minor = (int) $minorPart;

        $words = 'Say '.($whole === 0 ? 'Zero' : $this->international($whole)).' '.($whole === 1 ? $names['major_one'] : $names['major']);

        if ($minor > 0) {
            $words .= ' and '.$this->belowThousand($minor).' '.($minor === 1 ? $names['minor_one'] : $names['minor']);
        }

        return $this->hyphenGuard($words).' Only';
    }

    /** Joins "Twenty One" style pairs only where a tens word is directly followed by a ones word. */
    private function hyphenGuard(string $words): string
    {
        return preg_replace_callback('/\b(Twenty|Thirty|Forty|Fifty|Sixty|Seventy|Eighty|Ninety) (One|Two|Three|Four|Five|Six|Seven|Eight|Nine)\b/', fn ($m) => $m[1].'-'.$m[2], $words) ?? $words;
    }

    private function spell(int $n, string $system): string
    {
        return $system === 'south_asian' ? $this->southAsian($n) : $this->international($n);
    }

    private function international(int $n): string
    {
        $parts = [];

        foreach ([1000000000 => 'Billion', 1000000 => 'Million', 1000 => 'Thousand'] as $unit => $name) {
            if ($n >= $unit) {
                $parts[] = $this->belowThousand(intdiv($n, $unit)).' '.$name;
                $n %= $unit;
            }
        }

        if ($n > 0) {
            $parts[] = $this->belowThousand($n);
        }

        return implode(' ', $parts);
    }

    private function southAsian(int $n): string
    {
        $parts = [];

        $crore = intdiv($n, 10000000);
        $n %= 10000000;

        if ($crore > 0) {
            $parts[] = $this->international($crore).' Crore';
        }

        $lakh = intdiv($n, 100000);
        $n %= 100000;

        if ($lakh > 0) {
            $parts[] = $this->belowThousand($lakh).' Lakh';
        }

        $thousand = intdiv($n, 1000);
        $n %= 1000;

        if ($thousand > 0) {
            $parts[] = $this->belowThousand($thousand).' Thousand';
        }

        if ($n > 0) {
            $parts[] = $this->belowThousand($n);
        }

        return implode(' ', $parts);
    }

    /** Words for 1..999. */
    private function belowThousand(int $n): string
    {
        $parts = [];

        if ($n >= 100) {
            $parts[] = self::ONES[intdiv($n, 100)].' Hundred';
            $n %= 100;
        }

        if ($n >= 20) {
            $parts[] = self::TENS[intdiv($n, 10)].($n % 10 > 0 ? ' '.self::ONES[$n % 10] : '');
        } elseif ($n > 0) {
            $parts[] = self::ONES[$n];
        }

        return implode(' ', $parts);
    }
}
