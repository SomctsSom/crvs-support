<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Labels;
use App\Core\Notifier;
use App\Core\Paginator;
use App\Core\Refs;
use App\Core\Upload;
use App\Core\Validator;
use App\Repositories\Lookups;
use App\Repositories\SprintRepository;
use App\Repositories\TicketRepository;
use App\Repositories\TicketWorkflow;

final class TaskController extends Controller
{
    private const SELECT = "SELECT k.*, un.name AS unit_name, au.full_name AS assignee_name, cu.full_name AS creator_name,
            t.ref AS ticket_ref, sp.name AS sprint_name,
            (SELECT COUNT(*) FROM comments cm WHERE cm.entity_type = 'task' AND cm.entity_id = k.id) AS comment_count
       FROM tasks k
  LEFT JOIN units un ON un.id = k.unit_id
  LEFT JOIN users au ON au.id = k.assigned_to
  LEFT JOIN users cu ON cu.id = k.created_by
  LEFT JOIN tickets t ON t.id = k.ticket_id
  LEFT JOIN sprints sp ON sp.id = k.sprint_id";

    public function index(): void
    {
        $this->authorize('tasks.view');
        $tabs = ['mine' => 'Assigned to me', 'created' => 'Created by me', 'open' => 'All open', 'all' => 'All'];
        $tab = query('tab', 'mine');
        if (!isset($tabs[$tab])) {
            $tab = 'mine';
        }
        [$scopeSql, $params] = Gate::where('tasks.view', 'tasks', 'k');
        $where = [$scopeSql];
        $me = uid();
        if ($tab === 'mine') {
            $where[] = 'k.assigned_to = ?';
            $params[] = $me;
        } elseif ($tab === 'created') {
            $where[] = 'k.created_by = ?';
            $params[] = $me;
        }
        if ($tab !== 'all' && query('status') === '') {
            $where[] = "k.status IN ('todo','in_progress','blocked')";
        }
        if (query('status') === 'overdue') {
            $where[] = "k.status IN ('todo','in_progress','blocked') AND k.due_date < CURDATE()";
        } elseif (in_array(query('status'), Labels::keys('task_status'), true)) {
            $where[] = 'k.status = ?';
            $params[] = query('status');
        }
        foreach (['unit_id' => 'k.unit_id', 'assigned_to' => 'k.assigned_to', 'priority' => 'k.priority', 'sprint_id' => 'k.sprint_id'] as $k => $col) {
            if (query($k) !== '') {
                $where[] = "{$col} = ?";
                $params[] = query($k);
            }
        }
        if (query('q') !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], query('q')) . '%';
            $where[] = '(k.ref LIKE ? OR k.title LIKE ? OR k.description LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        $whereSql = ' WHERE ' . implode(' AND ', $where);
        $pager = new Paginator((int) Database::value('SELECT COUNT(*) FROM tasks k' . $whereSql, $params));
        $rows = Database::all(self::SELECT . $whereSql . " ORDER BY FIELD(k.status,'blocked','in_progress','todo','done','cancelled'), k.due_date IS NULL, k.due_date, k.priority" . $pager->sql(), $params);
        $this->view('tasks/index', ['title' => 'Tasks', 'rows' => $rows, 'pager' => $pager, 'tab' => $tab, 'tabs' => $tabs,
            'units' => Lookups::units(), 'people' => $this->assignable(true), 'sprints' => SprintRepository::selectMap(true)]);
    }

    public function create(): void
    {
        $this->authorize('tasks.create');
        $active = SprintRepository::active();
        $prefill = [
            'title'       => query('title'),
            'ticket_ref'  => strtoupper(query('ticket_ref')),
            'priority'    => in_array(query('priority'), Labels::keys('priority'), true) ? query('priority') : 'P3',
            'source'      => query('ticket_ref') !== '' ? 'ticket' : 'internal',
            'unit_id'     => query('unit_id') !== '' ? (int) query('unit_id') : (auth_user()['unit_id'] ?? ''),
            'assigned_to' => query('assigned_to') !== '' ? (int) query('assigned_to') : uid(),
            'sprint_id'   => query('sprint_id') !== '' ? (int) query('sprint_id') : ($active ? (int) $active['id'] : ''),
        ];
        $this->view('tasks/form', [
            'title'   => 'New task',
            'k'       => null,
            'prefill' => $prefill,
            'people'  => $this->assignable(),
            'units'   => Lookups::units(),
            'sprints' => SprintRepository::selectMap(false),
        ]);
    }

    public function store(): void
    {
        $this->authorize('tasks.create');
        $data = $this->validated('/tasks/new');
        $data['ref'] = Refs::next('TSK');
        $data['created_by'] = uid();
        $id = Database::insert('tasks', $data);
        Audit::event('task', $id, 'created', null, $data['ref']);
        Audit::log('task.create', 'task', $id, ['assigned_to' => $data['assigned_to']]);
        if ($data['assigned_to']) {
            Notifier::send([(int) $data['assigned_to']], 'New task for you: ' . $data['ref'], $data['title'] . ($data['due_date'] ? ' · due ' . fmt_date($data['due_date']) : ''), '/tasks/' . $id);
        }
        flash('success', $data['ref'] . ' created.');
        redirect('/tasks/' . $id);
    }

    public function show(int $id): void
    {
        $k = $this->load($id);
        $ticketFiles = !empty($k['ticket_id']) ? Upload::forEntity('ticket', (int) $k['ticket_id']) : [];
        $this->view('tasks/show', [
            'title'       => $k['ref'],
            'k'           => $k,
            'canManage'   => $this->canManage($k),
            'canUpdate'   => $this->canUpdateStatus($k),
            'ticketFiles' => $ticketFiles,
            'comments'    => Database::all("SELECT cm.*, u.full_name FROM comments cm JOIN users u ON u.id = cm.user_id WHERE cm.entity_type = 'task' AND cm.entity_id = ? ORDER BY cm.created_at", [$id]),
            'events'      => TicketRepository::events('task', $id),
        ]);
    }

    public function edit(int $id): void
    {
        $k = $this->load($id);
        if (!$this->canManage($k)) {
            $this->deny();
        }
        $this->view('tasks/form', [
            'title'   => 'Edit ' . $k['ref'],
            'k'       => $k,
            'prefill' => [],
            'people'  => $this->assignable() + ($k['assigned_to'] ? [(int) $k['assigned_to'] => $k['assignee_name']] : []),
            'units'   => Lookups::units(),
            'sprints' => SprintRepository::selectMap(true),
        ]);
    }

    public function update(int $id): void
    {
        $k = $this->load($id);
        if (!$this->canManage($k)) {
            $this->deny();
        }
        $data = $this->validated('/tasks/' . $id . '/edit', $k);
        Database::update('tasks', $id, $data);
        Audit::event('task', $id, 'edited');
        Audit::log('task.update', 'task', $id, ['changed' => array_keys(Audit::diff($k, $data))]);
        if ($data['assigned_to'] && (int) $data['assigned_to'] !== (int) $k['assigned_to']) {
            Audit::event('task', $id, 'assigned', $k['assignee_name'], (string) Database::value('SELECT full_name FROM users WHERE id = ?', [$data['assigned_to']]));
            Notifier::send([(int) $data['assigned_to']], 'Task assigned to you: ' . $k['ref'], $data['title'], '/tasks/' . $id);
            TicketWorkflow::syncAssignee($id);
        }
        flash('success', 'Task updated.');
        redirect('/tasks/' . $id);
    }

    public function status(int $id): void
    {
        $k = $this->load($id);
        if (!$this->canUpdateStatus($k)) {
            $this->deny();
        }
        $to = input('status');
        if (!in_array($to, Labels::keys('task_status'), true) || $to === $k['status']) {
            redirect('/tasks/' . $id);
        }
        $note = mb_substr(input('note'), 0, 500);
        if ($to === 'blocked' && $note === '') {
            flash('error', 'Say what is blocking the task.');
            redirect('/tasks/' . $id);
        }
        $updates = ['status' => $to, 'completed_at' => $to === 'done' ? now() : null, 'blocked_reason' => $to === 'blocked' ? $note : null];
        if ($to === 'in_progress' && empty($k['started_at'])) {
            $updates['started_at'] = now();
        }
        if ($to === 'done' && empty($k['started_at'])) {
            $updates['started_at'] = $k['created_at'] ?: now();
        }
        Database::update('tasks', $id, $updates);
        Audit::event('task', $id, 'status', $k['status'], $to, $note ?: null);
        Audit::log('task.status', 'task', $id, ['from' => $k['status'], 'to' => $to]);
        Notifier::send([(int) $k['created_by'], (int) $k['assigned_to']], $k['ref'] . ': ' . label('task_status', $to), $note ?: $k['title'], '/tasks/' . $id);
        $resolvedTicket = TicketWorkflow::afterTaskStatus($id, $k['status'], $to, $note);
        flash('success', 'Task is now ' . strtolower(label('task_status', $to)) . '.' . ($resolvedTicket ? " Linked ticket {$resolvedTicket} automatically marked Resolved." : ''));
        redirect('/tasks/' . $id);
    }

    public function comment(int $id): void
    {
        $k = $this->load($id);
        $body = input('body');
        if ($body === '' || mb_strlen($body) > 5000) {
            flash('error', 'Write a comment of up to 5,000 characters.');
            redirect('/tasks/' . $id);
        }
        Database::insert('comments', ['entity_type' => 'task', 'entity_id' => $id, 'user_id' => uid(), 'body' => $body, 'is_internal' => 0]);
        Notifier::send([(int) $k['created_by'], (int) $k['assigned_to']], 'Comment on ' . $k['ref'], str_limit($body, 200), '/tasks/' . $id);
        flash('success', 'Comment added.');
        redirect('/tasks/' . $id);
    }

    private function validated(string $back, ?array $existing = null): array
    {
        $v = new Validator($_POST);
        $v->required('title', 'Title')->max('title', 200, 'Title')->max('description', 5000, 'Description')
          ->in('priority', Labels::keys('priority'), 'priority')
          ->in('source', Labels::keys('task_source'), 'source')
          ->exists('unit_id', 'units', 'unit')
          ->date('due_date', 'Due date');
        $assignee = input_int('assigned_to');
        $allowed = $this->assignable() + ($existing && $existing['assigned_to'] ? [(int) $existing['assigned_to'] => true] : []);
        if ($assignee && !isset($allowed[$assignee])) {
            $v->add('assigned_to', 'You can only assign tasks to people in your scope.');
        }
        $ticketId = null;
        if (input('ticket_ref') !== '') {
            $ticketId = Database::value('SELECT id FROM tickets WHERE ref = ?', [strtoupper(input('ticket_ref'))]);
            if (!$ticketId) {
                $v->add('ticket_ref', 'No ticket has that reference.');
            }
        }
        $sprintId = input_int('sprint_id');
        if ($sprintId !== null && !SprintRepository::find($sprintId)) {
            $v->add('sprint_id', 'Selected sprint does not exist.');
        }
        $estRaw = input('estimate_hours');
        $estimateHours = null;
        if ($estRaw !== '') {
            if (!is_numeric($estRaw) || (float) $estRaw < 0 || (float) $estRaw > 999) {
                $v->add('estimate_hours', 'Enter a valid number of hours.');
            } else {
                $estimateHours = round((float) $estRaw, 2);
            }
        }
        if ($v->fails()) {
            $v->failRedirect($back);
        }
        $unit = input_int('unit_id');
        if (!$unit && $assignee) {
            $unit = (int) Database::value('SELECT unit_id FROM users WHERE id = ?', [$assignee]) ?: null;
        }
        return [
            'title'          => input('title'),
            'description'    => input('description') ?: null,
            'unit_id'        => $unit ?? (Auth::user()['unit_id'] ?: null),
            'assigned_to'    => $assignee ?? ($existing ? null : uid()),
            'priority'       => input('priority'),
            'source'         => input('source'),
            'ticket_id'      => $ticketId ? (int) $ticketId : null,
            'sprint_id'      => $sprintId,
            'due_date'       => input('due_date') ?: null,
            'estimate_hours' => $estimateHours,
        ];
    }

    /** People the current user may assign tasks to (always includes themselves). */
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

    private function load(int $id): array
    {
        $this->authorize('tasks.view');
        $k = Database::one(self::SELECT . ' WHERE k.id = ?', [$id]);
        if (!$k || !Gate::allows('tasks.view', 'tasks', $k)) {
            $this->notFound();
        }
        return $k;
    }
}
