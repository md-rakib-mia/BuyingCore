<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public static function toMinorCases(): array
    {
        return [
            'whole taka' => ['3500', 350000],
            'two decimals' => ['3500.00', 350000],
            'one decimal' => ['0.5', 50],
            'zero' => ['0', 0],
            'empty string is zero' => ['', 0],
            'third digit 5 rounds up' => ['1.005', 101],
            'third digit 4 rounds down' => ['1.004', 100],
            'carry from cents' => ['0.995', 100],
            'negative' => ['-12.34', -1234],
            'float from a database SUM' => [1500.0, 150000],
            'float noise is absorbed' => [0.1 + 0.2, 30],
            'null is zero' => [null, 0],
            'integer' => [7, 700],
            'maximum' => ['9999999999.99', 999999999999],
        ];
    }

    #[DataProvider('toMinorCases')]
    public function testToMinor(string|int|float|null $input, int $expected): void
    {
        $this->assertSame($expected, Money::toMinor($input));
    }

    public static function invalidCases(): array
    {
        return ['letters' => ['abc'], 'exponent' => ['1e3'], 'two dots' => ['1.2.3'], 'comma' => ['1,000'], 'sign only' => ['-']];
    }

    #[DataProvider('invalidCases')]
    public function testToMinorRejectsMalformedInput(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::toMinor($input);
    }

    public function testToMinorRejectsAmountsAboveTheColumnLimit(): void
    {
        $this->expectException(OverflowException::class);
        Money::toMinor('10000000000.00');
    }

    public function testFromMinor(): void
    {
        $this->assertSame('0.00', Money::fromMinor(0));
        $this->assertSame('0.05', Money::fromMinor(5));
        $this->assertSame('3500.00', Money::fromMinor(350000));
        $this->assertSame('-12.34', Money::fromMinor(-1234));
    }

    public function testArithmeticHasNoFloatError(): void
    {
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('0.10', Money::sub('0.30', '0.20'));
        $this->assertSame('59.97', Money::mul('19.99', 3));
        $this->assertSame('420000.00', Money::mul('3500.00', 120));
        $this->assertSame('0.00', Money::mul('3500.00', 0));
    }

    public function testMultiplicationOverflowIsRejected(): void
    {
        $this->expectException(OverflowException::class);
        Money::mul('9999999999.99', 10_000_000_000);
    }

    public function testNegativeQuantityIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::mul('10.00', -1);
    }

    public static function percentCases(): array
    {
        return [
            '12.5 percent of 1000' => ['1000.00', '12.5', '125.00'],
            'half-up at the paisa' => ['100.05', '10', '10.01'],
            'half paisa rounds up' => ['0.05', '50', '0.03'],
            '10 percent of 33.33' => ['33.33', '10', '3.33'],
            '15 percent of 33.33 rounds up' => ['33.33', '15', '5.00'],
            'zero percent' => ['500.00', '0', '0.00'],
            'hundred percent' => ['500.00', '100', '500.00'],
            'two-decimal percent' => ['1000.00', '2.25', '22.50'],
        ];
    }

    #[DataProvider('percentCases')]
    public function testPercentOf(string $amount, string $percent, string $expected): void
    {
        $this->assertSame($expected, Money::percentOf($amount, $percent));
    }

    public static function badPercentCases(): array
    {
        return ['above 100' => ['100.01'], 'three decimals' => ['1.234'], 'negative' => ['-5'], 'text' => ['ten']];
    }

    #[DataProvider('badPercentCases')]
    public function testPercentOfRejectsBadPercentages(string $percent): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::percentOf('100.00', $percent);
    }

    public function testComparisonAndPredicates(): void
    {
        $this->assertSame(-1, Money::cmp('1.00', '1.01'));
        $this->assertSame(0, Money::cmp('1', '1.00'));
        $this->assertSame(1, Money::cmp('10.00', '9.99'));
        $this->assertSame(1, Money::compare('2.00', '1.00'));
        $this->assertTrue(Money::isPositive('0.01'));
        $this->assertFalse(Money::isPositive('0.00'));
        $this->assertFalse(Money::isPositive('-1.00'));
        $this->assertTrue(Money::isZero('0.00'));
    }

    public function testNormalize(): void
    {
        $this->assertSame('3500.00', Money::normalize('3500'));
        $this->assertSame('1.01', Money::normalize('1.005'));
        $this->assertSame('0.00', Money::normalize(''));
    }

    public static function inputCases(): array
    {
        return [
            ['10', true], ['10.5', true], ['10.55', true], ['0.01', true], [10, true],
            ['10.555', false], ['-1', false], ['abc', false], ['', false], ['1e3', false],
            ['1,000', false], ['12345678901', false], [' 5 ', true], [null, false], [1.5, false],
        ];
    }

    #[DataProvider('inputCases')]
    public function testIsValidInput(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, Money::isValidInput($value));
    }

    public function testFormatting(): void
    {
        $this->assertSame('৳3,500.00', Money::format('3500'));
        $this->assertSame('৳1,234,567.50', Money::format('1234567.5'));
        $this->assertSame('৳0.00', Money::format(null));
        $this->assertSame('-৳50.00', Money::format('-50'));
        $this->assertSame('৳3,500', Money::short('3500'));
        $this->assertSame('৳3,500.50', Money::short('3500.5'));
        $this->assertSame('3,500.00', Money::format('3500', ''));
    }
}
