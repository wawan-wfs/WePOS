<?php

namespace App\Services;

final class WorkspaceCsv
{
    /** Prevent formula execution in desktop spreadsheet applications. */
    public static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        $text = (string) $value;
        if (preg_match('/^[\x00-\x20]*[=+\-@]|\A[\t\r\n]/u', $text) === 1) {
            return "'".$text;
        }
        return $text;
    }

    public static function write($stream, array $rows): void
    {
        fputcsv($stream, ['Referensi','Status','Nilai','Keterangan','Subjudul'], ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map(self::cell(...), [
                $row['title'], $row['status'], $row['value'], $row['detail'], $row['subtitle'],
            ]), ',', '"', '');
        }
    }
}
