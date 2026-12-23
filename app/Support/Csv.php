<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams CSV downloads. Cells that a spreadsheet could interpret as a formula (starting with
 * = + - @ tab or CR) are prefixed with an apostrophe, so a customer name like "=HYPERLINK(...)"
 * cannot run when staff open the export in Excel (CSV injection). The file starts with a UTF-8
 * byte-order mark so Excel shows Bangla text correctly.
 */
class Csv
{
    /**
     * @param  array<int, string>  $header
     * @param  iterable<int, array<int, string|int|float|null>>  $rows
     */
    public static function stream(string $filename, array $header, iterable $rows): StreamedResponse
    {
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?: 'export';

        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map([self::class, 'cell'], $header));

            foreach ($rows as $row) {
                fputcsv($out, array_map([self::class, 'cell'], $row));
            }

            fclose($out);
        }, $safeName.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $text = (string) $value;

        if ($text !== '' && ! is_numeric($text) && strpbrk($text[0], "=+-@\t\r") !== false) {
            return "'".$text;
        }

        return $text;
    }
}
