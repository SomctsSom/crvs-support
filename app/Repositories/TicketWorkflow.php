<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Notifier;

/**
 * Connects support tickets to ICT tasks:
 *   ticket → (documents) → triage call → fixed on the spot | Ready → ICT task
 *   task assigned → ticket assignee synced; all linked tasks done → ticket resolved.
 */
final class TicketWorkflow
{
    public static function requiresDocument(array $t): bool
    {
        if (empty($t['category_id'])) {
            return false;
        }
        return (int) Database::value('SELECT requires_document FROM categories WHERE id = ?', [(int) $t['category_id']]) === 1;
    }

    public static function documentCount(int $ticketId): int
    {
        return (int) Database::value("SELECT COUNT(*) FROM attachments WHERE entity_type = 'ticket' AND entity_id = ?", [$ticketId]);
    }

    public static function linkedTasks(int $ticketId): array
    {
        return Database::all(
            'SELECT k.id, k.ref, k.title, k.status, k.priority, k.assigned_to, k.started_at, k.completed_at, k.created_at,
                    u.full_name AS assignee_name, sp.name AS sprint_name
               FROM tasks k
          LEFT JOIN users u ON u.id = k.assigned_to
          LEFT JOIN sprints sp ON sp.id = k.sprint_id
              WHERE k.ticket_id = ?
           ORDER BY k.id',
            [$ticketId]
        );
    }

    /**
     * Workflow stage for the progress stepper on the ticket page.
     * 1 Requested · 2 Documents · 3 Triage call · 4 ICT task · 5 Officer assigned · 6 Done
     */
    public static function stage(array $t, array $tasks, bool $needsDoc, int $docs): int
    {
        if (in_array($t['status'], ['resolved', 'closed'], true)) {
            return 6;
        }
        if ($tasks) {
            foreach ($tasks as $k) {
                if ($k['assigned_to'] && $k['status'] !== 'cancelled') {
                    return 5;
                }
            }
            return 4;
        }
        if ($t['first_response_at'] || in_array($t['status'], ['in_progress', 'pending_user'], true)) {
            return 3;
        }
        if ($needsDoc && $docs === 0) {
            return 1;
        }
        return 2;
    }

    /** Active sprint id, if any. */
    public static function activeSprintId(): ?int
    {
        $id = Database::value("SELECT id FROM sprints WHERE status = 'active' ORDER BY started_at DESC, id DESC LIMIT 1");
        return $id ? (int) $id : null;
    }

    /**
     * Create the ICT task for a ticket.
     * @param array{title:string, description:?string, sprint_id:?int, assigned_to:?int, status:string, created_by:int, priority:string, unit_id:?int, started_at?:?string, completed_at?:?string, due_date?:?string} $o
     */
    public static function createTask(array $t, array $o): int
    {
        $ref = \App\Core\Refs::next('TSK');
        $id = Database::insert('tasks', [
            'ref'          => $ref,
            'title'        => $o['title'],
            'description'  => $o['description'],
            'unit_id'      => $o['unit_id'],
            'assigned_to'  => $o['assigned_to'],
            'created_by'   => $o['created_by'],
            'priority'     => $o['priority'],
            'status'       => $o['status'],
            'source'       => 'ticket',
            'ticket_id'    => (int) $t['id'],
            'sprint_id'    => $o['sprint_id'],
            'due_date'     => $o['due_date'] ?? ($t['resolve_due_at'] ? substr((string) $t['resolve_due_at'], 0, 10) : null),
            'started_at'   => $o['started_at'] ?? null,
            'completed_at' => $o['completed_at'] ?? null,
        ]);
        Audit::event('task', $id, 'created', null, $ref, 'Generated from ' . $t['ref']);
        Audit::log('task.create', 'task', $id, ['from_ticket' => $t['ref'], 'status' => $o['status'], 'sprint_id' => $o['sprint_id']]);
        return $id;
    }

    /** When a task's assignee changes, the linked open ticket follows it. */
    public static function syncAssignee(int $taskId): void
    {
        $k = Database::one('SELECT k.*, u.full_name AS assignee_name, u.unit_id AS assignee_unit FROM tasks k LEFT JOIN users u ON u.id = k.assigned_to WHERE k.id = ?', [$taskId]);
        if (!$k || !$k['ticket_id'] || !$k['assigned_to']) {
            return;
        }
        $t = TicketRepository::find((int) $k['ticket_id']);
        if (!$t || !in_array($t['status'], TicketRepository::OPEN, true) || (int) $t['assigned_to'] === (int) $k['assigned_to']) {
            return;
        }
        $updates = ['assigned_to' => (int) $k['assigned_to']];
        if ($k['assignee_unit']) {
            $updates['assigned_unit_id'] = (int) $k['assignee_unit'];
        }
        if (in_array($t['status'], ['new', 'assigned'], true)) {
            $updates['status'] = 'in_progress';
        }
        Database::update('tickets', (int) $t['id'], $updates);
        Audit::event('ticket', (int) $t['id'], 'assigned', $t['assignee_name'], $k['assignee_name'], 'ICT officer assigned through ' . $k['ref']);
        Notifier::send(
            [(int) $t['requester_id'], (int) $t['created_by']],
            $t['ref'] . ': ICT officer assigned',
            $k['assignee_name'] . ' is now handling your request (' . $k['ref'] . ').',
            '/tickets/' . $t['id']
        );
    }

    /**
     * After a task status change: resolve the ticket when every linked task is finished,
     * or put a resolved ticket back in progress when a task is reopened.
     */
    public static function afterTaskStatus(int $taskId, string $from, string $to, string $note = ''): ?string
    {
        $k = Database::one('SELECT k.*, u.full_name AS assignee_name FROM tasks k LEFT JOIN users u ON u.id = k.assigned_to WHERE k.id = ?', [$taskId]);
        if (!$k || !$k['ticket_id']) {
            return null;
        }
        $t = TicketRepository::find((int) $k['ticket_id']);
        if (!$t) {
            return null;
        }

        if ($to === 'done' && in_array($t['status'], TicketRepository::OPEN, true)) {
            $open = (int) Database::value("SELECT COUNT(*) FROM tasks WHERE ticket_id = ? AND status IN ('todo','in_progress','blocked')", [(int) $t['id']]);
            if ($open > 0) {
                Audit::event('ticket', (int) $t['id'], 'task_done', null, $k['ref'], $open . ' linked task(s) still open');
                return null;
            }
            $solver = $k['assigned_to'] ? (int) $k['assigned_to'] : uid();
            $resolution = $note !== '' ? $note : ('Completed by ' . ($k['assignee_name'] ?: 'ICT') . ' through ' . $k['ref'] . ': ' . $k['title']);
            Database::update('tickets', (int) $t['id'], [
                'status'            => 'resolved',
                'resolution'        => $resolution,
                'resolution_code'   => $t['kind'] === 'service_request' ? 'delivered' : 'fixed',
                'resolved_at'       => now(),
                'resolved_by'       => $solver,
                'assigned_to'       => $t['assigned_to'] ?: $solver,
                'first_response_at' => $t['first_response_at'] ?: now(),
            ]);
            Audit::event('ticket', (int) $t['id'], 'status', $t['status'], 'resolved', 'Auto-resolved: ' . $k['ref'] . ' marked Done. ' . str_limit($resolution, 380));
            Audit::log('ticket.resolve', 'ticket', (int) $t['id'], ['via_task' => $k['ref']]);
            Notifier::send(
                [(int) $t['requester_id'], (int) $t['created_by']],
                $t['ref'] . ' has been resolved',
                'ICT completed ' . $k['ref'] . '. Please confirm it works, or reopen it.',
                '/tickets/' . $t['id']
            );
            return $t['ref'];
        }

        if ($from === 'done' && $to !== 'done' && $t['status'] === 'resolved') {
            Database::update('tickets', (int) $t['id'], ['status' => 'in_progress', 'resolved_at' => null]);
            Audit::event('ticket', (int) $t['id'], 'reopened', 'resolved', 'in_progress', $k['ref'] . ' was moved back to ' . label('task_status', $to));
        }
        return null;
    }

    /** People who should be told a new ICT task is waiting in the backlog. */
    public static function taskManagers(?int $unitId): array
    {
        return Gate::usersWith('tasks.assign', $unitId);
    }
}
