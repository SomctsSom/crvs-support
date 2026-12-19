<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Role- and scope-based authorisation.
 *
 * A user's roles grant permissions; each grant carries a scope
 * (own, unit, district, all, granted). Scopes from several roles are combined.
 * Gate::where() turns the scopes into an SQL condition so lists, record pages,
 * dashboards and reports only ever read rows the user may see.
 */
final class Gate
{
    /** @var array<string, string[]>|null permission code => scopes */
    private static ?array $perms = null;

    /** Column mapping used to apply scopes per module. */
    private const MAP = [
        'tickets' => [
            'own'      => ['{a}.requester_id = ?', '{a}.created_by = ?', '{a}.assigned_to = ?', '{a}.resolved_by = ?'],
            'unit'     => '{a}.assigned_unit_id = ?',
            'district' => '{a}.district_id = ?',
        ],
        'changes' => [
            'own'  => ['{a}.created_by = ?', '{a}.implementer_id = ?'],
            'unit' => '{a}.unit_id = ?',
        ],
        'daily' => [
            'own'  => ['{a}.user_id = ?'],
            'unit' => '{a}.user_id IN (SELECT id FROM users WHERE unit_id = ?)',
        ],
        'tasks' => [
            'own'  => ['{a}.assigned_to = ?', '{a}.created_by = ?'],
            'unit' => '{a}.unit_id = ?',
        ],
    ];

    public static function permissions(): array
    {
        if (self::$perms !== null) {
            return self::$perms;
        }
        self::$perms = [];
        $uid = (int) (Auth::user()['id'] ?? 0);
        if (!$uid) {
            return self::$perms;
        }
        $rows = Database::all(
            'SELECT DISTINCT p.code, rp.scope
               FROM user_roles ur
               JOIN role_permissions rp ON rp.role_id = ur.role_id
               JOIN permissions p ON p.id = rp.permission_id
              WHERE ur.user_id = ?',
            [$uid]
        );
        foreach ($rows as $r) {
            self::$perms[$r['code']][] = $r['scope'];
        }
        return self::$perms;
    }

    public static function reset(): void
    {
        self::$perms = null;
    }

    public static function can(string $permission): bool
    {
        return !empty(self::permissions()[$permission]);
    }

    /** @return string[] */
    public static function scopes(string $permission): array
    {
        return self::permissions()[$permission] ?? [];
    }

    public static function hasScope(string $permission, string $scope): bool
    {
        return in_array($scope, self::scopes($permission), true);
    }

    public static function authorize(string $permission): void
    {
        if (!self::can($permission)) {
            throw new HttpException(403);
        }
    }

    /**
     * SQL condition limiting $module rows (table alias $alias) to what $permission allows.
     * @return array{0:string,1:array}
     */
    public static function where(string $permission, string $module, string $alias): array
    {
        $scopes = self::scopes($permission);
        if (!$scopes) {
            return ['0 = 1', []];
        }
        if (in_array('all', $scopes, true)) {
            return ['1 = 1', []];
        }
        $u = Auth::user();
        $map = self::MAP[$module] ?? [];
        $parts = [];
        $params = [];
        // Every scope narrower than "all" also includes the user's own records.
        foreach ((array) ($map['own'] ?? []) as $cond) {
            $parts[] = str_replace('{a}', $alias, $cond);
            $params[] = (int) $u['id'];
        }
        if (in_array('unit', $scopes, true) && !empty($u['unit_id']) && isset($map['unit'])) {
            $parts[] = str_replace('{a}', $alias, $map['unit']);
            $params[] = (int) $u['unit_id'];
        }
        if (in_array('district', $scopes, true) && !empty($u['district_id']) && isset($map['district'])) {
            $parts[] = str_replace('{a}', $alias, $map['district']);
            $params[] = (int) $u['district_id'];
        }
        return ['(' . implode(' OR ', $parts ?: ['0 = 1']) . ')', $params];
    }

    /** Whether $permission reaches one record of $module. */
    public static function allows(string $permission, string $module, array $row): bool
    {
        $scopes = self::scopes($permission);
        if (!$scopes) {
            return false;
        }
        if (in_array('all', $scopes, true)) {
            return true;
        }
        $u = Auth::user();
        $me = (int) $u['id'];
        $own = match ($module) {
            'tickets' => in_array($me, array_map('intval', [$row['requester_id'] ?? 0, $row['created_by'] ?? 0, $row['assigned_to'] ?? 0, $row['resolved_by'] ?? 0]), true),
            'changes' => in_array($me, array_map('intval', [$row['created_by'] ?? 0, $row['implementer_id'] ?? 0]), true),
            'daily'   => (int) ($row['user_id'] ?? 0) === $me,
            'tasks'   => in_array($me, array_map('intval', [$row['assigned_to'] ?? 0, $row['created_by'] ?? 0]), true),
            default   => false,
        };
        if ($own) {
            return true;
        }
        if (in_array('unit', $scopes, true) && !empty($u['unit_id'])) {
            $rowUnit = match ($module) {
                'tickets' => $row['assigned_unit_id'] ?? null,
                'daily'   => $row['owner_unit_id'] ?? null,
                default   => $row['unit_id'] ?? null,
            };
            if ($rowUnit !== null && (int) $rowUnit === (int) $u['unit_id']) {
                return true;
            }
        }
        if ($module === 'tickets' && in_array('district', $scopes, true) && !empty($u['district_id'])
            && (int) ($row['district_id'] ?? 0) === (int) $u['district_id']) {
            return true;
        }
        return false;
    }

    /**
     * Report access for the current user.
     * @return array{all:bool, unit_ids:int[], district_ids:int[]}|null  null = no access
     */
    public static function reportAccess(string $code): ?array
    {
        $scopes = self::scopes('reports.view');
        if (!$scopes) {
            return null;
        }
        if (in_array('all', $scopes, true)) {
            return ['all' => true, 'unit_ids' => [], 'district_ids' => []];
        }
        $u = Auth::user();
        $all = false;
        $units = [];
        $districts = [];
        $roleGrants = Database::all(
            'SELECT rra.restriction FROM role_report_access rra
               JOIN reports r ON r.id = rra.report_id
               JOIN user_roles ur ON ur.role_id = rra.role_id
              WHERE ur.user_id = ? AND r.code = ?',
            [(int) $u['id'], $code]
        );
        $found = false;
        foreach ($roleGrants as $g) {
            if ($g['restriction'] === 'none') {
                $all = true;
                $found = true;
            } elseif ($g['restriction'] === 'own_unit' && !empty($u['unit_id'])) {
                $units[] = (int) $u['unit_id'];
                $found = true;
            } elseif ($g['restriction'] === 'own_district' && !empty($u['district_id'])) {
                $districts[] = (int) $u['district_id'];
                $found = true;
            }
        }
        $userGrants = Database::all(
            'SELECT ura.unit_id, ura.district_id FROM user_report_access ura
               JOIN reports r ON r.id = ura.report_id
              WHERE ura.user_id = ? AND r.code = ? AND (ura.expires_on IS NULL OR ura.expires_on >= CURDATE())',
            [(int) $u['id'], $code]
        );
        foreach ($userGrants as $g) {
            $found = true;
            if ($g['unit_id'] === null && $g['district_id'] === null) {
                $all = true;
            }
            if ($g['unit_id'] !== null) {
                $units[] = (int) $g['unit_id'];
            }
            if ($g['district_id'] !== null) {
                $districts[] = (int) $g['district_id'];
            }
        }
        if (!$found) {
            return null;
        }
        return ['all' => $all, 'unit_ids' => array_values(array_unique($units)), 'district_ids' => array_values(array_unique($districts))];
    }

    /** Report codes the current user can open. */
    public static function reportCodes(): array
    {
        $codes = Database::column('SELECT code FROM reports ORDER BY sort_order');
        return array_values(array_filter($codes, static fn($c) => self::reportAccess($c) !== null));
    }

    /** Users holding a permission (any scope), optionally reaching a unit. */
    public static function usersWith(string $permission, ?int $unitId = null): array
    {
        $sql = 'SELECT DISTINCT u.id FROM users u
                  JOIN user_roles ur ON ur.user_id = u.id
                  JOIN role_permissions rp ON rp.role_id = ur.role_id
                  JOIN permissions p ON p.id = rp.permission_id
                 WHERE u.is_active = 1 AND p.code = ?';
        $params = [$permission];
        if ($unitId !== null) {
            $sql .= " AND (rp.scope = 'all' OR (rp.scope = 'unit' AND u.unit_id = ?))";
            $params[] = $unitId;
        }
        return array_map('intval', Database::column($sql, $params));
    }
}
