<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Labels;
use App\Core\Notifier;
use App\Core\Refs;
use App\Core\Upload;
use App\Core\Validator;
use App\Repositories\Lookups;
use App\Repositories\TicketRepository as Tickets;
use App\Repositories\TicketWorkflow;

final class TicketController extends Controller
{
    public function index(): void
    {
        $this->authorize('tickets.view');
        $worker = Gate::can('tickets.work') || Gate::can('tickets.assign');
        $tabs = ['mine' => 'Raised by me'];
        if ($worker) {
            $tabs = ['queue' => 'Triage queue', 'assigned' => 'Assigned to me', 'open' => 'All open'] + $tabs;
        }
        $tabs['all'] = 'All';
        $tab = query('tab', Gate::hasScope('tickets.assign', 'all') ? 'queue' : ($worker ? 'assigned' : 'mine'));
        if (!isset($tabs[$tab])) {
            $tab = array_key_first($tabs);
        }
        $filters = [];
        foreach (['kind', 'status', 'priority', 'district_id', 'unit_id', 'category_id', 'department_id', 'from', 'to', 'q'] as $k) {
            $filters[$k] = query($k);
        }
        [$rows, $pager] = Tickets::search($tab, $filters);
        $this->view('tickets/index', [
            'title'      => 'Tickets',
            'rows'       => $rows,
            'pager'      => $pager,
            'tab'        => $tab,
            'tabs'       => $tabs,
            'filters'    => $filters,
            'districts'  => Lookups::districts(),
            'units'      => Lookups::units(),
            'categories' => Lookups::categories(),
        ]);
    }

    public function create(): void
    {
        $this->authorize('tickets.create');
        $kind = query('kind', 'incident') === 'service_request' ? 'service_request' : 'incident';
        $this->view('tickets/create', [
            'title'       => $kind === 'incident' ? 'Report an issue' : 'Request a service',
            'kind'        => $kind,
            'categories'  => array_values(array_filter(Lookups::categoryDefaults(), static fn($c) => $c['kind'] === $kind)),
            'districts'   => Lookups::districts(),
            'departments' => Lookups::departments(),
            'users'       => Lookups::users(),
            'onBehalf'    => Gate::can('tickets.assign'),
            'staff'       => Tickets::assignableStaff(),
        ]);
    }

    public function store(): void
    {
        $this->authorize('tickets.create');
        $u = auth_user();
        $kind = input('kind') === 'service_request' ? 'service_request' : 'incident';
        $onBehalf = Gate::can('tickets.assign');

        $v = new Validator($_POST);
        $v->required('title', 'Title')->max('title', 200, 'Title')
          ->required('description', 'Description')->max('description', 10000, 'Description')
          ->exists('category_id', 'categories', 'category', false)
          ->in('priority', Labels::keys('priority'), 'priority', true)
          ->exists('district_id', 'districts', 'district')
          ->exists('department_id', 'departments', 'department')
          ->max('location', 150, 'Office or location')->max('asset_tag', 60, 'Asset tag')
          ->int('affected_users', 'Affected users', true, 0, 10000)
          ->date('needed_by', 'Date needed')
          ->int('participants', 'Participants', true, 0, 10000);
        $email = $onBehalf ? input('requester_email') : input('contact_email');
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) {
            $v->add($onBehalf ? 'requester_email' : 'contact_email', 'Enter a valid email address.');
        }
        $phone = $onBehalf ? input('requester_phone') : input('contact_phone');
        if (!$onBehalf && $phone === '' && $email === '') {
            $v->add('contact_phone', 'Give a phone number or email so ICT can contact you.');
        }
        if ($onBehalf) {
            $v->exists('requester_id', 'users', 'requester')
              ->max('requester_name', 150, 'Caller name')->max('requester_phone', 40, 'Caller phone')
              ->in('channel', Labels::keys('channel'), 'channel', true)
              ->exists('assigned_to', 'users', 'technician');
        }
        $category = input_int('category_id') ? Database::one('SELECT * FROM categories WHERE id = ? AND kind = ?', [input_int('category_id'), $kind]) : null;
        if (!$category && !isset($v->errors['category_id'])) {
            $v->add('category_id', 'Choose a category from the list.');
        }
        if ($kind === 'service_request' && input('needed_by') !== '' && is_valid_date(input('needed_by')) && input('needed_by') < today()) {
            $v->add('needed_by', 'The date needed cannot be in the past.');
        }
        if ($v->fails()) {
            $v->failRedirect('/tickets/new', ['kind' => $kind]);
        }

        $priority = input('priority') ?: $category['default_priority'];
        $sla = Lookups::sla()[$priority] ?? null;
        $now = time();
        $requesterId = $onBehalf ? (input_int('requester_id') ?? null) : (int) $u['id'];
        if ($onBehalf && !$requesterId && input('requester_name') === '') {
            $requesterId = (int) $u['id'];
        }
        $assignee = $onBehalf ? input_int('assigned_to') : null;
        if ($assignee && !isset(Tickets::assignableStaff()[$assignee])) {
            $assignee = null;
        }
        $unitId = $category['default_unit_id'] ? (int) $category['default_unit_id'] : null;
        if ($assignee) {
            $unitId = (int) Database::value('SELECT unit_id FROM users WHERE id = ?', [$assignee]) ?: $unitId;
        }

        $id = Database::transaction(function () use ($kind, $priority, $sla, $now, $requesterId, $onBehalf, $u, $assignee, $unitId) {
            $data = [
                'ref'              => Refs::next($kind === 'incident' ? 'INC' : 'SR'),
                'kind'             => $kind,
                'title'            => input('title'),
                'description'      => input('description'),
                'category_id'      => input_int('category_id'),
                'priority'         => $priority,
                'status'           => $assignee ? 'assigned' : 'new',
                'channel'          => $onBehalf ? (input('channel') ?: 'phone') : 'portal',
                'requester_id'     => $requesterId,
                'requester_name'   => $onBehalf ? (input('requester_name') ?: null) : null,
                'requester_phone'  => ($onBehalf ? input('requester_phone') : input('contact_phone')) ?: null,
                'requester_email'  => ($onBehalf ? input('requester_email') : input('contact_email')) ?: (!$onBehalf && !empty($u['email']) ? $u['email'] : null),
                'department_id'    => input_int('department_id') ?? ($u['department_id'] ? (int) $u['department_id'] : null),
                'district_id'      => input_int('district_id') ?? ($u['district_id'] ? (int) $u['district_id'] : null),
                'location'         => input('location') ?: null,
                'asset_tag'        => input('asset_tag') ?: null,
                'affected_users'   => input_int('affected_users'),
                'needed_by'        => $kind === 'service_request' && input('needed_by') !== '' ? input('needed_by') : null,
                'participants'     => $kind === 'service_request' ? input_int('participants') : null,
                'assigned_unit_id' => $unitId,
                'assigned_to'      => $assignee,
                'created_by'       => (int) $u['id'],
                'response_due_at'  => $sla ? date('Y-m-d H:i:s', $now + (int) round((float) $sla['response_hours'] * 3600)) : null,
                'resolve_due_at'   => $sla ? date('Y-m-d H:i:s', $now + (int) round((float) $sla['resolve_hours'] * 3600)) : null,
                'first_response_at'=> $assignee ? now() : null,
            ];
            $id = Database::insert('tickets', $data);
            Audit::event('ticket', $id, 'created', null, $data['ref']);
            if ($assignee) {
                Audit::event('ticket', $id, 'assigned', null, (string) Database::value('SELECT full_name FROM users WHERE id = ?', [$assignee]));
            }
            Audit::log('ticket.create', 'ticket', $id, ['ref' => $data['ref'], 'priority' => $priority, 'channel' => $data['channel']]);
            return $id;
        });

        $uploadError = Upload::store('attachment', 'ticket', $id);
        $t = Tickets::find($id);
        $link = '/tickets/' . $id;
        Notifier::send(Tickets::triageUsers($unitId, $priority), ($priority === 'P1' ? 'URGENT: ' : '') . $t['ref'] . ' ' . str_limit($t['title'], 80), ($t['district_name'] ? $t['district_name'] . ' · ' : '') . $t['category_name'], $link);
        if ($assignee) {
            Notifier::send([$assignee], 'Assigned to you: ' . $t['ref'], $t['title'], $link);
        }
        $docMsg = '';
        if (!empty($category['requires_document']) && TicketWorkflow::documentCount($id) === 0) {
            $docMsg = ' A support document (signed request / approval letter) is required for this category. Upload it below so ICT can proceed.';
            flash('error', 'Support document missing for ' . $t['ref'] . '.' . $docMsg);
        }
        flash('success', $t['ref'] . ' has been logged.' . ($uploadError ? ' The attachment was not saved: ' . $uploadError : ''));
        redirect($link);
    }

    /**
     * Support triage: record the confirmation call, then either
     *  - fixed on the spot  → task created directly in Done, ticket resolved
     *  - cannot fix         → Ready → Generate ICT task in backlog / active sprint
     */
    public function triage(int $id): void
    {
        $t = $this->load($id);
        if (!(Tickets::canWork($t) || Tickets::canAssign($t)) || !in_array($t['status'], Tickets::OPEN, true)) {
            $this->deny();
        }
        $back = '/tickets/' . $id;
        $uploadError = Upload::store('attachment', 'ticket', $id);
        if ($uploadError) {
            flash('error', 'Document not saved: ' . $uploadError);
            redirect($back);
        }

        $outcome = input('outcome');
        $call = input('call_summary');
        if (!in_array($outcome, ['fixed', 'escalate'], true)) {
            flash('error', 'Choose whether you fixed it or it needs an ICT task.');
            redirect($back);
        }
        if ($call === '' || mb_strlen($call) > 3000) {
            flash('error', 'Write a short summary of the confirmation call (what was agreed).');
            redirect($back);
        }
        if (TicketWorkflow::linkedTasks($id)) {
            flash('error', 'This ticket already has an ICT task.');
            redirect($back);
        }

        $me = auth_user();
        Database::insert('comments', ['entity_type' => 'ticket', 'entity_id' => $id, 'user_id' => uid(), 'body' => 'Call summary: ' . $call, 'is_internal' => 0]);
        $base = ['first_response_at' => $t['first_response_at'] ?: now()];
        $activeSprint = TicketWorkflow::activeSprintId();

        if ($outcome === 'fixed') {
            $resolution = input('resolution');
            if ($resolution === '') {
                flash('error', 'Say what you did to fix it.');
                redirect($back);
            }
            $taskId = TicketWorkflow::createTask($t, [
                'title'        => 'Fixed on the spot: ' . str_limit($t['title'], 170),
                'description'  => "Call summary: {$call}\n\nFix: {$resolution}",
                'sprint_id'    => $activeSprint,
                'assigned_to'  => uid(),
                'status'       => 'done',
                'created_by'   => uid(),
                'priority'     => $t['priority'],
                'unit_id'      => $me['unit_id'] ?: ($t['assigned_unit_id'] ?: null),
                'started_at'   => $t['created_at'],
                'completed_at' => now(),
                'due_date'     => today(),
            ]);
            $ref = (string) Database::value('SELECT ref FROM tasks WHERE id = ?', [$taskId]);
            Database::update('tickets', $id, $base + [
                'status'          => 'resolved',
                'resolution'      => $resolution,
                'root_cause'      => input('root_cause') ?: null,
                'resolution_code' => $t['kind'] === 'service_request' ? 'delivered' : 'fixed',
                'resolved_at'     => now(),
                'resolved_by'     => uid(),
                'assigned_to'     => uid(),
            ]);
            Audit::event('ticket', $id, 'status', $t['status'], 'resolved', 'Fixed on the spot by ' . $me['full_name'] . ' (' . $ref . ' logged as Done). ' . str_limit($resolution, 300));
            Audit::log('ticket.resolve', 'ticket', $id, ['spot_fix' => true, 'task' => $ref]);
            Notifier::send([(int) $t['requester_id'], (int) $t['created_by']], $t['ref'] . ' has been resolved', 'Fixed by ' . $me['full_name'] . '. Please confirm it works.', $back);
            flash('success', $t['ref'] . ' resolved on the spot. ' . $ref . ' was logged directly in the Done column for the record.');
            redirect($back);
        }

        // Escalate: Ready → Generate ICT task
        if (TicketWorkflow::requiresDocument($t) && TicketWorkflow::documentCount($id) === 0) {
            flash('error', 'Upload the support document (signed request / approval) before sending this to ICT.');
            redirect($back);
        }
        $issue = input('issue_summary');
        if ($issue === '') {
            flash('error', 'Describe the issue ICT must handle.');
            redirect($back);
        }
        $target = input('target') === 'sprint' && $activeSprint ? $activeSprint : null;
        $taskTitle = input('task_title') !== '' ? mb_substr(input('task_title'), 0, 200) : str_limit($t['title'], 200);
        $taskId = TicketWorkflow::createTask($t, [
            'title'       => $taskTitle,
            'description' => "Ticket {$t['ref']} — {$t['title']}\n\nIssue for ICT: {$issue}\n\nCall summary: {$call}",
            'sprint_id'   => $target,
            'assigned_to' => null,
            'status'      => 'todo',
            'created_by'  => uid(),
            'priority'    => $t['priority'],
            'unit_id'     => $t['assigned_unit_id'] ?: null,
        ]);
        $ref = (string) Database::value('SELECT ref FROM tasks WHERE id = ?', [$taskId]);
        Database::update('tickets', $id, $base + ['status' => 'in_progress', 'assigned_to' => $t['assigned_to'] ?: uid()]);
        Audit::event('ticket', $id, 'sent_to_ict', null, $ref, 'Ready → sent to ICT ' . ($target ? 'active sprint' : 'backlog') . '. ' . str_limit($issue, 300));
        Audit::log('ticket.escalate', 'ticket', $id, ['task' => $ref, 'sprint_id' => $target]);
        Notifier::send(TicketWorkflow::taskManagers($t['assigned_unit_id'] ? (int) $t['assigned_unit_id'] : null), 'New ICT task to assign: ' . $ref, $t['ref'] . ' · ' . $taskTitle, '/sprints');
        Notifier::send([(int) $t['requester_id'], (int) $t['created_by']], $t['ref'] . ' sent to ICT', 'Your request is queued as ' . $ref . '. The ICT Director will assign an officer.', $back);
        flash('success', $t['ref'] . ' is ready. ' . $ref . ' was created in the ' . ($target ? 'active sprint' : 'backlog') . ' for the ICT Director to assign.');
        redirect($back);
    }

    public function show(int $id): void
    {
        $t = $this->load($id);
        $canWork = Tickets::canWork($t);
        $canAssign = Tickets::canAssign($t);
        $internal = $canWork || $canAssign;
        $canSeeInternal = $internal || Gate::hasScope('tickets.view', 'all');
        $linkedTasks = TicketWorkflow::linkedTasks($id);
        $needsDoc = TicketWorkflow::requiresDocument($t);
        $docCount = TicketWorkflow::documentCount($id);
        $this->view('tickets/show', [
            'title'       => $t['ref'],
            't'           => $t,
            'comments'    => Tickets::comments($id, $canSeeInternal),
            'events'      => Tickets::events('ticket', $id),
            'files'       => Upload::forEntity('ticket', $id),
            'linkedTasks' => $linkedTasks,
            'needsDoc'    => $needsDoc,
            'docCount'    => $docCount,
            'stage'       => TicketWorkflow::stage($t, $linkedTasks, $needsDoc, $docCount),
            'canTriage'   => ($canWork || $canAssign) && in_array($t['status'], Tickets::OPEN, true) && !$linkedTasks,
            'hasSprint'   => TicketWorkflow::activeSprintId() !== null,
            'canWork'     => $canWork,
            'canAssign'   => $canAssign,
            'canTake'     => Tickets::canTake($t),
            'isRequester' => Tickets::isRequester($t),
            'canInternal' => $internal,
            'staff'       => $canAssign ? Tickets::assignableStaff() : [],
            'units'       => $canAssign ? Tickets::assignableUnits() : [],
            'overdue'     => Tickets::isOverdue($t),
        ]);
    }

    public function comment(int $id): void
    {
        $t = $this->load($id);
        $body = input('body');
        if ($body === '' || mb_strlen($body) > 5000) {
            flash('error', 'Write a comment of up to 5,000 characters.');
            redirect('/tickets/' . $id);
        }
        $worker = Tickets::canWork($t) || Tickets::canAssign($t);
        $internal = $worker && input('is_internal') === '1';
        Database::insert('comments', ['entity_type' => 'ticket', 'entity_id' => $id, 'user_id' => uid(), 'body' => $body, 'is_internal' => $internal ? 1 : 0]);
        $updates = [];
        if ($worker && !$internal && !$t['first_response_at'] && !Tickets::isRequester($t)) {
            $updates['first_response_at'] = now();
        }
        if (Tickets::isRequester($t) && $t['status'] === 'pending_user') {
            $updates['status'] = 'in_progress';
            Audit::event('ticket', $id, 'status', 'pending_user', 'in_progress', 'Requester replied');
        }
        if ($updates) {
            Database::update('tickets', $id, $updates);
        }
        Audit::log('ticket.comment', 'ticket', $id, ['internal' => $internal]);
        $link = '/tickets/' . $id;
        if (!$internal) {
            $to = Tickets::isRequester($t) ? [(int) $t['assigned_to']] : [(int) $t['requester_id'], (int) $t['created_by']];
            Notifier::send($to, 'New comment on ' . $t['ref'], str_limit($body, 200), $link);
        } elseif ($t['assigned_to']) {
            Notifier::send([(int) $t['assigned_to']], 'Internal note on ' . $t['ref'], str_limit($body, 200), $link);
        }
        flash('success', $internal ? 'Internal note added.' : 'Comment added.');
        redirect($link);
    }

    public function assign(int $id): void
    {
        $t = $this->load($id);
        if (!Tickets::canAssign($t) || !in_array($t['status'], Tickets::OPEN, true)) {
            $this->deny();
        }
        $units = Tickets::assignableUnits();
        $staff = Tickets::assignableStaff();
        $unitId = input_int('assigned_unit_id');
        $assignee = input_int('assigned_to');
        $priority = input('priority');
        if (($unitId && !isset($units[$unitId])) || ($assignee && !isset($staff[$assignee])) || !in_array($priority, Labels::keys('priority'), true)) {
            flash('error', 'Choose a unit, technician and priority from the lists.');
            redirect('/tickets/' . $id);
        }
        if ($assignee) {
            $unitId = (int) Database::value('SELECT unit_id FROM users WHERE id = ?', [$assignee]) ?: $unitId;
        }
        $updates = ['assigned_unit_id' => $unitId, 'assigned_to' => $assignee, 'priority' => $priority];
        if ($assignee && $t['status'] === 'new') {
            $updates['status'] = 'assigned';
        }
        if (!$assignee && $t['status'] === 'assigned') {
            $updates['status'] = 'new';
        }
        if ($assignee && !$t['first_response_at']) {
            $updates['first_response_at'] = now();
        }
        if ($priority !== $t['priority']) {
            $sla = Lookups::sla()[$priority] ?? null;
            if ($sla) {
                $created = strtotime($t['created_at']);
                $updates['response_due_at'] = date('Y-m-d H:i:s', $created + (int) round((float) $sla['response_hours'] * 3600));
                $updates['resolve_due_at'] = date('Y-m-d H:i:s', $created + (int) round((float) $sla['resolve_hours'] * 3600));
            }
            Audit::event('ticket', $id, 'priority', $t['priority'], $priority);
        }
        Database::update('tickets', $id, $updates);
        if ((int) $t['assigned_to'] !== (int) $assignee) {
            Audit::event('ticket', $id, 'assigned', $t['assignee_name'], $assignee ? $staff[$assignee] : 'Unassigned', input('note') ?: null);
        }
        if ((int) $t['assigned_unit_id'] !== (int) $unitId) {
            Audit::event('ticket', $id, 'unit', $t['unit_name'], $unitId ? (string) Database::value('SELECT name FROM units WHERE id = ?', [$unitId]) : null);
        }
        Audit::log('ticket.assign', 'ticket', $id, $updates);
        if ($assignee && (int) $t['assigned_to'] !== $assignee) {
            Notifier::send([$assignee], 'Assigned to you: ' . $t['ref'] . ($priority === 'P1' ? ' (URGENT)' : ''), $t['title'], '/tickets/' . $id);
        }
        flash('success', 'Assignment saved.');
        redirect('/tickets/' . $id);
    }

    public function take(int $id): void
    {
        $t = $this->load($id);
        if (!Tickets::canTake($t)) {
            $this->deny();
        }
        $me = auth_user();
        $updates = ['assigned_to' => (int) $me['id'], 'assigned_unit_id' => $me['unit_id'] ?: $t['assigned_unit_id']];
        if ($t['status'] === 'new') {
            $updates['status'] = 'assigned';
        }
        if (!$t['first_response_at']) {
            $updates['first_response_at'] = now();
        }
        Database::update('tickets', $id, $updates);
        Audit::event('ticket', $id, 'assigned', $t['assignee_name'], $me['full_name'], 'Picked up');
        Audit::log('ticket.take', 'ticket', $id);
        flash('success', 'You are now working on ' . $t['ref'] . '.');
        redirect('/tickets/' . $id);
    }

    public function status(int $id): void
    {
        $t = $this->load($id);
        if (!Tickets::canWork($t)) {
            $this->deny();
        }
        $to = input('to');
        $allowed = [
            'new' => ['in_progress'], 'assigned' => ['in_progress', 'pending_user'],
            'in_progress' => ['pending_user'], 'pending_user' => ['in_progress'],
        ];
        if (!in_array($to, $allowed[$t['status']] ?? [], true)) {
            flash('error', 'That status change is not possible from "' . label('ticket_status', $t['status']) . '".');
            redirect('/tickets/' . $id);
        }
        $updates = ['status' => $to];
        if (!$t['first_response_at']) {
            $updates['first_response_at'] = now();
        }
        if ($to === 'in_progress' && !$t['assigned_to']) {
            $updates['assigned_to'] = uid();
        }
        Database::update('tickets', $id, $updates);
        $note = input('note') ?: null;
        Audit::event('ticket', $id, 'status', $t['status'], $to, $note);
        Audit::log('ticket.status', 'ticket', $id, ['from' => $t['status'], 'to' => $to]);
        if ($to === 'pending_user') {
            Notifier::send([(int) $t['requester_id'], (int) $t['created_by']], $t['ref'] . ' needs your reply', $note ?? 'The ICT team is waiting for information from you.', '/tickets/' . $id);
            if ($note) {
                Database::insert('comments', ['entity_type' => 'ticket', 'entity_id' => $id, 'user_id' => uid(), 'body' => $note, 'is_internal' => 0]);
            }
        }
        flash('success', 'Status changed to ' . label('ticket_status', $to) . '.');
        redirect('/tickets/' . $id);
    }

    public function resolve(int $id): void
    {
        $t = $this->load($id);
        if (!Tickets::canWork($t) || !in_array($t['status'], Tickets::OPEN, true)) {
            $this->deny();
        }
        $v = new Validator($_POST);
        $v->required('resolution', 'What was done')->max('resolution', 5000, 'What was done')
          ->max('root_cause', 2000, 'Root cause')
          ->in('resolution_code', Labels::keys('resolution_code'), 'resolution type');
        if ($v->fails()) {
            flash('error', implode(' ', $v->errors));
            redirect('/tickets/' . $id);
        }
        Database::update('tickets', $id, [
            'status'            => 'resolved',
            'resolution'        => input('resolution'),
            'root_cause'        => input('root_cause') ?: null,
            'resolution_code'   => input('resolution_code'),
            'resolved_at'       => now(),
            'resolved_by'       => uid(),
            'assigned_to'       => $t['assigned_to'] ?: uid(),
            'first_response_at' => $t['first_response_at'] ?: now(),
        ]);
        Audit::event('ticket', $id, 'status', $t['status'], 'resolved', str_limit(input('resolution'), 480));
        Audit::log('ticket.resolve', 'ticket', $id, ['code' => input('resolution_code')]);
        Notifier::send([(int) $t['requester_id'], (int) $t['created_by']], $t['ref'] . ' has been resolved', 'Please confirm it works, or reopen it if the problem continues.', '/tickets/' . $id);
        flash('success', $t['ref'] . ' marked as resolved. The requester has been asked to confirm.');
        redirect('/tickets/' . $id);
    }

    public function close(int $id): void
    {
        $t = $this->load($id);
        $requester = Tickets::isRequester($t);
        if ($t['status'] !== 'resolved' || (!$requester && !Tickets::canWork($t) && !Tickets::canAssign($t))) {
            $this->deny();
        }
        $rating = input_int('satisfaction');
        Database::update('tickets', $id, [
            'status'       => 'closed',
            'closed_at'    => now(),
            'satisfaction' => $requester && $rating && $rating >= 1 && $rating <= 5 ? $rating : $t['satisfaction'],
            'feedback'     => $requester && input('feedback') !== '' ? mb_substr(input('feedback'), 0, 500) : $t['feedback'],
        ]);
        Audit::event('ticket', $id, 'status', 'resolved', 'closed', $requester ? 'Confirmed by requester' : null);
        Audit::log('ticket.close', 'ticket', $id, ['rating' => $rating]);
        flash('success', $t['ref'] . ' is closed.' . ($requester ? ' Thank you for the feedback.' : ''));
        redirect('/tickets/' . $id);
    }

    public function reopen(int $id): void
    {
        $t = $this->load($id);
        if (!in_array($t['status'], ['resolved', 'closed'], true) || (!Tickets::isRequester($t) && !Tickets::canWork($t))) {
            $this->deny();
        }
        $reason = input('reason');
        if ($reason === '') {
            flash('error', 'Say why the issue is not solved.');
            redirect('/tickets/' . $id);
        }
        $to = $t['assigned_to'] ? 'in_progress' : 'new';
        Database::update('tickets', $id, ['status' => $to, 'resolved_at' => null, 'closed_at' => null, 'reopen_count' => (int) $t['reopen_count'] + 1]);
        Database::insert('comments', ['entity_type' => 'ticket', 'entity_id' => $id, 'user_id' => uid(), 'body' => 'Reopened: ' . $reason, 'is_internal' => 0]);
        Audit::event('ticket', $id, 'reopened', $t['status'], $to, str_limit($reason, 480));
        Audit::log('ticket.reopen', 'ticket', $id);
        Notifier::send(array_merge([(int) $t['assigned_to']], $t['assigned_to'] ? [] : Tickets::triageUsers($t['assigned_unit_id'] ? (int) $t['assigned_unit_id'] : null, $t['priority'])), $t['ref'] . ' was reopened', $reason, '/tickets/' . $id);
        flash('success', $t['ref'] . ' has been reopened.');
        redirect('/tickets/' . $id);
    }

    public function cancel(int $id): void
    {
        $t = $this->load($id);
        $reject = Tickets::canAssign($t);
        $requesterCancel = Tickets::isRequester($t) && in_array($t['status'], ['new', 'assigned'], true);
        if (!in_array($t['status'], Tickets::OPEN, true) || (!$reject && !$requesterCancel)) {
            $this->deny();
        }
        $reason = input('reason');
        if ($reason === '') {
            flash('error', 'Give a reason.');
            redirect('/tickets/' . $id);
        }
        $to = $requesterCancel && !$reject ? 'cancelled' : (input('mode') === 'cancel' ? 'cancelled' : 'rejected');
        Database::update('tickets', $id, ['status' => $to, 'closed_at' => now()]);
        Database::insert('comments', ['entity_type' => 'ticket', 'entity_id' => $id, 'user_id' => uid(), 'body' => label('ticket_status', $to) . ': ' . $reason, 'is_internal' => 0]);
        Audit::event('ticket', $id, 'status', $t['status'], $to, str_limit($reason, 480));
        Audit::log('ticket.' . $to, 'ticket', $id);
        Notifier::send([(int) $t['requester_id'], (int) $t['created_by'], (int) $t['assigned_to']], $t['ref'] . ' was ' . strtolower(label('ticket_status', $to)), $reason, '/tickets/' . $id);
        flash('success', $t['ref'] . ' is ' . strtolower(label('ticket_status', $to)) . '.');
        redirect('/tickets/' . $id);
    }

    public function attach(int $id): void
    {
        $t = $this->load($id);
        if (in_array($t['status'], ['closed', 'cancelled', 'rejected'], true)) {
            $this->deny();
        }
        $err = Upload::store('attachment', 'ticket', $id);
        flash($err ? 'error' : 'success', $err ?? 'File attached.');
        redirect('/tickets/' . $id);
    }

    private function load(int $id): array
    {
        $this->authorize('tickets.view');
        $t = Tickets::find($id);
        if (!$t || !Gate::allows('tickets.view', 'tickets', $t)) {
            $this->notFound();
        }
        return $t;
    }
}
