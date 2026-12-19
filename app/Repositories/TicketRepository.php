<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Paginator;

final class TicketRepository
{
    public const OPEN = ['new', 'assigned', 'in_progress', 'pending_user'];

    private const SELECT = "SELECT t.*, c.name AS category_name, c.requires_document, d.name AS district_name, d.state AS district_state,
            dep.name AS department_name, un.name AS unit_name,
            ru.full_name AS requester_full_name, ru.phone AS requester_user_phone, ru.email AS requester_user_email,
            au.full_name AS assignee_name, cu.full_name AS creator_name, rv.full_name AS resolver_name,
            (SELECT COUNT(*) FROM attachments a WHERE a.entity_type = 'ticket' AND a.entity_id = t.id) AS doc_count
       FROM tickets t
  LEFT JOIN categories c ON c.id = t.category_id
  LEFT JOIN districts d ON d.id = t.district_id
  LEFT JOIN departments dep ON dep.id = t.department_id
  LEFT JOIN units un ON un.id = t.assigned_unit_id
  LEFT JOIN users ru ON ru.id = t.requester_id
  LEFT JOIN users au ON au.id = t.assigned_to
  LEFT JOIN users cu ON cu.id = t.created_by
  LEFT JOIN users rv ON rv.id = t.resolved_by";

    public static function find(int $id): ?array
    {
        return Database::one(self::SELECT . ' WHERE t.id = ?', [$id]);
    }

    /**
     * @return array{0: array, 1: Paginator}
     */
    public static function search(string $tab, array $f): array
    {
        [$scopeSql, $params] = Gate::where('tickets.view', 'tickets', 't');
        $where = [$scopeSql];
        $me = (int) Auth::user()['id'];

        switch ($tab) {
            case 'mine':
                $where[] = '(t.requester_id = ? OR t.created_by = ?)';
                array_push($params, $me, $me);
                break;
            case 'assigned':
                $where[] = 't.assigned_to = ?';
                $where[] = "t.status IN ('assigned','in_progress','pending_user','new')";
                $params[] = $me;
                break;
            case 'queue':
                $where[] = 't.assigned_to IS NULL';
                $where[] = "t.status IN ('new','assigned','in_progress','pending_user')";
                break;
            case 'open':
                $where[] = "t.status IN ('new','assigned','in_progress','pending_user')";
                break;
        }
        if (!empty($f['kind']) && in_array($f['kind'], ['incident', 'service_request'], true)) {
            $where[] = 't.kind = ?';
            $params[] = $f['kind'];
        }
        if (!empty($f['status'])) {
            if ($f['status'] === 'overdue') {
                $where[] = "t.status IN ('new','assigned','in_progress','pending_user') AND t.resolve_due_at < NOW()";
            } else {
                $where[] = 't.status = ?';
                $params[] = $f['status'];
            }
        }
        foreach (['priority' => 't.priority', 'district_id' => 't.district_id', 'unit_id' => 't.assigned_unit_id', 'category_id' => 't.category_id', 'department_id' => 't.department_id'] as $k => $col) {
            if (!empty($f[$k])) {
                $where[] = "{$col} = ?";
                $params[] = $f[$k];
            }
        }
        if (!empty($f['from']) && is_valid_date($f['from'])) {
            $where[] = 't.created_at >= ?';
            $params[] = $f['from'] . ' 00:00:00';
        }
        if (!empty($f['to']) && is_valid_date($f['to'])) {
            $where[] = 't.created_at <= ?';
            $params[] = $f['to'] . ' 23:59:59';
        }
        if (!empty($f['q'])) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%';
            $where[] = '(t.ref LIKE ? OR t.title LIKE ? OR t.requester_name LIKE ? OR ru.full_name LIKE ? OR t.location LIKE ? OR t.asset_tag LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        $whereSql = ' WHERE ' . implode(' AND ', $where);
        $total = (int) Database::value('SELECT COUNT(*) FROM tickets t LEFT JOIN users ru ON ru.id = t.requester_id' . $whereSql, $params);
        $pg = new Paginator($total, 25);
        $canSeeInternal = Gate::can('tickets.work') || Gate::can('tickets.assign') || Gate::hasScope('tickets.view', 'all');
        $intFilter = $canSeeInternal ? '' : ' AND cm.is_internal = 0';
        $select = str_replace(
            '       FROM tickets t',
            ", (SELECT COUNT(*) FROM comments cm WHERE cm.entity_type = 'ticket' AND cm.entity_id = t.id{$intFilter}) AS comment_count,
            (SELECT cm.body FROM comments cm WHERE cm.entity_type = 'ticket' AND cm.entity_id = t.id{$intFilter} ORDER BY cm.id DESC LIMIT 1) AS latest_comment,
            (SELECT u2.full_name FROM comments cm JOIN users u2 ON u2.id = cm.user_id WHERE cm.entity_type = 'ticket' AND cm.entity_id = t.id{$intFilter} ORDER BY cm.id DESC LIMIT 1) AS latest_comment_by
       FROM tickets t",
            self::SELECT
        );
        $rows = Database::all(
            $select . $whereSql . " ORDER BY FIELD(t.status,'new','assigned','in_progress','pending_user','resolved','closed','rejected','cancelled'), t.priority, t.created_at DESC" . $pg->sql(),
            $params
        );
        return [$rows, $pg];
    }

    public static function comments(int $ticketId, bool $includeInternal): array
    {
        return Database::all(
            "SELECT cm.*, u.full_name FROM comments cm JOIN users u ON u.id = cm.user_id
              WHERE cm.entity_type = 'ticket' AND cm.entity_id = ?" . ($includeInternal ? '' : ' AND cm.is_internal = 0') . ' ORDER BY cm.created_at, cm.id',
            [$ticketId]
        );
    }

    public static function events(string $type, int $id): array
    {
        return Database::all(
            'SELECT e.*, u.full_name FROM entity_events e LEFT JOIN users u ON u.id = e.user_id
              WHERE e.entity_type = ? AND e.entity_id = ? ORDER BY e.created_at, e.id',
            [$type, $id]
        );
    }

    public static function isOverdue(array $t): bool
    {
        return in_array($t['status'], self::OPEN, true) && !empty($t['resolve_due_at']) && strtotime($t['resolve_due_at']) < time();
    }

    /** Can the current user work this ticket (change status, resolve, internal notes)? */
    public static function canWork(array $t): bool
    {
        $scopes = Gate::scopes('tickets.work');
        if (!$scopes) {
            return false;
        }
        if (in_array('all', $scopes, true)) {
            return true;
        }
        $u = Auth::user();
        if ((int) $t['assigned_to'] === (int) $u['id']) {
            return true;
        }
        return in_array('unit', $scopes, true) && !empty($u['unit_id']) && (int) $t['assigned_unit_id'] === (int) $u['unit_id'];
    }

    /** Can the current user assign or triage this ticket? */
    public static function canAssign(array $t): bool
    {
        $scopes = Gate::scopes('tickets.assign');
        if (in_array('all', $scopes, true)) {
            return true;
        }
        $u = Auth::user();
        return in_array('unit', $scopes, true) && !empty($u['unit_id'])
            && ((int) $t['assigned_unit_id'] === (int) $u['unit_id'] || $t['assigned_unit_id'] === null);
    }

    /** Can the current user pick the ticket up themselves? */
    public static function canTake(array $t): bool
    {
        if (!in_array($t['status'], self::OPEN, true) || (int) $t['assigned_to'] === uid()) {
            return false;
        }
        if (self::canAssign($t)) {
            return true;
        }
        $u = Auth::user();
        return Gate::can('tickets.work') && $t['assigned_to'] === null && !empty($u['unit_id']) && (int) $t['assigned_unit_id'] === (int) $u['unit_id'];
    }

    public static function isRequester(array $t): bool
    {
        $me = uid();
        return (int) $t['requester_id'] === $me || ((int) $t['created_by'] === $me && $t['requester_id'] === null);
    }

    /** Assignable ICT staff for this user: own unit only when the assign scope is "unit". */
    public static function assignableStaff(): array
    {
        if (Gate::hasScope('tickets.assign', 'all')) {
            return Lookups::ictStaff();
        }
        $unit = (int) (Auth::user()['unit_id'] ?? 0);
        return $unit ? Lookups::ictStaff($unit) : [];
    }

    public static function assignableUnits(): array
    {
        if (Gate::hasScope('tickets.assign', 'all')) {
            return Database::pairs('SELECT u.id, u.name FROM units u JOIN departments d ON d.id = u.department_id WHERE u.active = 1 AND d.is_ict = 1 ORDER BY u.name');
        }
        $unit = (int) (Auth::user()['unit_id'] ?? 0);
        return $unit ? Database::pairs('SELECT id, name FROM units WHERE id = ?', [$unit]) : [];
    }

    /** Notify the people who triage a unit's queue. */
    public static function triageUsers(?int $unitId, string $priority): array
    {
        $ids = [];
        if ($unitId) {
            $ids = Database::column(
                "SELECT DISTINCT u.id FROM users u
                   JOIN user_roles ur ON ur.user_id = u.id
                   JOIN role_permissions rp ON rp.role_id = ur.role_id
                   JOIN permissions p ON p.id = rp.permission_id
                  WHERE u.is_active = 1 AND p.code = 'tickets.assign' AND rp.scope = 'unit' AND u.unit_id = ?",
                [$unitId]
            );
        }
        $desk = Database::column("SELECT ur.user_id FROM user_roles ur JOIN roles r ON r.id = ur.role_id JOIN users u ON u.id = ur.user_id WHERE r.code = 'service_desk' AND u.is_active = 1");
        $ids = array_merge($ids, $desk);
        if ($priority === 'P1') {
            $ids = array_merge($ids, Database::column("SELECT ur.user_id FROM user_roles ur JOIN roles r ON r.id = ur.role_id JOIN users u ON u.id = ur.user_id WHERE r.code = 'director' AND u.is_active = 1"));
        }
        return array_map('intval', $ids);
    }
}
