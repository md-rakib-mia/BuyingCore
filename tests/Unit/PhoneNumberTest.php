<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public static function validNumbers(): array
    {
        return [
            'local format' => ['01712345678', '+8801712345678'],
            'international with plus' => ['+8801712345678', '+8801712345678'],
            'international without plus' => ['8801712345678', '+8801712345678'],
            'double-zero prefix' => ['008801712345678', '+8801712345678'],
            'spaces and dashes' => ['017-1234 5678', '+8801712345678'],
            'brackets' => ['(+880) 1712-345678', '+8801712345678'],
            'lowest operator digit' => ['01312345678', '+8801312345678'],
            'highest operator digit' => ['01912345678', '+8801912345678'],
            'us international' => ['+1 (415) 555-2671', '+14155552671'],
            'uk double-zero international' => ['0044 7911 123456', '+447911123456'],
            'germany international' => ['+49 30 1234567', '+49301234567'],
        ];
    }

    #[DataProvider('validNumbers')]
    public function testNormalizesValidNumbers(string $input, string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
        $this->assertTrue(PhoneNumber::isValid($input));
    }

    public static function invalidNumbers(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'letters' => ['abcdefghijk'],
            'too short' => ['0171234567'],
            'too long' => ['017123456789'],
            'unused operator digit 2' => ['01212345678'],
            'unused operator digit 0' => ['01012345678'],
            'foreign without plus or 00' => ['9101712345678'],
            'international starting with zero' => ['+01712345678'],
            'international too short' => ['+12345'],
            'international too long' => ['+1234567890123456'],
            'landline style' => ['0212345678'],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function testRejectsInvalidNumbers(?string $input): void
    {
        $this->assertNull(PhoneNumber::normalize($input));
        $this->assertFalse(PhoneNumber::isValid($input));
    }

    public function testBdOnlyModeRejectsNonBangladeshiNumbers(): void
    {
        $this->assertNull(PhoneNumber::normalize('+9101712345678', bdOnly: true));
        $this->assertFalse(PhoneNumber::isValid('+14155552671', bdOnly: true));
        $this->assertFalse(PhoneNumber::isBangladeshi('+14155552671'));
        $this->assertTrue(PhoneNumber::isBangladeshi('01712345678'));
    }

    public function testDifferentWritingsOfOneNumberNormalizeIdentically(): void
    {
        $forms = ['01712345678', '+88 01712-345678', '8801712345678', '00880 1712 345678'];

        $this->assertCount(1, array_unique(array_map([PhoneNumber::class, 'normalize'], $forms)));
    }
}