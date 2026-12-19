<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Paginator;

final class ChangeRepository
{
    public const TYPES = [
        'firewall' => ['Firewall policy', 'Address / service object', 'NAT / VIP', 'VPN', 'Admin account', 'Security profile', 'Routing / SD-WAN', 'Firmware upgrade'],
        'network'  => ['VLAN', 'Switch port', 'Routing', 'Wi-Fi / access point', 'Link / ISP', 'DHCP / DNS', 'Device firmware', 'Hardware replacement'],
        'database' => ['Schema change', 'Data correction', 'User / role', 'Backup / restore', 'Performance tuning', 'Version upgrade', 'Replication'],
        'github'   => ['Merge to main', 'Release / tag', 'Deployment', 'Branch protection', 'Repository access', 'Secrets / CI', 'Hotfix'],
        'security' => ['Access control', 'MFA / authentication', 'SIEM / logging rule', 'Endpoint protection', 'Vulnerability fix', 'Certificate', 'Account disabled'],
        'servers'  => ['OS patch', 'Service configuration', 'Storage', 'Virtual machine', 'Backup job', 'Scheduled task'],
        'apps'     => ['Version upgrade', 'Configuration', 'User / role', 'Integration', 'Form / workflow'],
        'other'    => [],
    ];

    /** Placeholder examples per area for the form. */
    public const HINTS = [
        'firewall' => ['FGT-HQ-01, VDOM root', 'Policy 37: service ALL, no security profiles', 'Policy 37: service HTTPS, AV + IPS profiles'],
        'network'  => ['SW-HQ-CORE-01, port Gi1/0/24', 'Port in VLAN 10 (Staff)', 'Port in VLAN 20 (Registration)'],
        'database' => ['crvs_prod (PostgreSQL), schema registry', 'No index on births.reg_date', 'Index idx_births_reg_date created'],
        'github'   => ['Repository, branch main, PR #123', 'Commit a1b2c3d (v1.9.11)', 'Commit e4f5a6b (v1.9.12)'],
        'security' => ['VPN user group, MFA settings', 'MFA optional for VPN users', 'MFA required for all VPN users'],
        'servers'  => ['srv-app-01 (Ubuntu 22.04)', 'Kernel 5.15.0-112', 'Kernel 5.15.0-118'],
        'apps'     => ['OpenCRVS production', 'Version 1.9.11', 'Version 1.9.12'],
        'other'    => ['What was changed', 'State before the change', 'State after the change'],
    ];

    private const SELECT = 'SELECT c.*, un.name AS unit_name, cu.full_name AS creator_name, iu.full_name AS implementer_name,
            au.full_name AS approver_name, vu.full_name AS verifier_name
       FROM changes c
  LEFT JOIN units un ON un.id = c.unit_id
  LEFT JOIN users cu ON cu.id = c.created_by
  LEFT JOIN users iu ON iu.id = c.implementer_id
  LEFT JOIN users au ON au.id = c.approver_id
  LEFT JOIN users vu ON vu.id = c.verified_by';

    public static function find(int $id): ?array
    {
        return Database::one(self::SELECT . ' WHERE c.id = ?', [$id]);
    }

    public static function search(string $tab, array $f): array
    {
        [$scopeSql, $params] = Gate::where('changes.view', 'changes', 'c');
        $where = [$scopeSql];
        $me = uid();
        switch ($tab) {
            case 'mine':
                $where[] = '(c.created_by = ? OR c.implementer_id = ?)';
                array_push($params, $me, $me);
                break;
            case 'approval':
                $where[] = "c.status = 'submitted'";
                break;
            case 'verify':
                $where[] = "c.status = 'completed'";
                break;
            case 'upcoming':
                $where[] = "c.status IN ('submitted','approved') AND c.planned_start >= CURDATE()";
                break;
        }
        foreach (['area' => 'c.area', 'status' => 'c.status', 'category' => 'c.category', 'unit_id' => 'c.unit_id', 'result' => 'c.result'] as $k => $col) {
            if (!empty($f[$k])) {
                $where[] = "{$col} = ?";
                $params[] = $f[$k];
            }
        }
        if (!empty($f['from']) && is_valid_date($f['from'])) {
            $where[] = 'COALESCE(c.actual_start, c.planned_start, c.created_at) >= ?';
            $params[] = $f['from'] . ' 00:00:00';
        }
        if (!empty($f['to']) && is_valid_date($f['to'])) {
            $where[] = 'COALESCE(c.actual_start, c.planned_start, c.created_at) <= ?';
            $params[] = $f['to'] . ' 23:59:59';
        }
        if (!empty($f['q'])) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%';
            $where[] = '(c.ref LIKE ? OR c.title LIKE ? OR c.system_asset LIKE ? OR c.changed_from LIKE ? OR c.changed_to LIKE ? OR c.reason LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        $whereSql = ' WHERE ' . implode(' AND ', $where);
        $total = (int) Database::value('SELECT COUNT(*) FROM changes c' . $whereSql, $params);
        $pg = new Paginator($total, 25);
        $rows = Database::all(self::SELECT . $whereSql . ' ORDER BY COALESCE(c.actual_start, c.planned_start, c.created_at) DESC, c.id DESC' . $pg->sql(), $params);
        return [$rows, $pg];
    }

    /** Creator or implementer, or a change approver, may edit while the record is open for editing. */
    public static function canEdit(array $c): bool
    {
        if (!in_array($c['status'], ['draft', 'rejected', 'returned'], true)) {
            return false;
        }
        $me = uid();
        return (int) $c['created_by'] === $me || (int) $c['implementer_id'] === $me || Gate::can('changes.approve');
    }

    public static function isOwner(array $c): bool
    {
        $me = uid();
        return (int) $c['created_by'] === $me || (int) $c['implementer_id'] === $me;
    }

    /** Hours of advance notice between submission and planned start. */
    public static function noticeHours(array $c): ?float
    {
        if (!$c['notice_sent_at'] || !$c['planned_start']) {
            return null;
        }
        return (strtotime($c['planned_start']) - strtotime($c['notice_sent_at'])) / 3600;
    }

    /** Short notice under the Standard: Normal 2 working days (48 h), Major 5 working days (120 h). */
    public static function shortNotice(array $c): bool
    {
        $h = self::noticeHours($c);
        if ($h === null) {
            return false;
        }
        return match ($c['category']) {
            'normal' => $h < 48,
            'major'  => $h < 120,
            default  => false,
        };
    }

    public static function implementers(): array
    {
        return Lookups::ictStaff();
    }

    public static function unitHeads(?int $unitId): array
    {
        if (!$unitId) {
            return [];
        }
        return array_map('intval', Database::column(
            "SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
              WHERE r.code = 'unit_head' AND u.unit_id = ? AND u.is_active = 1",
            [$unitId]
        ));
    }

    public static function ictUnits(): array
    {
        return Database::pairs('SELECT u.id, u.name FROM units u JOIN departments d ON d.id = u.department_id WHERE u.active = 1 AND d.is_ict = 1 ORDER BY u.name');
    }

    public static function defaultUnit(): ?int
    {
        $u = Auth::user();
        return !empty($u['unit_id']) ? (int) $u['unit_id'] : null;
    }
}
