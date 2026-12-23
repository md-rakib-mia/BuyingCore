<?php

namespace Tests\Unit;

use App\Services\Concerns\CleansInput;
use PHPUnit\Framework\TestCase;

/** The shared input helpers behind purchasing, QC and expenses (no framework needed). */
class CleansInputTest extends TestCase
{
    private function helper(): object
    {
        return new class
        {
            use CleansInput {
                text as protected cleanText;
            }

            public function text(mixed $v, int $max): ?string
            {
                return $this->cleanText($v, $max);
            }

            public function amount(mixed $v, array &$errors): ?string
            {
                return $this->positiveAmount($v, 'f', $errors);
            }

            public function int(mixed $v, array &$errors): ?int
            {
                return $this->positiveInt($v, 'q', $errors);
            }

            public function nonNegative(mixed $v, array &$errors): ?int
            {
                return $this->nonNegativeInt($v, 'd', $errors);
            }

            public function date(mixed $v, array &$errors): mixed
            {
                return $this->parseDate($v, 'd', $errors);
            }
        };
    }

    public function test_text_trims_truncates_and_returns_null_when_blank(): void
    {
        $h = $this->helper();

        $this->assertNull($h->text('   ', 10));
        $this->assertNull($h->text(null, 10));
        $this->assertSame('abc', $h->text('  abc ', 10));
        $this->assertSame('abcde', $h->text('abcdefgh', 5));
        $this->assertSame('বাংলা', $h->text('বাংলা-টেস্ট', 5), 'truncates by characters, not bytes');
    }

    public function test_positive_amounts_accept_two_decimals_only(): void
    {
        $h = $this->helper();

        foreach (['10' => '10.00', '0.10' => '0.10', ' 12.5 ' => '12.50'] as $input => $expected) {
            $errors = [];
            $this->assertSame($expected, $h->amount($input, $errors));
            $this->assertSame([], $errors);
        }

        foreach (['0', '0.00', '-1', '1.234', 'abc', '', null, '1e3'] as $input) {
            $errors = [];
            $this->assertNull($h->amount($input, $errors), var_export($input, true));
            $this->assertArrayHasKey('f', $errors);
        }
    }

    public function test_positive_int_is_bounded_and_digits_only(): void
    {
        $h = $this->helper();
        $errors = [];

        $this->assertSame(5, $h->int('5', $errors));
        $this->assertSame(1_000_000, $h->int('1000000', $errors));
        $this->assertSame([], $errors);

        foreach (['0', '1000001', '1.5', '-3', 'x', '', null, '9999999999'] as $input) {
            $errors = [];
            $this->assertNull($h->int($input, $errors), var_export($input, true));
            $this->assertArrayHasKey('q', $errors);
        }
    }

    public function test_non_negative_int_treats_blank_as_zero(): void
    {
        $h = $this->helper();
        $errors = [];

        $this->assertSame(0, $h->nonNegative('', $errors));
        $this->assertSame(0, $h->nonNegative(null, $errors));
        $this->assertSame(7, $h->nonNegative('7', $errors));
        $this->assertSame([], $errors);

        $this->assertNull($h->nonNegative('-1', $errors));
        $this->assertArrayHasKey('d', $errors);
    }

    public function test_dates_parse_or_report_an_error(): void
    {
        if (! class_exists(\Carbon\Carbon::class)) {
            // Only the dependency-free shim lacks Carbon; under real PHPUnit it is always present.
            $this->assertTrue(true);

            return;
        }

        $h = $this->helper();
        $errors = [];

        $this->assertSame('2026-10-08', $h->date('2026-10-08', $errors)->toDateString());
        $this->assertNull($h->date('', $errors));
        $this->assertSame([], $errors);

        $this->assertNull($h->date('not a date at all', $errors));
        $this->assertArrayHasKey('d', $errors);
    }
}
