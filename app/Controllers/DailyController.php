<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Labels;
use App\Core\Notifier;
use App\Repositories\DailyRepository as Daily;
use App\Repositories\Lookups;

final class DailyController extends Controller
{
    /** Earliest past date a report can still be filed or corrected. */
    private const BACKFILL_DAYS = 7;

    public function myDay(): void
    {
        $this->authorize('daily.submit');
        $date = query('date', today());
        if (!is_valid_date($date) || $date > date('Y-m-d', strtotime('+1 day')) || $date < date('Y-m-d', strtotime('-60 days'))) {
            $date = today();
        }
        $report = Daily::forUser(uid(), $date);
        $items = $report ? Daily::items((int) $report['id']) : [];
        $editable = $date >= date('Y-m-d', strtotime('-' . self::BACKFILL_DAYS . ' days'))
            && (!$report || in_array($report['status'], ['planned', 'submitted', 'returned'], true));
        $this->view('daily/my_day', [
            'title'      => 'My day',
            'date'       => $date,
            'report'     => $report,
            'items'      => $items,
            'editable'   => $editable,
            'recent'     => Daily::recent(uid()),
            'workingDay' => Daily::isWorkingDay($date),
            'openWork'   => $this->openWorkRefs(),
        ]);
    }

    /** The user's open tickets, changes and tasks, to link items to. */
    private function openWorkRefs(): array
    {
        $me = uid();
        return Database::pairs(
            "SELECT ref, CONCAT(ref, ' · ', LEFT(title, 60)) FROM (
                SELECT ref, title, created_at FROM tickets WHERE assigned_to = ? AND status IN ('new','assigned','in_progress','pending_user')
                UNION ALL SELECT ref, title, created_at FROM changes WHERE (implementer_id = ? OR created_by = ?) AND status IN ('draft','submitted','approved','returned')
                UNION ALL SELECT ref, title, created_at FROM tasks WHERE assigned_to = ? AND status IN ('todo','in_progress','blocked')
             ) w ORDER BY created_at DESC LIMIT 60",
            [$me, $me, $me, $me]
        );
    }

    public function save(): void
    {
        $this->authorize('daily.submit');
        $date = input('date');
        $action = input('action') === 'report' ? 'report' : 'plan';
        if (!is_valid_date($date) || $date > date('Y-m-d', strtotime('+1 day')) || $date < date('Y-m-d', strtotime('-' . self::BACKFILL_DAYS . ' days'))) {
            flash('error', 'Daily reports can be filed for tomorrow, today, or the last ' . self::BACKFILL_DAYS . ' days.');
            redirect('/daily');
        }
        if ($action === 'report' && $date > today()) {
            flash('error', 'You can plan tomorrow, but report on it only when the day is done.');
            redirect('/daily', ['date' => $date]);
        }
        $existing = Daily::forUser(uid(), $date);
        if ($existing && !in_array($existing['status'], ['planned', 'submitted', 'returned'], true)) {
            flash('error', 'This day has been reviewed and is locked.');
            redirect('/daily', ['date' => $date]);
        }

        $rows = $_POST['items'] ?? [];
        $items = [];
        $errors = [];
        $hours = 0.0;
        $oldItems = $existing ? array_column(Daily::items((int) $existing['id']), null, 'id') : [];
        if (is_array($rows)) {
            foreach ($rows as $r) {
                if (!is_array($r)) {
                    continue;
                }
                $desc = trim((string) ($r['description'] ?? ''));
                if ($desc === '') {
                    continue;
                }
                $type = (string) ($r['activity_type'] ?? 'other');
                $status = (string) ($r['status'] ?? 'planned');
                $ref = strtoupper(trim((string) ($r['link_ref'] ?? '')));
                $h = trim((string) ($r['hours'] ?? ''));
                if (!in_array($type, Labels::keys('activity_type'), true)) {
                    $type = 'other';
                }
                if (!in_array($status, Labels::keys('item_status'), true)) {
                    $status = 'planned';
                }
                if ($ref !== '' && !preg_match('/^(INC|SR|CR|ECR|TSK)-\d{4}-\d{1,6}$/', $ref)) {
                    $errors[] = 'Reference "' . $ref . '" is not a valid INC-, SR-, CR-, ECR- or TSK- number.';
                    $ref = '';
                }
                if ($h !== '' && (!is_numeric($h) || (float) $h < 0 || (float) $h > 24)) {
                    $errors[] = 'Hours must be between 0 and 24.';
                    $h = '';
                }
                if ($action === 'report' && $status === 'planned') {
                    $errors[] = 'Set the status of every item ("' . str_limit($desc, 40) . '" is still "Planned").';
                }
                $oldId = isset($r['id']) && ctype_digit((string) $r['id']) ? (int) $r['id'] : null;
                $wasPlanned = $oldId && isset($oldItems[$oldId]) ? (int) $oldItems[$oldId]['is_planned'] : null;
                $items[] = [
                    'description'   => mb_substr($desc, 0, 500),
                    'activity_type' => $type,
                    'link_ref'      => $ref ?: null,
                    'is_urgent'     => !empty($r['is_urgent']) ? 1 : 0,
                    'status'        => $status,
                    'hours'         => $h === '' ? null : round((float) $h, 2),
                    'outcome'       => mb_substr(trim((string) ($r['outcome'] ?? '')), 0, 500) ?: null,
                    // Items added after the plan was sent are unplanned work.
                    'is_planned'    => $wasPlanned ?? (($existing && $existing['plan_submitted_at']) ? 0 : 1),
                ];
                $hours += $h === '' ? 0 : (float) $h;
            }
        }
        if (!$items) {
            $errors[] = 'Add at least one item.';
        }
        if ($hours > 24) {
            $errors[] = 'Total hours cannot be more than 24.';
        }
        if ($errors) {
            flash('error', implode(' ', array_unique($errors)));
            remember_input(['items' => $rows, 'summary' => input('summary'), 'blockers' => input('blockers')]);
            redirect('/daily', ['date' => $date]);
        }

        $id = Database::transaction(function () use ($existing, $date, $action, $items) {
            $fields = ['summary' => input('summary') ?: null, 'blockers' => input('blockers') ?: null];
            if ($action === 'plan') {
                $fields['status'] = $existing && in_array($existing['status'], ['submitted', 'returned'], true) ? $existing['status'] : 'planned';
                if (!$existing || !$existing['plan_submitted_at']) {
                    $fields['plan_submitted_at'] = now();
                }
            } else {
                $fields['status'] = 'submitted';
                $fields['report_submitted_at'] = now();
            }
            if ($existing) {
                $id = (int) $existing['id'];
                Database::update('daily_reports', $id, $fields);
                Database::run('DELETE FROM daily_items WHERE daily_report_id = ?', [$id]);
            } else {
                $id = Database::insert('daily_reports', $fields + ['user_id' => uid(), 'report_date' => $date]);
            }
            foreach ($items as $i => $item) {
                $item['daily_report_id'] = $id;
                $item['sort_order'] = $i;
                if ($action === 'plan' && !$existing) {
                    $item['is_planned'] = 1;
                }
                Database::insert('daily_items', $item);
            }
            return $id;
        });
        Audit::log($action === 'plan' ? 'daily.plan' : 'daily.report', 'daily', $id, ['date' => $date, 'items' => count($items)]);
        if ($action === 'report' && $existing && $existing['status'] === 'returned' && $existing['reviewed_by']) {
            Notifier::send([(int) $existing['reviewed_by']], 'Daily report corrected: ' . auth_user()['full_name'], fmt_date($date), '/daily/' . $id);
        }
        flash('success', $action === 'plan' ? 'Plan for ' . fmt_date($date) . ' saved.' : 'End-of-day report for ' . fmt_date($date) . ' submitted.');
        redirect('/daily', ['date' => $date]);
    }

    public function team(): void
    {
        if (!Gate::can('daily.view') && !Gate::can('daily.review')) {
            $this->deny();
        }
        $date = query('date', today());
        if (!is_valid_date($date)) {
            $date = today();
        }
        $unit = query('unit_id') !== '' && ctype_digit(query('unit_id')) ? (int) query('unit_id') : null;
        $rows = Daily::team($date, $unit);
        $this->view('daily/team', [
            'title'      => 'Team daily reports',
            'date'       => $date,
            'rows'       => $rows,
            'unit'       => $unit,
            'units'      => Gate::hasScope('daily.view', 'all') ? Lookups::units() : [],
            'workingDay' => Daily::isWorkingDay($date),
        ]);
    }

    public function show(int $id): void
    {
        $r = $this->load($id);
        $this->view('daily/show', [
            'title'     => 'Daily report · ' . $r['owner_name'],
            'r'         => $r,
            'items'     => Daily::items($id),
            'canReview' => Daily::canReview($r) && in_array($r['status'], ['submitted', 'reviewed', 'returned'], true),
        ]);
    }

    public function review(int $id): void
    {
        $r = $this->load($id);
        if (!Daily::canReview($r) || !in_array($r['status'], ['submitted', 'reviewed', 'returned'], true)) {
            $this->deny();
        }
        $decision = input('decision') === 'returned' ? 'returned' : 'reviewed';
        $note = mb_substr(input('note'), 0, 500);
        if ($decision === 'returned' && $note === '') {
            flash('error', 'Say what needs to be corrected.');
            redirect('/daily/' . $id);
        }
        Database::update('daily_reports', $id, ['status' => $decision, 'reviewed_by' => uid(), 'reviewed_at' => now(), 'review_note' => $note ?: null]);
        Audit::log('daily.' . $decision, 'daily', $id, ['note' => $note]);
        Notifier::send([(int) $r['user_id']], $decision === 'returned' ? 'Your daily report for ' . fmt_date($r['report_date']) . ' was returned' : 'Your daily report for ' . fmt_date($r['report_date']) . ' was reviewed', $note ?: null, '/daily?date=' . $r['report_date']);
        flash('success', $decision === 'returned' ? 'Report returned for correction.' : 'Report marked as reviewed.');
        redirect('/daily/team', ['date' => $r['report_date']]);
    }

    private function load(int $id): array
    {
        $r = Daily::find($id);
        if (!$r || !(Gate::allows('daily.view', 'daily', $r) || Daily::canReview($r))) {
            $this->notFound();
        }
        return $r;
    }
}
