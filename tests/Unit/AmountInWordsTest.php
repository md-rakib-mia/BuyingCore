<?php

namespace Tests\Unit;

use App\Services\AmountInWords;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AmountInWordsTest extends TestCase
{
    public static function internationalCases(): array
    {
        return [
            'spec example' => ['101000', 'Taka One Hundred One Thousand Only'],
            'zero' => ['0', 'Taka Zero Only'],
            'hundred' => ['100', 'Taka One Hundred Only'],
            'twenty one' => ['21', 'Taka Twenty One Only'],
            'with paisa' => ['1250.50', 'Taka One Thousand Two Hundred Fifty and Fifty Paisa Only'],
            'paisa only' => ['0.99', 'Taka Zero and Ninety Nine Paisa Only'],
            'million' => ['1000000', 'Taka One Million Only'],
            'rounds up to whole taka' => ['1.995', 'Taka Two Only'],
            'large mixed' => ['12345678.90', 'Taka Twelve Million Three Hundred Forty Five Thousand Six Hundred Seventy Eight and Ninety Paisa Only'],
        ];
    }

    #[DataProvider('internationalCases')]
    public function testInternationalSystem(string $amount, string $expected): void
    {
        $this->assertSame($expected, (new AmountInWords())->toWords($amount, 'international'));
    }

    public static function southAsianCases(): array
    {
        return [
            'lakh' => ['100000', 'Taka One Lakh Only'],
            'lakh and thousand' => ['101000', 'Taka One Lakh One Thousand Only'],
            'crore' => ['12345678', 'Taka One Crore Twenty Three Lakh Forty Five Thousand Six Hundred Seventy Eight Only'],
            'below a lakh' => ['99999.99', 'Taka Ninety Nine Thousand Nine Hundred Ninety Nine and Ninety Nine Paisa Only'],
        ];
    }

    #[DataProvider('southAsianCases')]
    public function testSouthAsianSystem(string $amount, string $expected): void
    {
        $this->assertSame($expected, (new AmountInWords())->toWords($amount, 'south_asian'));
    }

    public static function rejectedCases(): array
    {
        return ['negative' => ['-5'], 'text' => ['abc'], 'above the column limit' => ['10000000000.00']];
    }

    #[DataProvider('rejectedCases')]
    public function testRejectsInvalidAmounts(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AmountInWords())->toWords($amount, 'international');
    }

    public function testRejectsUnknownNumberingSystem(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AmountInWords())->toWords('10', 'roman');
    }
}
