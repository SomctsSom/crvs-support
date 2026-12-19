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
use App\Repositories\ChangeRepository as Changes;
use App\Repositories\TicketRepository;

final class ChangeController extends Controller
{
    private const FIELDS = ['title', 'area', 'category', 'change_type', 'system_asset', 'unit_id', 'requested_by', 'implementer_id',
        'changed_from', 'changed_to', 'reason', 'impact', 'planned_start', 'planned_end', 'test_plan', 'rollback_plan',
        'actual_start', 'actual_end', 'result', 'tests_evidence', 'incident_ref', 'verbal_approval'];

    public function index(): void
    {
        $this->authorize('changes.view');
        $tabs = ['all' => 'All changes', 'mine' => 'Mine', 'upcoming' => 'Planned'];
        if (Gate::can('changes.approve')) {
            $tabs['approval'] = 'Awaiting approval';
        }
        if (Gate::can('changes.verify')) {
            $tabs['verify'] = 'Awaiting verification';
        }
        $tab = query('tab', 'all');
        if (!isset($tabs[$tab])) {
            $tab = 'all';
        }
        $filters = [];
        foreach (['area', 'status', 'category', 'unit_id', 'result', 'from', 'to', 'q'] as $k) {
            $filters[$k] = query($k);
        }
        [$rows, $pager] = Changes::search($tab, $filters);
        $counts = [
            'approval' => Gate::can('changes.approve') ? (int) Database::value("SELECT COUNT(*) FROM changes WHERE status = 'submitted'") : 0,
            'verify'   => Gate::can('changes.verify') ? (int) Database::value("SELECT COUNT(*) FROM changes WHERE status = 'completed'") : 0,
        ];
        $this->view('changes/index', ['title' => 'Change logsheet', 'rows' => $rows, 'pager' => $pager, 'tab' => $tab, 'tabs' => $tabs,
            'filters' => $filters, 'units' => Changes::ictUnits(), 'counts' => $counts]);
    }

    public function create(): void
    {
        $this->authorize('changes.create');
        $this->form(null);
    }

    public function edit(int $id): void
    {
        $c = $this->load($id);
        if (!Changes::canEdit($c)) {
            flash('error', 'This change can no longer be edited (' . label('change_status', $c['status']) . ').');
            redirect('/changes/' . $id);
        }
        $this->form($c);
    }

    private function form(?array $c): void
    {
        $this->view('changes/form', [
            'title'        => $c ? 'Edit ' . $c['ref'] : 'Log a change',
            'c'            => $c,
            'units'        => Changes::ictUnits(),
            'implementers' => Changes::implementers(),
        ]);
    }

    public function store(): void
    {
        $this->authorize('changes.create');
        $action = input('action');
        $data = $this->validated($action, null);
        $id = Database::transaction(function () use ($data, $action) {
            $data['ref'] = Refs::next($data['category'] === 'emergency' ? 'ECR' : 'CR');
            $data['created_by'] = uid();
            $data['status'] = 'draft';
            $id = Database::insert('changes', $data);
            Audit::event('change', $id, 'created', null, $data['ref']);
            Audit::log('change.create', 'change', $id, ['ref' => $data['ref'], 'area' => $data['area'], 'category' => $data['category']]);
            return $id;
        });
        $this->afterSave($id, $action);
    }

    public function update(int $id): void
    {
        $c = $this->load($id);
        if (!Changes::canEdit($c)) {
            $this->deny();
        }
        $action = input('action');
        $data = $this->validated($action, $c);
        Database::update('changes', $id, $data);
        Audit::event('change', $id, 'edited');
        Audit::log('change.update', 'change', $id, ['changed' => array_keys(Audit::diff($c, $data))]);
        $this->afterSave($id, $action);
    }

    /** Validate the form for the requested action and return the column values. */
    private function validated(string $action, ?array $existing): array
    {
        if (!in_array($action, ['draft', 'submit', 'complete'], true)) {
            $action = 'draft';
        }
        $v = new Validator($_POST);
        $v->required('title', 'Title')->max('title', 200, 'Title')
          ->in('area', Labels::keys('area'), 'area')
          ->in('category', Labels::keys('change_category'), 'category')
          ->required('change_type', 'Change type')->max('change_type', 80, 'Change type')
          ->required('system_asset', 'System / asset')->max('system_asset', 200, 'System / asset')
          ->exists('unit_id', 'units', 'unit', false)
          ->exists('implementer_id', 'users', 'implementer')
          ->max('requested_by', 150, 'Requested by')
          ->required('changed_from', 'Changed from')->max('changed_from', 20000, 'Changed from')
          ->required('changed_to', 'Changed to')->max('changed_to', 20000, 'Changed to')
          ->required('reason', 'Reason')->max('reason', 5000, 'Reason')
          ->datetime('planned_start', 'Planned start')->datetime('planned_end', 'Planned end')
          ->datetime('actual_start', 'Actual start')->datetime('actual_end', 'Actual end')
          ->in('result', Labels::keys('result'), 'result', true)
          ->max('incident_ref', 40, 'Incident reference')->max('verbal_approval', 200, 'Verbal approval');

        $category = $v->value('category');
        $ps = parse_dt($v->value('planned_start'));
        $pe = parse_dt($v->value('planned_end'));
        $as = parse_dt($v->value('actual_start'));
        $ae = parse_dt($v->value('actual_end'));
        if ($ps && $pe && $pe < $ps) {
            $v->add('planned_end', 'Planned end must be after the planned start.');
        }
        if ($as && $ae && $ae < $as) {
            $v->add('actual_end', 'Actual end must be after the actual start.');
        }
        if ($action === 'submit') {
            if ($category === 'emergency') {
                $v->add('category', 'Emergency changes are logged after the fact with "Log as completed".');
            }
            foreach (['planned_start' => 'Planned start', 'planned_end' => 'Planned end', 'impact' => 'Expected impact', 'test_plan' => 'Test plan', 'rollback_plan' => 'Rollback plan'] as $f => $label) {
                if ($v->value($f) === '') {
                    $v->add($f, "{$label} is required to submit for approval.");
                }
            }
            if ($ps && $ps < now() && !isset($v->errors['planned_start'])) {
                $v->add('planned_start', 'The planned start is in the past. Normal and Major changes must be approved before they happen.');
            }
        }
        if ($action === 'complete') {
            $approved = $existing && in_array($existing['status'], ['approved', 'returned'], true) && $existing['approver_id'];
            if (!$approved && !in_array($category, ['standard', 'emergency'], true)) {
                $v->add('category', 'Only Standard and Emergency changes can be logged as completed without prior approval. Submit Normal and Major changes for approval first.');
            }
            foreach (['actual_start' => 'Actual start', 'actual_end' => 'Actual end', 'result' => 'Result', 'tests_evidence' => 'Tests and evidence'] as $f => $label) {
                if ($v->value($f) === '') {
                    $v->add($f, "{$label} is required to report the outcome.");
                }
            }
            if ($category === 'emergency' && $v->value('verbal_approval') === '') {
                $v->add('verbal_approval', 'Record who approved the emergency change and when.');
            }
            if ($as && $as > date('Y-m-d H:i:s', time() + 600)) {
                $v->add('actual_start', 'The actual start cannot be in the future.');
            }
        }
        if ($v->fails()) {
            $v->failRedirect($existing ? '/changes/' . $existing['id'] . '/edit' : '/changes/new');
        }
        $implementer = input_int('implementer_id') ?? ($existing['implementer_id'] ?? uid());
        return [
            'title'           => input('title'),
            'area'            => input('area'),
            'category'        => $category,
            'change_type'     => input('change_type'),
            'system_asset'    => input('system_asset'),
            'unit_id'         => input_int('unit_id'),
            'requested_by'    => input('requested_by') ?: null,
            'implementer_id'  => $implementer,
            'changed_from'    => input('changed_from'),
            'changed_to'      => input('changed_to'),
            'reason'          => input('reason'),
            'impact'          => input('impact') ?: null,
            'planned_start'   => $ps,
            'planned_end'     => $pe,
            'test_plan'       => input('test_plan') ?: null,
            'rollback_plan'   => input('rollback_plan') ?: null,
            'actual_start'    => $as,
            'actual_end'      => $ae,
            'result'          => input('result') ?: null,
            'tests_evidence'  => input('tests_evidence') ?: null,
            'incident_ref'    => input('incident_ref') ?: null,
            'verbal_approval' => $category === 'emergency' ? (input('verbal_approval') ?: null) : null,
        ];
    }

    private function afterSave(int $id, string $action): void
    {
        $c = Changes::find($id);
        if ($action === 'submit') {
            $this->doSubmit($c);
            flash('success', $c['ref'] . ' was submitted for approval. The advance notice has gone to the approvers.');
        } elseif ($action === 'complete') {
            $this->doComplete($c);
            flash('success', $c['ref'] . ' outcome recorded. It now awaits verification by the Director.');
        } else {
            flash('success', $c['ref'] . ' saved as draft.');
        }
        redirect('/changes/' . $id);
    }

    public function show(int $id): void
    {
        $c = $this->load($id);
        $this->view('changes/show', [
            'title'      => $c['ref'],
            'c'          => $c,
            'comments'   => Database::all("SELECT cm.*, u.full_name FROM comments cm JOIN users u ON u.id = cm.user_id WHERE cm.entity_type = 'change' AND cm.entity_id = ? ORDER BY cm.created_at", [$id]),
            'events'     => TicketRepository::events('change', $id),
            'files'      => Upload::forEntity('change', $id),
            'canEdit'    => Changes::canEdit($c),
            'isOwner'    => Changes::isOwner($c),
            'canApprove' => Gate::can('changes.approve') && $c['status'] === 'submitted',
            'canVerify'  => Gate::can('changes.verify') && $c['status'] === 'completed',
            'selfReview' => Changes::isOwner($c),
        ]);
    }

    public function submit(int $id): void
    {
        $c = $this->load($id);
        if (!Changes::canEdit($c) || $c['status'] === 'returned') {
            $this->deny();
        }
        $missing = [];
        foreach (['planned_start' => 'planned start', 'planned_end' => 'planned end', 'impact' => 'expected impact', 'test_plan' => 'test plan', 'rollback_plan' => 'rollback plan'] as $f => $label) {
            if (empty($c[$f])) {
                $missing[] = $label;
            }
        }
        if ($c['category'] === 'emergency' || $missing || strtotime((string) $c['planned_start']) < time()) {
            flash('error', $c['category'] === 'emergency'
                ? 'Emergency changes are logged after the fact with "Log as completed".'
                : ($missing ? 'Add the ' . implode(', ', $missing) . ' before submitting.' : 'The planned start is in the past. Choose a new window.'));
            redirect('/changes/' . $id . '/edit');
        }
        $this->doSubmit($c);
        flash('success', $c['ref'] . ' was submitted for approval. The advance notice has gone to the approvers.');
        redirect('/changes/' . $id);
    }

    private function doSubmit(array $c): void
    {
        Database::update('changes', (int) $c['id'], ['status' => 'submitted', 'notice_sent_at' => now(), 'approver_id' => null, 'approved_at' => null, 'approval_note' => null]);
        Audit::event('change', (int) $c['id'], 'submitted', $c['status'], 'submitted');
        Audit::log('change.submit', 'change', (int) $c['id']);
        $when = fmt_dt($c['planned_start']) . ' to ' . fmt_time($c['planned_end']);
        Notifier::send(
            array_merge(Gate::usersWith('changes.approve'), Changes::unitHeads($c['unit_id'] ? (int) $c['unit_id'] : null)),
            'Advance notice: ' . $c['ref'] . ' (' . label('change_category', $c['category']) . ')',
            label('area', $c['area']) . ' · ' . $c['system_asset'] . ' · ' . $when,
            '/changes/' . $c['id']
        );
    }

    private function doComplete(array $c): void
    {
        Database::update('changes', (int) $c['id'], ['status' => 'completed', 'completed_at' => now(), 'verified_by' => null, 'verified_at' => null]);
        Audit::event('change', (int) $c['id'], 'completed', $c['status'], label('result', $c['result']));
        Audit::log('change.complete', 'change', (int) $c['id'], ['result' => $c['result']]);
        $title = ($c['category'] === 'emergency' ? 'Emergency change ' : 'Change ') . $c['ref'] . ': ' . label('result', $c['result']);
        Notifier::send(array_merge(Gate::usersWith('changes.verify'), Changes::unitHeads($c['unit_id'] ? (int) $c['unit_id'] : null)), $title, $c['system_asset'] . ' — please verify', '/changes/' . $c['id']);
    }

    public function decide(int $id): void
    {
        $c = $this->load($id);
        $this->authorize('changes.approve');
        if ($c['status'] !== 'submitted') {
            flash('error', 'Only changes awaiting approval can be approved or rejected.');
            redirect('/changes/' . $id);
        }
        if (Changes::isOwner($c)) {
            flash('error', 'You cannot approve a change you requested or will implement. Ask another approver.');
            redirect('/changes/' . $id);
        }
        $decision = input('decision');
        $note = mb_substr(input('note'), 0, 500);
        if (!in_array($decision, ['approved', 'rejected'], true) || ($decision === 'rejected' && $note === '')) {
            flash('error', $decision === 'rejected' ? 'Give a reason for rejecting the change.' : 'Choose approve or reject.');
            redirect('/changes/' . $id);
        }
        Database::update('changes', $id, ['status' => $decision, 'approver_id' => uid(), 'approved_at' => now(), 'approval_note' => $note ?: null]);
        Audit::event('change', $id, $decision, 'submitted', $decision, $note ?: null);
        Audit::log('change.' . $decision, 'change', $id, ['note' => $note]);
        Notifier::send([(int) $c['created_by'], (int) $c['implementer_id']], $c['ref'] . ' was ' . $decision, $note ?: ($decision === 'approved' ? 'Go ahead in the planned window, then report the outcome.' : null), '/changes/' . $id);
        flash('success', $c['ref'] . ' ' . $decision . '.');
        redirect('/changes/' . $id);
    }

    public function complete(int $id): void
    {
        $c = $this->load($id);
        if ($c['status'] !== 'approved' || (!Changes::isOwner($c) && !Gate::can('changes.approve'))) {
            $this->deny();
        }
        $v = new Validator($_POST);
        $v->datetime('actual_start', 'Actual start', false)->datetime('actual_end', 'Actual end', false)
          ->in('result', Labels::keys('result'), 'result')
          ->required('tests_evidence', 'Tests and evidence')->max('tests_evidence', 5000, 'Tests and evidence')
          ->max('incident_ref', 40, 'Incident reference');
        $as = parse_dt($v->value('actual_start'));
        $ae = parse_dt($v->value('actual_end'));
        if ($as && $ae && $ae < $as) {
            $v->add('actual_end', 'Actual end must be after the actual start.');
        }
        if ($v->fails()) {
            flash('error', implode(' ', $v->errors));
            redirect('/changes/' . $id);
        }
        Database::update('changes', $id, [
            'actual_start'   => $as,
            'actual_end'     => $ae,
            'result'         => input('result'),
            'tests_evidence' => input('tests_evidence'),
            'incident_ref'   => input('incident_ref') ?: null,
            'changed_to'     => input('changed_to') !== '' ? input('changed_to') : $c['changed_to'],
        ]);
        $this->doComplete(Changes::find($id));
        flash('success', 'Outcome recorded for ' . $c['ref'] . '. It now awaits verification.');
        redirect('/changes/' . $id);
    }

    public function review(int $id): void
    {
        $c = $this->load($id);
        $this->authorize('changes.verify');
        if ($c['status'] !== 'completed') {
            flash('error', 'Only completed changes can be verified or returned.');
            redirect('/changes/' . $id);
        }
        if (Changes::isOwner($c)) {
            flash('error', 'You cannot verify a change you made. Ask another verifier.');
            redirect('/changes/' . $id);
        }
        $decision = input('decision');
        $note = mb_substr(input('note'), 0, 500);
        if (!in_array($decision, ['verified', 'returned'], true) || ($decision === 'returned' && $note === '')) {
            flash('error', $decision === 'returned' ? 'Say what must be corrected.' : 'Choose verify or return.');
            redirect('/changes/' . $id);
        }
        Database::update('changes', $id, ['status' => $decision, 'verified_by' => uid(), 'verified_at' => now(), 'review_note' => $note ?: null]);
        Audit::event('change', $id, $decision, 'completed', $decision, $note ?: null);
        Audit::log('change.' . $decision, 'change', $id, ['note' => $note]);
        Notifier::send([(int) $c['created_by'], (int) $c['implementer_id']], $c['ref'] . ($decision === 'verified' ? ' verified' : ' returned for correction'), $note ?: null, '/changes/' . $id);
        flash('success', $c['ref'] . ($decision === 'verified' ? ' verified and locked.' : ' returned to the unit.'));
        redirect('/changes/' . $id);
    }

    public function cancel(int $id): void
    {
        $c = $this->load($id);
        if (!in_array($c['status'], ['draft', 'submitted', 'approved', 'rejected'], true) || (!Changes::isOwner($c) && !Gate::can('changes.approve'))) {
            $this->deny();
        }
        $reason = input('reason');
        if ($reason === '') {
            flash('error', 'Give a reason for cancelling.');
            redirect('/changes/' . $id);
        }
        Database::update('changes', $id, ['status' => 'cancelled']);
        Audit::event('change', $id, 'cancelled', $c['status'], 'cancelled', $reason);
        Audit::log('change.cancel', 'change', $id, ['reason' => $reason]);
        if (in_array($c['status'], ['submitted', 'approved'], true)) {
            Notifier::send(Gate::usersWith('changes.approve'), $c['ref'] . ' was cancelled', $reason, '/changes/' . $id);
        }
        flash('success', $c['ref'] . ' cancelled.');
        redirect('/changes/' . $id);
    }

    public function comment(int $id): void
    {
        $c = $this->load($id);
        $body = input('body');
        if ($body === '' || mb_strlen($body) > 5000) {
            flash('error', 'Write a comment of up to 5,000 characters.');
            redirect('/changes/' . $id);
        }
        Database::insert('comments', ['entity_type' => 'change', 'entity_id' => $id, 'user_id' => uid(), 'body' => $body, 'is_internal' => 0]);
        Audit::log('change.comment', 'change', $id);
        Notifier::send([(int) $c['created_by'], (int) $c['implementer_id'], (int) $c['approver_id']], 'Comment on ' . $c['ref'], str_limit($body, 200), '/changes/' . $id);
        flash('success', 'Comment added.');
        redirect('/changes/' . $id);
    }

    public function attach(int $id): void
    {
        $c = $this->load($id);
        if ($c['status'] === 'verified' || $c['status'] === 'cancelled') {
            $this->deny();
        }
        $err = Upload::store('attachment', 'change', $id);
        flash($err ? 'error' : 'success', $err ?? 'File attached.');
        redirect('/changes/' . $id);
    }

    private function load(int $id): array
    {
        $this->authorize('changes.view');
        $c = Changes::find($id);
        if (!$c || !(Gate::allows('changes.view', 'changes', $c)
            || (Gate::can('changes.approve') && $c['status'] === 'submitted')
            || (Gate::can('changes.verify') && $c['status'] === 'completed'))) {
            $this->notFound();
        }
        return $c;
    }
}
