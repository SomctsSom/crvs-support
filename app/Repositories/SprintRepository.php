<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Gate;

final class SprintRepository
{
    public const BOARD_COLUMNS = ['todo', 'in_progress', 'blocked', 'done'];

    private const TASK_SELECT = "SELECT k.*,
            un.name AS unit_name,
            au.full_name AS assignee_name,
            cu.full_name AS creator_name,
            t.ref AS ticket_ref,
            t.title AS ticket_title,
            t.status AS ticket_status,
            sp.name AS sprint_name,
            sp.status AS sprint_status,
            (SELECT COUNT(*) FROM comments cm WHERE cm.entity_type = 'task' AND cm.entity_id = k.id) AS comment_count,
            (SELECT cm.body FROM comments cm WHERE cm.entity_type = 'task' AND cm.entity_id = k.id ORDER BY cm.id DESC LIMIT 1) AS latest_comment,
            (SELECT u2.full_name FROM comments cm JOIN users u2 ON u2.id = cm.user_id WHERE cm.entity_type = 'task' AND cm.entity_id = k.id ORDER BY cm.id DESC LIMIT 1) AS latest_comment_by
       FROM tasks k
  LEFT JOIN units un ON un.id = k.unit_id
  LEFT JOIN users au ON au.id = k.assigned_to
  LEFT JOIN users cu ON cu.id = k.created_by
  LEFT JOIN tickets t ON t.id = k.ticket_id
  LEFT JOIN sprints sp ON sp.id = k.sprint_id";

    public static function all(): array
    {
        return Database::all(
            "SELECT s.*,
                    u.full_name AS creator_name,
                    SUM(CASE WHEN k.id IS NOT NULL AND k.status <> 'cancelled' THEN 1 ELSE 0 END) AS total_tasks,
                    SUM(CASE WHEN k.status = 'todo' THEN 1 ELSE 0 END) AS todo_tasks,
                    SUM(CASE WHEN k.status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_tasks,
                    SUM(CASE WHEN k.status = 'blocked' THEN 1 ELSE 0 END) AS blocked_tasks,
                    SUM(CASE WHEN k.status = 'done' THEN 1 ELSE 0 END) AS done_tasks
               FROM sprints s
          LEFT JOIN users u ON u.id = s.created_by
          LEFT JOIN tasks k ON k.sprint_id = s.id
           GROUP BY s.id
           ORDER BY FIELD(s.status, 'active', 'planned', 'completed'), s.start_date DESC, s.id DESC"
        );
    }

    public static function active(): ?array
    {
        return Database::one(
            "SELECT s.*,
                    u.full_name AS creator_name,
                    SUM(CASE WHEN k.id IS NOT NULL AND k.status <> 'cancelled' THEN 1 ELSE 0 END) AS total_tasks,
                    SUM(CASE WHEN k.status = 'todo' THEN 1 ELSE 0 END) AS todo_tasks,
                    SUM(CASE WHEN k.status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_tasks,
                    SUM(CASE WHEN k.status = 'blocked' THEN 1 ELSE 0 END) AS blocked_tasks,
                    SUM(CASE WHEN k.status = 'done' THEN 1 ELSE 0 END) AS done_tasks
               FROM sprints s
          LEFT JOIN users u ON u.id = s.created_by
          LEFT JOIN tasks k ON k.sprint_id = s.id
              WHERE s.status = 'active'
           GROUP BY s.id
           ORDER BY s.started_at DESC, s.id DESC
              LIMIT 1"
        );
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM sprints WHERE id = ?', [$id]);
    }

    /** Dropdown list of active & planned sprints (or all sprints when $includeCompleted is true). */
    public static function selectMap(bool $includeCompleted = false): array
    {
        $sql = "SELECT id, name, status FROM sprints"
            . ($includeCompleted ? '' : " WHERE status IN ('active','planned')")
            . " ORDER BY FIELD(status,'active','planned','completed'), start_date DESC";
        $out = [];
        foreach (Database::all($sql) as $r) {
            $tag = $r['status'] === 'active' ? ' (Active)' : ($r['status'] === 'planned' ? ' (Planned)' : ' (Completed)');
            $out[(int) $r['id']] = $r['name'] . $tag;
        }
        return $out;
    }

    public static function findTask(int $id): ?array
    {
        return Database::one(self::TASK_SELECT . ' WHERE k.id = ?', [$id]);
    }

    /**
     * Board tasks grouped by status column (todo, in_progress, blocked, done).
     * @return array{columns: array<string, array>, flat: array, counts: array<string, int>}
     */
    public static function boardTasks(?int $sprintId, string $sprintMode, array $filters): array
    {
        [$scopeSql, $params] = Gate::where('tasks.view', 'tasks', 'k');
        $where = [$scopeSql, "k.status IN ('todo','in_progress','blocked','done')"];

        if ($sprintMode === 'backlog') {
            $where[] = 'k.sprint_id IS NULL';
        } elseif ($sprintMode === 'sprint' && $sprintId !== null) {
            $where[] = 'k.sprint_id = ?';
            $params[] = $sprintId;
        }

        if (!empty($filters['only_mine'])) {
            $where[] = 'k.assigned_to = ?';
            $params[] = (int) $filters['only_mine'];
        }
        if (!empty($filters['unit_id'])) {
            $where[] = 'k.unit_id = ?';
            $params[] = (int) $filters['unit_id'];
        }
        if (!empty($filters['assigned_to'])) {
            $where[] = 'k.assigned_to = ?';
            $params[] = (int) $filters['assigned_to'];
        }
        if (!empty($filters['priority'])) {
            $where[] = 'k.priority = ?';
            $params[] = $filters['priority'];
        }
        if (!empty($filters['q'])) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']) . '%';
            $where[] = '(k.ref LIKE ? OR k.title LIKE ? OR k.description LIKE ? OR t.ref LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }

        $rows = Database::all(
            self::TASK_SELECT
            . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY k.board_order ASC, FIELD(k.priority, "P1", "P2", "P3", "P4"), k.due_date IS NULL, k.due_date ASC, k.id DESC',
            $params
        );

        $columns = ['todo' => [], 'in_progress' => [], 'blocked' => [], 'done' => []];
        foreach ($rows as $r) {
            if (isset($columns[$r['status']])) {
                $columns[$r['status']][] = $r;
            }
        }
        $counts = [];
        foreach ($columns as $k => $list) {
            $counts[$k] = count($list);
        }
        return ['columns' => $columns, 'flat' => $rows, 'counts' => $counts];
    }

    public static function tasksForSprint(?int $sprintId): array
    {
        [$scopeSql, $params] = Gate::where('tasks.view', 'tasks', 'k');
        $where = [$scopeSql, "k.status <> 'cancelled'"];
        if ($sprintId === null) {
            $where[] = 'k.sprint_id IS NULL';
        } else {
            $where[] = 'k.sprint_id = ?';
            $params[] = $sprintId;
        }
        return Database::all(
            self::TASK_SELECT
            . ' WHERE ' . implode(' AND ', $where)
            . " ORDER BY FIELD(k.status,'blocked','in_progress','todo','done'), FIELD(k.priority,'P1','P2','P3','P4'), k.due_date IS NULL, k.due_date, k.id DESC",
            $params
        );
    }

    /** Per-officer sprint task workload for executive & sprint views. */
    public static function officerWorkload(?int $sprintId = null): array
    {
        $sprintFilter = $sprintId !== null ? 'AND k.sprint_id = ?' : "AND k.status IN ('todo','in_progress','blocked','done')";
        $params = $sprintId !== null ? [$sprintId] : [];
        return Database::all(
            "SELECT u.id, u.full_name, un.name AS unit_name,
                    SUM(CASE WHEN k.status = 'todo' THEN 1 ELSE 0 END) AS todo_n,
                    SUM(CASE WHEN k.status = 'in_progress' THEN 1 ELSE 0 END) AS progress_n,
                    SUM(CASE WHEN k.status = 'blocked' THEN 1 ELSE 0 END) AS blocked_n,
                    SUM(CASE WHEN k.status = 'done' THEN 1 ELSE 0 END) AS done_n,
                    COUNT(k.id) AS total_n
               FROM tasks k
               JOIN users u ON u.id = k.assigned_to
          LEFT JOIN units un ON un.id = u.unit_id
              WHERE k.status <> 'cancelled' {$sprintFilter}
           GROUP BY u.id, u.full_name, un.name
           ORDER BY blocked_n DESC, progress_n DESC, total_n DESC",
            $params
        );
    }

    public static function daysRemaining(?array $sprint): ?int
    {
        if (!$sprint || empty($sprint['end_date'])) {
            return null;
        }
        return (int) floor((strtotime($sprint['end_date'] . ' 23:59:59') - time()) / 86400);
    }
}
