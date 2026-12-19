<?php
declare(strict_types=1);

namespace App\Core;

/** Reference numbers such as INC-2026-00001, SR-2026-00001, CR-2026-001, TSK-2026-0001. */
final class Refs
{
    private const WIDTH = ['INC' => 5, 'SR' => 5, 'CR' => 3, 'ECR' => 3, 'TSK' => 4];

    public static function next(string $prefix): string
    {
        $year = (int) date('Y');
        Database::run(
            'INSERT INTO counters (name, year, value) VALUES (?, ?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE value = LAST_INSERT_ID(value + 1)',
            [$prefix, $year]
        );
        $n = (int) Database::value('SELECT LAST_INSERT_ID()');
        return sprintf('%s-%d-%0' . (self::WIDTH[$prefix] ?? 4) . 'd', $prefix, $year, $n);
    }
}
