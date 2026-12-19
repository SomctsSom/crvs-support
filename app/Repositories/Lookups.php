<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/** Reference lists used by forms and filters. */
final class Lookups
{
    public static function departments(bool $activeOnly = true): array
    {
        return Database::pairs('SELECT id, name FROM departments' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY is_ict DESC, name');
    }

    public static function units(bool $activeOnly = true): array
    {
        return Database::pairs('SELECT id, name FROM units' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY name');
    }

    public static function districts(bool $activeOnly = true): array
    {
        return Database::pairs('SELECT id, CONCAT(name, " (", state, ")") FROM districts' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY state, name');
    }

    public static function categories(?string $kind = null): array
    {
        if ($kind) {
            return Database::pairs('SELECT id, name FROM categories WHERE active = 1 AND kind = ? ORDER BY sort_order, name', [$kind]);
        }
        return Database::pairs('SELECT id, name FROM categories WHERE active = 1 ORDER BY kind, sort_order, name');
    }

    /** All active categories with their defaults, for the ticket form script. */
    public static function categoryDefaults(): array
    {
        return Database::all('SELECT id, kind, name, default_unit_id, default_priority, requires_document FROM categories WHERE active = 1 ORDER BY kind, sort_order, name');
    }

    /** ICT staff who can be assigned work: everyone in an ICT unit. */
    public static function ictStaff(?int $unitId = null): array
    {
        $sql = 'SELECT u.id, CONCAT(u.full_name, " — ", un.name) FROM users u JOIN units un ON un.id = u.unit_id WHERE u.is_active = 1';
        $params = [];
        if ($unitId) {
            $sql .= ' AND u.unit_id = ?';
            $params[] = $unitId;
        }
        return Database::pairs($sql . ' ORDER BY un.name, u.full_name', $params);
    }

    public static function users(): array
    {
        return Database::pairs('SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name');
    }

    public static function roles(): array
    {
        return Database::pairs('SELECT id, name FROM roles ORDER BY id');
    }

    public static function sla(): array
    {
        $rows = Database::all('SELECT * FROM sla_policies ORDER BY priority');
        $out = [];
        foreach ($rows as $r) {
            $out[$r['priority']] = $r;
        }
        return $out;
    }
}
