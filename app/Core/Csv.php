<?php
declare(strict_types=1);

namespace App\Core;

final class Csv
{
    /** Stream a CSV download (UTF-8 with BOM for Excel) and stop. */
    public static function download(string $filename, array $headers, iterable $rows): never
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^\w.\-]/', '_', $filename) . '"');
        header('X-Content-Type-Options: nosniff');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map([self::class, 'safe'], array_values($row)), ',', '"', '');
        }
        fclose($out);
        exit;
    }

    /** Neutralise spreadsheet formula injection. */
    private static function safe(mixed $v): string
    {
        $s = (string) ($v ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($s)) {
            $s = "'" . $s;
        }
        return $s;
    }
}
