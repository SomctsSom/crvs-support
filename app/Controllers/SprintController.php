<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Labels;
use App\Core\Notifier;
use App\Core\Refs;
use App\Core\Upload;
use App\Core\Validator;
use App\Repositories\Lookups;
use App\Repositories\SprintRepository;
use App\Repositories\TicketRepository;
use App\Repositories\TicketWorkflow;

final class SprintController extends Controller
{
    /** Interactive Kanban board for sprint task blocks. */
    public function board(): void
    {
        $this->authorize('tasks.view');

        $allSprints = SprintRepository::all();
        $activeSprint = SprintRepository::active();

        $sprintParam = query('sprint', '');
        $sprintMode = 'sprint';
        $selectedSprint = null;
        $selectedSprintId = null;

        if ($sprintParam === 'all') {
            $sprintMode = 'all';
        } elseif ($sprintParam === 'backlog') {
            $sprintMode = 'backlog';
        } elseif ($sprintParam !== '' && ctype_digit($sprintParam)) {
            $selectedSprint = SprintRepository::find((int) $sprintParam);
            if ($selectedSprint) {
                $selectedSprintId = (int) $selectedSprint['id'];
            } else {
                $sprintMode = 'all';
            }
        } elseif ($activeSprint) {
            $selectedSprint = $activeSprint;
            $selectedSprintId = (int) $activeSprint['id'];
        } else {
            $sprintMode = 'all';
        }

        // Scope toggle: My Tasks / My Unit / All ICT
        $hasAll = Gate::hasScope('tasks.view', 'all');
        $hasUnit = Gate::hasScope('tasks.view', 'unit') && !empty(auth_user()['unit_id']);
        $defaultView = ($hasAll && !Gate::can('tasks.create')) ? 'all' : ($hasAll ? 'all' : ($hasUnit ? 'unit' : 'mine'));
        $view = query('view', $defaultView);
        if ($view === 'all' && !$hasAll) {
            $view = $hasUnit ? 'unit' : 'mine';
        } elseif ($view === 'unit' && !$hasUnit && !$hasAll) {
            $view = 'mine';
        } elseif (!in_array($view, ['mine', 'unit', 'all'], true)) {
            $view = $defaultView;
        }

        $filters = [
            'only_mine'   => $view === 'mine' ? uid() : null,
            'unit_id'     => $view === 'unit' ? (int) (auth_user()['unit_id'] ?? 0) : (query('unit_id') !== '' ? (int) query('unit_id') : null),
            'assigned_to' => query('assigned_to') !== '' ? (int) query('assigned_to') : null,
            'priority'    => in_array(query('priority'), Labels::keys('priority'), true) ? query('priority') : '',
            'q'           => query('q'),
        ];

        $board = SprintRepository::boardTasks($selectedSprintId, $sprintMode, $filters);

        $canMoveMap = [];
        foreach ($board['flat'] as $k) {
            $canMoveMap[(int) $k['id']] = $this->canUpdateStatus($k);
        }

        $total = count($board['flat']);
        $done = $board['counts']['done'];
        $pct = $total > 0 ? (int) round($done * 100 / $total) : 0;

        $this->view('sprints/board', [
            'title'            => 'Sprint board',
            'sprints'          => $allSprints,
            'sprintOptions'    => SprintRepository::selectMap(true),
            'activeSprint'     => $activeSprint,
            'selectedSprint'   => $selectedSprint,
            'selectedSprintId' => $selectedSprintId,
            'sprintMode'       => $sprintMode,
            'daysLeft'         => SprintRepository::daysRemaining($selectedSprint),
            'view'             => $view,
            'hasAll'           => $hasAll,
            'hasUnit'          => $hasUnit,
            'columns'          => $board['columns'],
            'counts'           => $board['counts'],
            'total'            => $total,
            'pct'              => $pct,
            'canMoveMap'       => $canMoveMap,
            'canCreate'        => Gate::can('tasks.create'),
            'canManageSprints' => Gate::can('tasks.assign'),
            'units'            => Lookups::units(),
            'people'           => $this->assignable(true),
            'assignPeople'     => $this->assignable(false),
            'filters'          => $filters,
        ]);
    }

    /** Sprint planner & backlog management. */
    public function index(): void
    {
        $this->authorize('tasks.view');
        $sprints = SprintRepository::all();
        $active = SprintRepository::active();
        $planned = array_values(array_filter($sprints, static fn($s) => $s['status'] === 'planned'));
        $completed = array_values(array_filter($sprints, static fn($s) => $s['status'] === 'completed'));

        $activeTasks = $active ? SprintRepository::tasksForSprint((int) $active['id']) : [];
        $backlogTasks = SprintRepository::tasksForSprint(null);

        $plannedTasks = [];
        foreach ($planned as $p) {
            $plannedTasks[(int) $p['id']] = SprintRepository::tasksForSprint((int) $p['id']);
        }

        $this->view('sprints/index', [
            'title'          => 'Sprints & backlog',
            'active'         => $active,
            'activeTasks'    => $activeTasks,
            'daysLeft'       => SprintRepository::daysRemaining($active),
            'planned'        => $planned,
            'plannedTasks'   => $plannedTasks,
            'backlogTasks'   => $backlogTasks,
            'completed'      => $completed,
            'sprintOptions'  => SprintRepository::selectMap(false),
            'canManage'      => Gate::can('tasks.assign'),
            'canCreateTask'  => Gate::can('tasks.create'),
            'people'         => $this->assignable(false),
            'workload'       => $active ? SprintRepository::officerWorkload((int) $active['id']) : [],
        ]);
    }

    public function store(): void
    {
        $this->authorize('tasks.assign');
        $v = new Validator($_POST);
        $v->required('name', 'Sprint name')->max('name', 120, 'Sprint name')
          ->max('goal', 500, 'Sprint goal')
          ->required('start_date', 'Start date')->date('start_date', 'Start date')
          ->required('end_date', 'End date')->date('end_date', 'End date');
        if (input('start_date') !== '' && input('end_date') !== '' && input('end_date') < input('start_date')) {
            $v->add('end_date', 'End date must be on or after the start date.');
        }
        if ($v->fails()) {
            $v->failRedirect('/sprints');
        }

        $startNow = input('start_now') === '1' && SprintRepository::active() === null;
        $id = Database::insert('sprints', [
            'name'       => input('name'),
            'goal'       => input('goal') ?: null,
            'start_date' => input('start_date'),
            'end_date'   => input('end_date'),
            'status'     => $startNow ? 'active' : 'planned',
            'created_by' => uid(),
            'started_at' => $startNow ? now() : null,
        ]);
        Audit::log('sprint.create', 'sprint', $id, ['name' => input('name'), 'status' => $startNow ? 'active' : 'planned']);
        flash('success', 'Sprint "' . input('name') . '" created' . ($startNow ? ' and started.' : '.'));
        redirect('/sprints');
    }

    public function start(int $id): void
    {
        $this->authorize('tasks.assign');
        $s = SprintRepository::find($id);
        if (!$s) {
            $this->notFound();
        }
        if ($s['status'] !== 'planned') {
            flash('error', 'Only a planned sprint can be started.');
            redirect('/sprints');
        }
        $current = SprintRepository::active();
        if ($current) {
            flash('error', 'Complete "' . $current['name'] . '" before starting a new sprint.');
            redirect('/sprints');
        }
        Database::update('sprints', $id, ['status' => 'active', 'started_at' => now()]);
        Audit::log('sprint.start', 'sprint', $id, ['name' => $s['name']]);
        flash('success', '"' . $s['name'] . '" is now active.');
        redirect('/board');
    }

    public function complete(int $id): void
    {
        $this->authorize('tasks.assign');
        $s = SprintRepository::find($id);
        if (!$s || $s['status'] !== 'active') {
            flash('error', 'That sprint is not active.');
            redirect('/sprints');
        }
        $rollover = input_int('rollover_to');
        if ($rollover !== null) {
            $target = SprintRepository::find($rollover);
            if (!$target || $target['status'] !== 'planned') {
                $rollover = null;
            }
        }
        $moved = Database::run(
            "UPDATE tasks SET sprint_id = ? WHERE sprint_id = ? AND status IN ('todo','in_progress','blocked')",
            [$rollover, $id]
        )->rowCount();

        Database::update('sprints', $id, ['status' => 'completed', 'completed_at' => now()]);
        Audit::log('sprint.complete', 'sprint', $id, ['name' => $s['name'], 'rolled_over' => $moved, 'rollover_to' => $rollover]);
        $dest = $rollover ? 'next planned sprint' : 'backlog';
        flash('success', '"' . $s['name'] . '" completed.' . ($moved ? " {$moved} unfinished task(s) moved to {$dest}." : ''));
        redirect('/sprints');
    }

    /** Assign a task to a sprint (or backlog) and optionally change its assignee. */
    public function assignTask(int $id): void
    {
        $k = $this->loadTask($id);
        if (!$this->canManage($k)) {
            $this->deny();
        }
        $sprintVal = input('sprint_id');
        $sprintId = ($sprintVal !== '' && ctype_digit($sprintVal)) ? (int) $sprintVal : null;
        if ($sprintId !== null && !SprintRepository::find($sprintId)) {
            flash('error', 'Selected sprint does not exist.');
            redirect_back('/sprints');
        }

        $updates = ['sprint_id' => $sprintId];
        $assigneeVal = input('assigned_to');
        if ($assigneeVal !== '' && ctype_digit($assigneeVal)) {
            $assignee = (int) $assigneeVal;
            $allowed = $this->assignable(false) + ($k['assigned_to'] ? [(int) $k['assigned_to'] => true] : []);
            if (isset($allowed[$assignee])) {
                $updates['assigned_to'] = $assignee;
                $unit = (int) Database::value('SELECT unit_id FROM users WHERE id = ?', [$assignee]);
                if ($unit && !$k['unit_id']) {
                    $updates['unit_id'] = $unit;
                }
            }
        }

        Database::update('tasks', $id, $updates);
        $sprintLabel = $sprintId ? (string) Database::value('SELECT name FROM sprints WHERE id = ?', [$sprintId]) : 'Backlog';
        if ((int) ($k['sprint_id'] ?? 0) !== (int) ($sprintId ?? 0)) {
            Audit::event('task', $id, 'sprint', $k['sprint_name'] ?: 'Backlog', $sprintLabel);
        }
        if (isset($updates['assigned_to']) && (int) $updates['assigned_to'] !== (int) ($k['assigned_to'] ?? 0)) {
            $newName = (string) Database::value('SELECT full_name FROM users WHERE id = ?', [$updates['assigned_to']]);
            Audit::event('task', $id, 'assigned', $k['assignee_name'], $newName);
            Notifier::send([(int) $updates['assigned_to']], 'Task assigned to you: ' . $k['ref'], $k['title'], '/board');
            TicketWorkflow::syncAssignee($id);
        }
        Audit::log('task.sprint_assign', 'task', $id, $updates);
        flash('success', $k['ref'] . ' updated.');
        redirect_back('/sprints');
    }

    /** Quick-create a task directly from the Sprint Board. */
    public function quickCreate(): void
    {
        $this->authorize('tasks.create');
        $title = input('title');
        if ($title === '' || mb_strlen($title) > 200) {
            flash('error', 'Enter a task title (up to 200 characters).');
            redirect_back('/board');
        }
        $priority = in_array(input('priority'), Labels::keys('priority'), true) ? input('priority') : 'P3';
        $assignee = input_int('assigned_to');
        $allowed = $this->assignable(false);
        if (!$assignee || !isset($allowed[$assignee])) {
            $assignee = uid();
        }
        $unit = (int) Database::value('SELECT unit_id FROM users WHERE id = ?', [$assignee]) ?: (auth_user()['unit_id'] ?: null);

        $sprintId = input_int('sprint_id');
        if ($sprintId !== null && !SprintRepository::find($sprintId)) {
            $sprintId = null;
        }
        $due = input('due_date');
        $due = is_valid_date($due) ? $due : null;

        $ticketId = null;
        $source = 'internal';
        if (input('ticket_ref') !== '') {
            $foundTicket = Database::value('SELECT id FROM tickets WHERE ref = ?', [strtoupper(input('ticket_ref'))]);
            if ($foundTicket) {
                $ticketId = (int) $foundTicket;
                $source = 'ticket';
            }
        }

        $ref = Refs::next('TSK');
        $id = Database::insert('tasks', [
            'ref'         => $ref,
            'title'       => $title,
            'description' => input('description') ?: null,
            'unit_id'     => $unit,
            'assigned_to' => $assignee,
            'created_by'  => uid(),
            'priority'    => $priority,
            'status'      => 'todo',
            'source'      => $source,
            'ticket_id'   => $ticketId,
            'sprint_id'   => $sprintId,
            'due_date'    => $due,
        ]);
        Audit::event('task', $id, 'created', null, $ref);
        Audit::log('task.create', 'task', $id, ['assigned_to' => $assignee, 'sprint_id' => $sprintId]);
        if ($assignee && $assignee !== uid()) {
            Notifier::send([$assignee], 'New sprint task for you: ' . $ref, $title, '/board');
        }
        flash('success', $ref . ' added to the board.');
        redirect_back('/board');
    }

    /** Move a task block to another column (drag-and-drop AJAX or plain POST fallback). */
    public function move(int $id): void
    {
        $k = $this->loadTask($id);
        $wantsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

        if (!$this->canUpdateStatus($k)) {
            if ($wantsJson) {
                $this->json(['ok' => false, 'error' => 'You can only move your own tasks.'], 403);
            }
            $this->deny();
        }

        $to = input('status');
        if (!in_array($to, SprintRepository::BOARD_COLUMNS, true)) {
            if ($wantsJson) {
                $this->json(['ok' => false, 'error' => 'Invalid status column.'], 422);
            }
            redirect_back('/board');
        }

        $note = mb_substr(input('note'), 0, 500);
        if ($to === 'blocked' && $note === '') {
            if ($wantsJson) {
                $this->json(['ok' => false, 'error' => 'Please enter what is blocking this task.'], 422);
            }
            flash('error', 'Say what is blocking the task.');
            redirect_back('/board');
        }

        $updates = ['status' => $to];
        if ($to === 'in_progress' && empty($k['started_at'])) {
            $updates['started_at'] = now();
        }
        if ($to === 'done') {
            if (empty($k['started_at'])) {
                $updates['started_at'] = $k['created_at'] ?: now();
            }
            $updates['completed_at'] = now();
            $updates['blocked_reason'] = null;
        } else {
            $updates['completed_at'] = null;
            $updates['blocked_reason'] = $to === 'blocked' ? $note : null;
        }

        // Optional reassignment from drawer when user can manage
        $assigneeVal = input('assigned_to');
        if ($assigneeVal !== '' && ctype_digit($assigneeVal) && $this->canManage($k)) {
            $assignee = (int) $assigneeVal;
            $allowed = $this->assignable(false) + ($k['assigned_to'] ? [(int) $k['assigned_to'] => true] : []);
            if (isset($allowed[$assignee])) {
                $updates['assigned_to'] = $assignee;
            }
        }

        Database::update('tasks', $id, $updates);
        $resolvedTicket = null;
        if ($to !== $k['status']) {
            Audit::event('task', $id, 'status', $k['status'], $to, $note ?: null);
            Audit::log('task.status', 'task', $id, ['from' => $k['status'], 'to' => $to, 'via' => 'board']);
            Notifier::send([(int) $k['created_by'], (int) $k['assigned_to']], $k['ref'] . ': ' . label('task_status', $to), $note ?: $k['title'], '/board');
            $resolvedTicket = TicketWorkflow::afterTaskStatus($id, $k['status'], $to, $note);
        }
        if (isset($updates['assigned_to'])) {
            TicketWorkflow::syncAssignee($id);
        }

        $fresh = SprintRepository::findTask($id);
        if ($wantsJson) {
            $this->json([
                'ok'              => true,
                'resolved_ticket' => $resolvedTicket,
                'task'            => [
                    'id'             => (int) $fresh['id'],
                    'ref'            => $fresh['ref'],
                    'status'         => $fresh['status'],
                    'status_label'   => label('task_status', $fresh['status']),
                    'blocked_reason' => $fresh['blocked_reason'],
                    'duration'       => $fresh['completed_at'] ? fmt_duration($fresh['started_at'] ?: $fresh['created_at'], $fresh['completed_at']) : null,
                ],
            ]);
        }

        flash('success', $k['ref'] . ' moved to ' . label('task_status', $to) . '.' . ($resolvedTicket ? " Linked ticket {$resolvedTicket} automatically marked Resolved." : ''));
        redirect_back('/board');
    }

    /** JSON details for the Sprint Board slide-over drawer. */
    public function detail(int $id): void
    {
        $k = $this->loadTask($id);
        $comments = Database::all(
            "SELECT cm.id, cm.body, cm.created_at, u.full_name FROM comments cm JOIN users u ON u.id = cm.user_id
              WHERE cm.entity_type = 'task' AND cm.entity_id = ? ORDER BY cm.created_at ASC, cm.id ASC",
            [$id]
        );
        $events = TicketRepository::events('task', $id);
        $files = Upload::forEntity('task', $id);
        if (!empty($k['ticket_id'])) {
            $files = array_merge($files, Upload::forEntity('ticket', (int) $k['ticket_id']));
        }

        $this->json([
            'ok'   => true,
            'files' => array_map(static fn($f) => [
                'id'            => (int) $f['id'],
                'original_name' => $f['original_name'],
                'uploader'      => $f['uploader'],
                'url'           => url('/attachments/' . $f['id']),
                'source'        => $f['entity_type'] === 'ticket' ? 'Support doc' : 'Task file',
            ], $files),
            'task' => [
                'id'             => (int) $k['id'],
                'ref'            => $k['ref'],
                'title'          => $k['title'],
                'description'    => $k['description'] ?: '',
                'status'         => $k['status'],
                'status_label'   => label('task_status', $k['status']),
                'priority'       => $k['priority'],
                'priority_label' => label('priority', $k['priority']),
                'assignee_id'    => $k['assigned_to'] ? (int) $k['assigned_to'] : null,
                'assignee_name'  => $k['assignee_name'] ?: 'Unassigned',
                'unit_name'      => $k['unit_name'] ?: '—',
                'creator_name'   => $k['creator_name'] ?: '—',
                'sprint_id'      => $k['sprint_id'] ? (int) $k['sprint_id'] : null,
                'sprint_name'    => $k['sprint_name'] ?: 'Backlog',
                'due_date'       => fmt_date($k['due_date']),
                'is_overdue'     => $k['due_date'] && $k['due_date'] < today() && in_array($k['status'], ['todo', 'in_progress', 'blocked'], true),
                'estimate_hours' => $k['estimate_hours'] !== null ? fmt_hours($k['estimate_hours']) : null,
                'started_at'     => fmt_dt($k['started_at']),
                'completed_at'   => fmt_dt($k['completed_at']),
                'duration'       => $k['completed_at']
                    ? fmt_duration($k['started_at'] ?: $k['created_at'], $k['completed_at'])
                    : ($k['started_at'] ? fmt_duration($k['started_at'], now()) . ' elapsed' : 'Not started'),
                'blocked_reason' => $k['blocked_reason'] ?: '',
                'ticket_id'      => $k['ticket_id'] ? (int) $k['ticket_id'] : null,
                'ticket_ref'     => $k['ticket_ref'] ?: '',
                'ticket_title'   => $k['ticket_title'] ?: '',
                'ticket_url'     => $k['ticket_id'] ? url('/tickets/' . $k['ticket_id']) : '',
                'task_url'       => url('/tasks/' . $k['id']),
                'edit_url'       => url('/tasks/' . $k['id'] . '/edit'),
                'can_update'     => $this->canUpdateStatus($k),
                'can_manage'     => $this->canManage($k),
            ],
            'comments' => array_map(static fn($c) => [
                'id'         => (int) $c['id'],
                'full_name'  => $c['full_name'],
                'body'       => $c['body'],
                'created_at' => fmt_dt($c['created_at']),
            ], $comments),
            'events' => array_map(static fn($ev) => [
                'event'      => $ev['event'],
                'from_value' => $ev['from_value'] ? label('task_status', $ev['from_value']) : '',
                'to_value'   => $ev['to_value'] ? label('task_status', $ev['to_value']) : '',
                'note'       => $ev['note'] ?: '',
                'full_name'  => $ev['full_name'] ?: 'System',
                'created_at' => fmt_dt($ev['created_at']),
            ], array_slice($events, -10)),
        ]);
    }

    /** Post a comment from the slide-over drawer (returns JSON). */
    public function quickComment(int $id): void
    {
        $k = $this->loadTask($id);
        $body = input('body');
        if ($body === '' || mb_strlen($body) > 5000) {
            $this->json(['ok' => false, 'error' => 'Write a comment of up to 5,000 characters.'], 422);
        }
        $cid = Database::insert('comments', [
            'entity_type' => 'task',
            'entity_id'   => $id,
            'user_id'     => uid(),
            'body'        => $body,
            'is_internal' => 0,
        ]);
        Notifier::send([(int) $k['created_by'], (int) $k['assigned_to']], 'Comment on ' . $k['ref'], str_limit($body, 200), '/board');
        $this->json([
            'ok'      => true,
            'comment' => [
                'id'         => $cid,
                'full_name'  => auth_user()['full_name'] ?? 'User',
                'body'       => $body,
                'created_at' => fmt_dt(now()),
            ],
        ]);
    }

    private function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function assignable(bool $forFilter = false): array
    {
        $me = auth_user();
        $self = [(int) $me['id'] => $me['full_name'] . ' (me)'];
        if (Gate::hasScope('tasks.assign', 'all') || ($forFilter && Gate::hasScope('tasks.view', 'all'))) {
            return $self + Lookups::ictStaff();
        }
        if ((Gate::hasScope('tasks.assign', 'unit') || ($forFilter && Gate::hasScope('tasks.view', 'unit'))) && $me['unit_id']) {
            return $self + Lookups::ictStaff((int) $me['unit_id']);
        }
        return $self;
    }

    private function canManage(array $k): bool
    {
        if ((int) $k['created_by'] === uid()) {
            return true;
        }
        $s = Gate::scopes('tasks.assign');
        $u = auth_user();
        return in_array('all', $s, true) || (in_array('unit', $s, true) && $u['unit_id'] && (int) $k['unit_id'] === (int) $u['unit_id']);
    }

    private function canUpdateStatus(array $k): bool
    {
        return (int) $k['assigned_to'] === uid() || $this->canManage($k);
    }

    private function loadTask(int $id): array
    {
        $this->authorize('tasks.view');
        $k = SprintRepository::findTask($id);
        if (!$k || !Gate::allows('tasks.view', 'tasks', $k)) {
            $this->notFound();
        }
        return $k;
    }
}
