<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Labels;

/**
 * The 12 standard reports. Each returns column headings and rows (plain values),
 * so the same result renders as a table or streams as CSV.
 * $access comes from Gate::reportAccess() and limits rows to granted units/districts.
 */
final class Reports
{
    /** Which filters each report shows. */
    public const FILTERS = [
        'R01' => ['dates', 'kind', 'ticket_status', 'priority', 'district', 'unit'],
        'R02' => ['dates', 'kind'],
        'R03' => ['dates', 'kind', 'unit'],
        'R04' => ['dates', 'unit'],
        'R05' => ['dates', 'department'],
        'R06' => ['dates', 'area', 'change_status', 'unit'],
        'R07' => ['dates', 'unit'],
        'R08' => ['dates', 'area', 'unit'],
        'R09' => ['dates', 'unit'],
        'R10' => ['dates', 'unit'],
        'R11' => ['dates', 'unit'],
        'R12' => ['dates'],
    ];

    public static function run(string $code, array $f, array $access): array
    {
        $from = $f['from'] . ' 00:00:00';
        $to = $f['to'] . ' 23:59:59';
        return match ($code) {
            'R01' => self::ticketRegister($from, $to, $f, $access),
            'R02' => self::byDistrict($from, $to, $f, $access),
            'R03' => self::sla($from, $to, $f, $access),
            'R04' => self::technicians($from, $to, $f, $access),
            'R05' => self::requestsByDepartment($from, $to, $f, $access),
            'R06' => self::changeRegister($from, $to, $f, $access, false),
            'R07' => self::changeSummary($from, $to, $f, $access),
            'R08' => self::changeRegister($from, $to, $f, $access, true),
            'R09' => self::dailyCompliance($f, $access),
            'R10' => self::dailyLog($f, $access),
            'R11' => self::tasksByUnit($from, $to, $f, $access),
            'R12' => self::audit($from, $to, $access),
            default => ['columns' => [], 'rows' => []],
        };
    }

    /** SQL restricting rows to the units/districts granted. */
    private static function restrict(array $access, ?string $unitCol, ?string $districtCol): array
    {
        if ($access['all']) {
            return ['1 = 1', []];
        }
        $parts = [];
        $params = [];
        if ($unitCol && $access['unit_ids']) {
            $parts[] = $unitCol . ' IN (' . Database::placeholders($access['unit_ids']) . ')';
            $params = array_merge($params, $access['unit_ids']);
        }
        if ($districtCol && $access['district_ids']) {
            $parts[] = $districtCol . ' IN (' . Database::placeholders($access['district_ids']) . ')';
            $params = array_merge($params, $access['district_ids']);
        }
        return ['(' . implode(' OR ', $parts ?: ['0 = 1']) . ')', $params];
    }

    private static function hours(?string $from, ?string $to): ?float
    {
        if (!$from || !$to) {
            return null;
        }
        return round((strtotime($to) - strtotime($from)) / 3600, 1);
    }

    private static function pct(int|float $part, int|float $whole): string
    {
        return $whole > 0 ? round($part * 100 / $whole) . '%' : '—';
    }

    private static function ticketFilters(array $f, array &$where, array &$params): void
    {
        $map = ['kind' => 't.kind', 'ticket_status' => 't.status', 'priority' => 't.priority', 'district_id' => 't.district_id', 'unit_id' => 't.assigned_unit_id', 'department_id' => 't.department_id'];
        foreach ($map as $k => $col) {
            if (!empty($f[$k])) {
                $where[] = "{$col} = ?";
                $params[] = $f[$k];
            }
        }
    }

    private static function ticketRegister(string $from, string $to, array $f, array $access): array
    {
        [$r, $params] = self::restrict($access, 't.assigned_unit_id', 't.district_id');
        $where = [$r, 't.created_at BETWEEN ? AND ?'];
        array_push($params, $from, $to);
        self::ticketFilters($f, $where, $params);
        $rows = Database::all(
            'SELECT t.*, c.name AS category, d.name AS district, dep.name AS department, un.name AS unit,
                    COALESCE(ru.full_name, t.requester_name) AS requester, au.full_name AS assignee, rv.full_name AS resolver
               FROM tickets t
          LEFT JOIN categories c ON c.id = t.category_id
          LEFT JOIN districts d ON d.id = t.district_id
          LEFT JOIN departments dep ON dep.id = t.department_id
          LEFT JOIN units un ON un.id = t.assigned_unit_id
          LEFT JOIN users ru ON ru.id = t.requester_id
          LEFT JOIN users au ON au.id = t.assigned_to
          LEFT JOIN users rv ON rv.id = t.resolved_by
              WHERE ' . implode(' AND ', $where) . ' ORDER BY t.created_at DESC LIMIT 50000',
            $params
        );
        $out = [];
        foreach ($rows as $t) {
            $met = $t['resolved_at'] && $t['resolve_due_at'] ? ($t['resolved_at'] <= $t['resolve_due_at'] ? 'Yes' : 'No') : '';
            $out[] = [
                $t['ref'], Labels::get('kind', $t['kind']), fmt_dt($t['created_at']), $t['title'], $t['category'], $t['priority'],
                Labels::get('ticket_status', $t['status']), $t['requester'], $t['district'], $t['location'], $t['department'], $t['unit'],
                $t['assignee'], $t['resolver'], $t['resolved_at'] ? fmt_dt($t['resolved_at']) : '', self::hours($t['created_at'], $t['resolved_at']),
                $met, $t['resolution'], $t['root_cause'], $t['satisfaction'],
            ];
        }
        return ['columns' => ['Ref', 'Type', 'Logged', 'Title', 'Category', 'Priority', 'Status', 'Requester', 'District', 'Office', 'Department', 'ICT unit',
            'Assigned to', 'Solved by', 'Resolved', 'Hours to resolve', 'Within SLA', 'What was done', 'Root cause', 'Rating'], 'rows' => $out, 'long' => [17, 18]];
    }

    private static function byDistrict(string $from, string $to, array $f, array $access): array
    {
        [$r, $params] = self::restrict($access, 't.assigned_unit_id', 't.district_id');
        $where = [$r, 't.created_at BETWEEN ? AND ?'];
        array_push($params, $from, $to);
        self::ticketFilters(['kind' => $f['kind'] ?? ''], $where, $params);
        $rows = Database::all(
            "SELECT COALESCE(d.name, 'Not specified') AS district, COALESCE(d.state, '') AS state, COUNT(*) AS total,
                    SUM(t.kind = 'incident') AS issues, SUM(t.kind = 'service_request') AS requests,
                    SUM(t.status IN ('new','assigned','in_progress','pending_user')) AS open_now,
                    SUM(t.status IN ('resolved','closed')) AS solved,
                    SUM(t.status IN ('new','assigned','in_progress','pending_user') AND t.resolve_due_at < NOW()) AS overdue,
                    AVG(CASE WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at) END) / 60 AS avg_h,
                    SUM(t.resolved_at IS NOT NULL AND t.resolved_at <= t.resolve_due_at) AS met,
                    SUM(t.resolved_at IS NOT NULL) AS resolved_n
               FROM tickets t LEFT JOIN districts d ON d.id = t.district_id
              WHERE " . implode(' AND ', $where) . ' GROUP BY d.id ORDER BY total DESC',
            $params
        );
        $out = [];
        $chart = [];
        foreach ($rows as $x) {
            $out[] = [$x['district'], $x['state'], (int) $x['total'], (int) $x['issues'], (int) $x['requests'], (int) $x['open_now'], (int) $x['solved'], (int) $x['overdue'],
                $x['avg_h'] !== null ? round((float) $x['avg_h'], 1) : '', self::pct((int) $x['met'], (int) $x['resolved_n'])];
            $chart[] = [$x['district'], (int) $x['total']];
        }
        return ['columns' => ['District', 'State', 'Tickets', 'Issues', 'Requests', 'Open now', 'Resolved', 'Overdue open', 'Avg hours to resolve', 'Within SLA'],
            'rows' => $out, 'chart' => array_slice($chart, 0, 20), 'chartTitle' => 'Tickets by district'];
    }

    private static function sla(string $from, string $to, array $f, array $access): array
    {
        [$r, $params] = self::restrict($access, 't.assigned_unit_id', 't.district_id');
        $where = [$r, 't.created_at BETWEEN ? AND ?'];
        array_push($params, $from, $to);
        self::ticketFilters(['kind' => $f['kind'] ?? '', 'unit_id' => $f['unit_id'] ?? ''], $where, $params);
        $rows = Database::all(
            "SELECT t.priority, s.response_hours, s.resolve_hours, COUNT(*) AS total,
                    SUM(t.resolved_at IS NOT NULL) AS resolved_n,
                    SUM(t.resolved_at IS NOT NULL AND t.resolved_at <= t.resolve_due_at) AS met,
                    SUM(t.first_response_at IS NOT NULL AND t.first_response_at <= t.response_due_at) AS resp_met,
                    AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.first_response_at)) / 60 AS avg_resp,
                    AVG(CASE WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at) END) / 60 AS avg_res,
                    SUM(t.status IN ('new','assigned','in_progress','pending_user') AND t.resolve_due_at < NOW()) AS overdue
               FROM tickets t LEFT JOIN sla_policies s ON s.priority = t.priority
              WHERE " . implode(' AND ', $where) . ' GROUP BY t.priority, s.response_hours, s.resolve_hours ORDER BY t.priority',
            $params
        );
        $out = [];
        $chart = [];
        foreach ($rows as $x) {
            $out[] = [Labels::get('priority', $x['priority']), (float) $x['response_hours'] . ' h / ' . (float) $x['resolve_hours'] . ' h', (int) $x['total'], (int) $x['resolved_n'],
                (int) $x['met'], self::pct((int) $x['met'], (int) $x['resolved_n']), self::pct((int) $x['resp_met'], (int) $x['total']),
                $x['avg_resp'] !== null ? round((float) $x['avg_resp'], 1) : '', $x['avg_res'] !== null ? round((float) $x['avg_res'], 1) : '', (int) $x['overdue']];
            $chart[] = [Labels::get('priority', $x['priority']), (int) $x['resolved_n'] ? round((int) $x['met'] * 100 / (int) $x['resolved_n']) : 0];
        }
        return ['columns' => ['Priority', 'Target (respond / resolve)', 'Tickets', 'Resolved', 'Resolved in time', 'Resolution SLA met', 'Response SLA met', 'Avg hours to respond', 'Avg hours to resolve', 'Open past target'],
            'rows' => $out, 'chart' => $chart, 'chartTitle' => 'Resolution SLA met (%)', 'chartTone' => 'good'];
    }

    private static function technicians(string $from, string $to, array $f, array $access): array
    {
        [$r, $params] = self::restrict($access, 'u.unit_id', null);
        $where = [$r, 'u.is_active = 1', 'u.unit_id IS NOT NULL'];
        if (!empty($f['unit_id'])) {
            $where[] = 'u.unit_id = ?';
            $params[] = $f['unit_id'];
        }
        $rows = Database::all(
            "SELECT u.full_name, un.name AS unit,
                    (SELECT COUNT(*) FROM tickets t WHERE t.assigned_to = u.id AND t.created_at BETWEEN ? AND ?) AS assigned_n,
                    (SELECT COUNT(*) FROM tickets t WHERE t.resolved_by = u.id AND t.resolved_at BETWEEN ? AND ?) AS resolved_n,
                    (SELECT COUNT(*) FROM tickets t WHERE t.assigned_to = u.id AND t.status IN ('new','assigned','in_progress','pending_user')) AS open_n,
                    (SELECT COUNT(*) FROM tickets t WHERE t.assigned_to = u.id AND t.status IN ('new','assigned','in_progress','pending_user') AND t.resolve_due_at < NOW()) AS overdue_n,
                    (SELECT AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at)) / 60 FROM tickets t WHERE t.resolved_by = u.id AND t.resolved_at BETWEEN ? AND ?) AS avg_h,
                    (SELECT AVG(t.satisfaction) FROM tickets t WHERE t.resolved_by = u.id AND t.satisfaction IS NOT NULL AND t.resolved_at BETWEEN ? AND ?) AS rating,
                    (SELECT COUNT(*) FROM changes c WHERE c.implementer_id = u.id AND c.actual_start BETWEEN ? AND ?) AS changes_n
               FROM users u JOIN units un ON un.id = u.unit_id
              WHERE " . implode(' AND ', $where) . ' ORDER BY resolved_n DESC, u.full_name',
            array_merge([$from, $to, $from, $to, $from, $to, $from, $to, $from, $to], $params)
        );
        $out = [];
        $chart = [];
        foreach ($rows as $x) {
            $out[] = [$x['full_name'], $x['unit'], (int) $x['assigned_n'], (int) $x['resolved_n'], (int) $x['open_n'], (int) $x['overdue_n'],
                $x['avg_h'] !== null ? round((float) $x['avg_h'], 1) : '', $x['rating'] !== null ? round((float) $x['rating'], 1) : '', (int) $x['changes_n']];
            if ((int) $x['resolved_n'] > 0) {
                $chart[] = [$x['full_name'], (int) $x['resolved_n']];
            }
        }
        return ['columns' => ['Technician', 'Unit', 'Assigned', 'Resolved', 'Open now', 'Overdue open', 'Avg hours to resolve', 'Avg rating', 'Changes done'],
            'rows' => $out, 'chart' => array_slice($chart, 0, 15), 'chartTitle' => 'Tickets resolved'];
    }

    private static function requestsByDepartment(string $from, string $to, array $f, array $access): array
    {
        [$r, $params] = self::restrict($access, 't.assigned_unit_id', 't.district_id');
        $where = [$r, "t.kind = 'service_request'", 't.created_at BETWEEN ? AND ?'];
        array_push($params, $from, $to);
        if (!empty($f['department_id'])) {
            $where[] = 't.department_id = ?';
            $params[] = $f['department_id'];
        }
        $rows = Database::all(
            "SELECT COALESCE(dep.name, 'Not specified') AS department, c.name AS category, COUNT(*) AS total,
                    SUM(t.status IN ('new','assigned','in_progress','pending_user')) AS open_n,
                    SUM(t.status IN ('resolved','closed')) AS done_n,
                    SUM(t.status IN ('rejected','cancelled')) AS dropped_n,
                    AVG(CASE WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at) END) / 60 AS avg_h
               FROM tickets t LEFT JOIN departments dep ON dep.id = t.department_id LEFT JOIN categories c ON c.id = t.category_id
              WHERE " . implode(' AND ', $where) . ' GROUP BY dep.id, c.id ORDER BY department, total DESC',
            $params
        );
        $out = [];
        $byDep = [];
        foreach ($rows as $x) {
            $out[] = [$x['department'], $x['category'], (int) $x['total'], (int) $x['open_n'], (int) $x['done_n'], (int) $x['dropped_n'], $x['avg_h'] !== null ? round((float) $x['avg_h'], 1) : ''];
            $byDep[$x['department']] = ($byDep[$x['department']] ?? 0) + (int) $x['total'];
        }
        arsort($byDep);
        $chart = [];
        foreach ($byDep as $k => $v) {
            $chart[] = [$k, $v];
        }
        return ['columns' => ['Department', 'Request type', 'Requests', 'Open', 'Completed', 'Rejected / cancelled', 'Avg hours to complete'], 'rows' => $out, 'chart' => $chart, 'chartTitle' => 'Requests by department'];
    }

    private static function changeRegister(string $from, string $to, array $f, array $access, bool $exceptions): array
    {
        [$r, $params] = self::restrict($access, 'c.unit_id', null);
        $where = [$r, 'COALESCE(c.actual_start, c.planned_start, c.created_at) BETWEEN ? AND ?', "c.status <> 'cancelled'"];
        array_push($params, $from, $to);
        if ($exceptions) {
            $where[] = "(c.category = 'emergency' OR c.result IN ('rolled_back','failed','successful_with_issues'))";
        }
        foreach (['area' => 'c.area', 'change_status' => 'c.status', 'unit_id' => 'c.unit_id'] as $k => $col) {
            if (!empty($f[$k])) {
                $where[] = "{$col} = ?";
                $params[] = $f[$k];
            }
        }
        $rows = Database::all(
            'SELECT c.*, un.name AS unit, iu.full_name AS implementer, au.full_name AS approver, vu.full_name AS verifier
               FROM changes c LEFT JOIN units un ON un.id = c.unit_id LEFT JOIN users iu ON iu.id = c.implementer_id
          LEFT JOIN users au ON au.id = c.approver_id LEFT JOIN users vu ON vu.id = c.verified_by
              WHERE ' . implode(' AND ', $where) . ' ORDER BY COALESCE(c.actual_start, c.planned_start, c.created_at) DESC LIMIT 50000',
            $params
        );
        $out = [];
        foreach ($rows as $c) {
            $out[] = [$c['ref'], fmt_date($c['actual_start'] ?: $c['planned_start'] ?: $c['created_at']), $c['actual_start'] ? fmt_time($c['actual_start']) : '', $c['actual_end'] ? fmt_time($c['actual_end']) : '',
                Labels::get('area', $c['area']), Labels::get('change_category', $c['category']), $c['change_type'], $c['system_asset'], $c['changed_from'], $c['changed_to'], $c['reason'],
                $c['unit'], $c['implementer'], $c['approver'] ?: ($c['verbal_approval'] ?: ($c['category'] === 'standard' ? 'Pre-approved' : '')),
                $c['notice_sent_at'] ? fmt_dt($c['notice_sent_at']) : '', $c['result'] ? Labels::get('result', $c['result']) : '', Labels::get('change_status', $c['status']), $c['verifier']];
        }
        return ['columns' => ['Ref', 'Date', 'Start (EAT)', 'End (EAT)', 'Area', 'Category', 'Type', 'System / asset', 'Changed from', 'Changed to', 'Reason',
            'Unit', 'Implementer', 'Approved by', 'Notice sent', 'Result', 'Status', 'Verified by'], 'rows' => $out, 'long' => [8, 9, 10]];
    }

    private static function changeSummary(string $from, string $to, array $f, array $access): array
    {
        [$r, $params] = self::restrict($access, 'c.unit_id', null);
        $where = [$r, 'COALESCE(c.actual_start, c.planned_start, c.created_at) BETWEEN ? AND ?', "c.status <> 'cancelled'"];
        array_push($params, $from, $to);
        if (!empty($f['unit_id'])) {
            $where[] = 'c.unit_id = ?';
            $params[] = $f['unit_id'];
        }
        $rows = Database::all(
            "SELECT c.area, COUNT(*) AS total,
                    SUM(c.category='standard') s, SUM(c.category='normal') n, SUM(c.category='major') m, SUM(c.category='emergency') e,
                    SUM(c.result='successful') ok, SUM(c.result='successful_with_issues') wi, SUM(c.result='rolled_back') rb, SUM(c.result='failed') fl,
                    SUM(c.status='verified') ver, SUM(c.status='completed') awaiting
               FROM changes c WHERE " . implode(' AND ', $where) . ' GROUP BY c.area ORDER BY total DESC',
            $params
        );
        $out = [];
        $chart = [];
        foreach ($rows as $x) {
            $out[] = [Labels::get('area', $x['area']), (int) $x['total'], (int) $x['s'], (int) $x['n'], (int) $x['m'], (int) $x['e'], (int) $x['ok'], (int) $x['wi'], (int) $x['rb'], (int) $x['fl'], (int) $x['ver'], (int) $x['awaiting']];
            $chart[] = [Labels::get('area', $x['area']), (int) $x['total']];
        }
        return ['columns' => ['Area', 'Changes', 'Standard', 'Normal', 'Major', 'Emergency', 'Successful', 'With issues', 'Rolled back', 'Failed', 'Verified', 'Awaiting verification'],
            'rows' => $out, 'chart' => $chart, 'chartTitle' => 'Changes by area', 'chartTone' => 'accent'];
    }

    /** Working days between two dates (inclusive), not after today. */
    public static function workingDays(string $from, string $to): array
    {
        $days = [];
        $end = min($to, today());
        for ($d = $from; $d <= $end; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            if (DailyRepository::isWorkingDay($d)) {
                $days[] = $d;
            }
            if (count($days) > 400) {
                break;
            }
        }
        return $days;
    }

    private static function dailyCompliance(array $f, array $access): array
    {
        $workDays = self::workingDays($f['from'], $f['to']);
        $n = count($workDays);
        [$r, $params] = self::restrict($access, 'u.unit_id', null);
        $where = [$r, 'u.is_active = 1', "u.id IN (SELECT ur.user_id FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.code = 'daily.submit')"];
        if (!empty($f['unit_id'])) {
            $where[] = 'u.unit_id = ?';
            $params[] = $f['unit_id'];
        }
        $in = $n ? Database::placeholders($workDays) : "''";
        $rows = Database::all(
            "SELECT u.full_name, un.name AS unit,
                    (SELECT COUNT(*) FROM daily_reports d WHERE d.user_id = u.id AND d.report_date IN ({$in}) AND d.plan_submitted_at IS NOT NULL) AS plans,
                    (SELECT COUNT(*) FROM daily_reports d WHERE d.user_id = u.id AND d.report_date IN ({$in}) AND d.report_submitted_at IS NOT NULL) AS reports,
                    (SELECT COUNT(*) FROM daily_reports d WHERE d.user_id = u.id AND d.report_date BETWEEN ? AND ? AND d.status = 'reviewed') AS reviewed,
                    (SELECT COUNT(*) FROM daily_reports d WHERE d.user_id = u.id AND d.report_date BETWEEN ? AND ? AND d.status = 'returned') AS returned_n,
                    (SELECT COALESCE(SUM(i.hours),0) FROM daily_items i JOIN daily_reports d ON d.id = i.daily_report_id WHERE d.user_id = u.id AND d.report_date BETWEEN ? AND ?) AS hours,
                    (SELECT COUNT(*) FROM daily_items i JOIN daily_reports d ON d.id = i.daily_report_id WHERE d.user_id = u.id AND d.report_date BETWEEN ? AND ? AND i.is_urgent = 1) AS urgent
               FROM users u LEFT JOIN units un ON un.id = u.unit_id
              WHERE " . implode(' AND ', $where) . ' ORDER BY un.name, u.full_name',
            array_merge($workDays, $workDays, [$f['from'], $f['to'], $f['from'], $f['to'], $f['from'], $f['to'], $f['from'], $f['to']], $params)
        );
        $out = [];
        $chart = [];
        foreach ($rows as $x) {
            $out[] = [$x['full_name'], $x['unit'], $n, (int) $x['plans'], (int) $x['reports'], self::pct((int) $x['plans'], $n), self::pct((int) $x['reports'], $n), (int) $x['reviewed'], (int) $x['returned_n'], round((float) $x['hours'], 1), (int) $x['urgent']];
            $chart[] = [$x['full_name'], $n ? round((int) $x['reports'] * 100 / $n) : 0];
        }
        return ['columns' => ['Staff', 'Unit', 'Working days', 'Plans sent', 'Reports sent', 'Plan rate', 'Report rate', 'Reviewed', 'Returned', 'Hours recorded', 'Urgent items'],
            'rows' => $out, 'chart' => array_slice($chart, 0, 25), 'chartTitle' => 'End-of-day report rate (%)', 'chartTone' => 'good'];
    }

    private static function dailyLog(array $f, array $access): array
    {
        [$r, $params] = self::restrict($access, 'u.unit_id', null);
        $where = [$r, 'd.report_date BETWEEN ? AND ?'];
        array_push($params, $f['from'], $f['to']);
        if (!empty($f['unit_id'])) {
            $where[] = 'u.unit_id = ?';
            $params[] = $f['unit_id'];
        }
        $rows = Database::all(
            'SELECT d.report_date, u.full_name, un.name AS unit, i.*
               FROM daily_items i JOIN daily_reports d ON d.id = i.daily_report_id JOIN users u ON u.id = d.user_id LEFT JOIN units un ON un.id = u.unit_id
              WHERE ' . implode(' AND ', $where) . ' ORDER BY d.report_date DESC, u.full_name, i.sort_order LIMIT 50000',
            $params
        );
        $out = [];
        foreach ($rows as $x) {
            $out[] = [fmt_date($x['report_date']), $x['full_name'], $x['unit'], $x['description'], Labels::get('activity_type', $x['activity_type']), $x['link_ref'],
                $x['is_planned'] ? 'Planned' : 'Unplanned', $x['is_urgent'] ? 'Yes' : '', Labels::get('item_status', $x['status']), $x['hours'] !== null ? (float) $x['hours'] : '', $x['outcome']];
        }
        return ['columns' => ['Date', 'Staff', 'Unit', 'Activity', 'Type', 'Ref', 'Planned?', 'Urgent', 'Status', 'Hours', 'Outcome'], 'rows' => $out, 'long' => [3, 10]];
    }

    private static function tasksByUnit(string $from, string $to, array $f, array $access): array
    {
        [$r, $params] = self::restrict($access, 'k.unit_id', null);
        $where = [$r];
        if (!empty($f['unit_id'])) {
            $where[] = 'k.unit_id = ?';
            $params[] = $f['unit_id'];
        }
        $rows = Database::all(
            "SELECT COALESCE(un.name, 'No unit') AS unit, COALESCE(u.full_name, 'Unassigned') AS person,
                    SUM(k.status='todo') todo, SUM(k.status='in_progress') prog, SUM(k.status='blocked') blocked,
                    SUM(k.status='done' AND k.completed_at BETWEEN ? AND ?) done_n,
                    SUM(k.status IN ('todo','in_progress','blocked') AND k.due_date < CURDATE()) overdue
               FROM tasks k LEFT JOIN units un ON un.id = k.unit_id LEFT JOIN users u ON u.id = k.assigned_to
              WHERE " . implode(' AND ', $where) . ' GROUP BY un.id, u.id ORDER BY unit, person',
            array_merge([$from, $to], $params)
        );
        $out = [];
        foreach ($rows as $x) {
            $out[] = [$x['unit'], $x['person'], (int) $x['todo'], (int) $x['prog'], (int) $x['blocked'], (int) $x['done_n'], (int) $x['overdue']];
        }
        return ['columns' => ['Unit', 'Person', 'To do', 'In progress', 'Blocked', 'Done in period', 'Overdue'], 'rows' => $out];
    }

    private static function audit(string $from, string $to, array $access): array
    {
        if (!$access['all']) {
            return ['columns' => ['Note'], 'rows' => [['The audit trail is only available with unrestricted access.']]];
        }
        $rows = Database::all(
            'SELECT a.*, u.full_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.created_at BETWEEN ? AND ? ORDER BY a.id DESC LIMIT 50000',
            [$from, $to]
        );
        $out = [];
        foreach ($rows as $x) {
            $out[] = [fmt_dt($x['created_at']), $x['full_name'] ?? '—', $x['action'], $x['entity_type'], $x['entity_id'], $x['details'], $x['ip_address']];
        }
        return ['columns' => ['Time', 'User', 'Action', 'Record type', 'Record ID', 'Details', 'IP address'], 'rows' => $out, 'long' => [5]];
    }
}
