<?php

namespace Tests\Unit;

use App\Support\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    public static function dangerousCells(): array
    {
        return [
            'formula' => ['=1+1', "'=1+1"],
            'hyperlink' => ['=HYPERLINK("http://x","y")', "'=HYPERLINK(\"http://x\",\"y\")"],
            'at sign' => ['@SUM(A1)', "'@SUM(A1)"],
            'plus expression' => ['+cmd|calc', "'+cmd|calc"],
            'minus expression' => ['-2+3cmd', "'-2+3cmd"],
            'tab' => ["\tcmd", "'\tcmd"],
            'carriage return' => ["\rcmd", "'\rcmd"],
        ];
    }

    #[DataProvider('dangerousCells')]
    public function test_cells_that_could_run_as_formulas_are_neutralised(string $input, string $expected): void
    {
        $this->assertSame($expected, Csv::cell($input));
    }

    public function test_ordinary_values_are_left_alone(): void
    {
        $this->assertSame('Rahim Traders', Csv::cell('Rahim Traders'));
        $this->assertSame('350000.00', Csv::cell('350000.00'));
        $this->assertSame('-25.50', Csv::cell('-25.50'), 'a plain negative number is not a formula');
        $this->assertSame('বাংলা নাম', Csv::cell('বাংলা নাম'));
        $this->assertSame('', Csv::cell(null));
        $this->assertSame('0', Csv::cell(0));
    }
}
