<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Gate;
use App\Repositories\DailyRepository;
use App\Repositories\Reports;
use App\Repositories\SprintRepository;

final class DashboardController extends Controller
{
    public function home(): void
    {
        if (!Gate::can('dashboard.personal')) {
            redirect(Gate::can('dashboard.executive') ? '/executive' : (Gate::can('reports.view') ? '/reports' : '/password'));
        }
        $u = auth_user();
        $me = (int) $u['id'];
        $data = ['title' => 'My dashboard', 'u' => $u];

        if (Gate::can('tickets.create')) {
            $data['myRequests'] = Database::all(
                "SELECT t.id, t.ref, t.title, t.status, t.priority, t.created_at FROM tickets t
                  WHERE (t.requester_id = ? OR t.created_by = ?) AND t.status IN ('new','assigned','in_progress','pending_user','resolved')
                  ORDER BY t.status = 'resolved' DESC, t.status = 'pending_user' DESC, t.created_at DESC LIMIT 6",
                [$me, $me]
            );
        }
        if (Gate::can('tickets.work')) {
            $data['assigned'] = Database::all(
                "SELECT t.id, t.ref, t.title, t.status, t.priority, t.resolve_due_at, d.name AS district FROM tickets t
                   LEFT JOIN districts d ON d.id = t.district_id
                  WHERE t.assigned_to = ? AND t.status IN ('new','assigned','in_progress','pending_user')
                  ORDER BY t.priority, t.resolve_due_at LIMIT 10",
                [$me]
            );
        }
        if (Gate::can('tickets.assign')) {
            [$scope, $p] = Gate::hasScope('tickets.assign', 'all') ? ['1 = 1', []] : ['t.assigned_unit_id = ?', [(int) $u['unit_id']]];
            $data['queue'] = (int) Database::value("SELECT COUNT(*) FROM tickets t WHERE t.assigned_to IS NULL AND t.status IN ('new','assigned','in_progress','pending_user') AND {$scope}", $p);
            $data['overdueTickets'] = (int) Database::value("SELECT COUNT(*) FROM tickets t WHERE t.status IN ('new','assigned','in_progress','pending_user') AND t.resolve_due_at < NOW() AND {$scope}", $p);
            $data['urgentOpen'] = (int) Database::value("SELECT COUNT(*) FROM tickets t WHERE t.priority = 'P1' AND t.status IN ('new','assigned','in_progress','pending_user') AND {$scope}", $p);
        }
        if (Gate::can('tasks.view')) {
            $data['tasks'] = Database::all(
                "SELECT id, ref, title, status, priority, due_date FROM tasks WHERE assigned_to = ? AND status IN ('todo','in_progress','blocked')
                  ORDER BY due_date IS NULL, due_date, priority LIMIT 8",
                [$me]
            );
        }
        if (Gate::can('daily.submit')) {
            $data['today'] = DailyRepository::forUser($me, today());
            $data['workingDay'] = DailyRepository::isWorkingDay(today());
        }
        if (Gate::can('daily.review')) {
            [$scope, $p] = Gate::hasScope('daily.review', 'all') ? ['1 = 1', []] : ['u.unit_id = ?', [(int) $u['unit_id']]];
            $p[] = $me;
            $data['dailyToReview'] = (int) Database::value("SELECT COUNT(*) FROM daily_reports d JOIN users u ON u.id = d.user_id WHERE d.status = 'submitted' AND {$scope} AND d.user_id <> ?", $p);
        }
        if (Gate::can('changes.approve')) {
            $data['toApprove'] = (int) Database::value("SELECT COUNT(*) FROM changes WHERE status = 'submitted' AND created_by <> ? AND COALESCE(implementer_id, 0) <> ?", [$me, $me]);
        }
        if (Gate::can('changes.verify')) {
            $data['toVerify'] = (int) Database::value("SELECT COUNT(*) FROM changes WHERE status = 'completed' AND created_by <> ? AND COALESCE(implementer_id, 0) <> ?", [$me, $me]);
        }
        if (Gate::can('changes.create')) {
            $data['myChanges'] = Database::all(
                "SELECT id, ref, title, status, category, planned_start FROM changes
                  WHERE (created_by = ? OR implementer_id = ?) AND status IN ('draft','submitted','approved','rejected','returned')
                  ORDER BY FIELD(status,'returned','rejected','approved','submitted','draft'), planned_start LIMIT 8",
                [$me, $me]
            );
        }
        $data['notifications'] = Database::all('SELECT * FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY id DESC LIMIT 6', [$me]);
        $this->view('dashboard/home', $data);
    }

    public function executive(): void
    {
        $this->authorize('dashboard.executive');
        $periods = ['7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'quarter' => 'This quarter', 'year' => 'This year'];
        $period = query('period', 'month');
        if (!isset($periods[$period])) {
            $period = 'month';
        }
        $from = match ($period) {
            '7d'      => date('Y-m-d', strtotime('-6 days')),
            '30d'     => date('Y-m-d', strtotime('-29 days')),
            'quarter' => date('Y') . '-' . str_pad((string) (intdiv((int) date('n') - 1, 3) * 3 + 1), 2, '0', STR_PAD_LEFT) . '-01',
            'year'    => date('Y-01-01'),
            default   => date('Y-m-01'),
        };
        $to = today();
        $f = $from . ' 00:00:00';
        $t = $to . ' 23:59:59';
        $open = "('new','assigned','in_progress','pending_user')";

        $k = Database::one(
            "SELECT
               (SELECT COUNT(*) FROM tickets WHERE status IN {$open}) AS open_now,
               (SELECT COUNT(*) FROM tickets WHERE status IN {$open} AND priority = 'P1') AS urgent_open,
               (SELECT COUNT(*) FROM tickets WHERE status IN {$open} AND resolve_due_at < NOW()) AS overdue,
               (SELECT COUNT(*) FROM tickets WHERE created_at BETWEEN ? AND ?) AS created,
               (SELECT COUNT(*) FROM tickets WHERE resolved_at BETWEEN ? AND ?) AS resolved,
               (SELECT SUM(resolved_at <= resolve_due_at) FROM tickets WHERE resolved_at BETWEEN ? AND ?) AS met,
               (SELECT AVG(TIMESTAMPDIFF(MINUTE, created_at, resolved_at)) / 60 FROM tickets WHERE resolved_at BETWEEN ? AND ?) AS avg_hours,
               (SELECT AVG(satisfaction) FROM tickets WHERE satisfaction IS NOT NULL AND resolved_at BETWEEN ? AND ?) AS rating,
               (SELECT COUNT(*) FROM tickets WHERE kind = 'service_request' AND created_at BETWEEN ? AND ?) AS requests,
               (SELECT COUNT(*) FROM changes WHERE status <> 'cancelled' AND COALESCE(actual_start, planned_start, created_at) BETWEEN ? AND ?) AS changes_n,
               (SELECT COUNT(*) FROM changes WHERE category = 'emergency' AND COALESCE(actual_start, created_at) BETWEEN ? AND ?) AS emergency,
               (SELECT COUNT(*) FROM changes WHERE result IN ('rolled_back','failed') AND actual_start BETWEEN ? AND ?) AS failed,
               (SELECT COUNT(*) FROM changes WHERE status = 'submitted') AS pending_approval,
               (SELECT COUNT(*) FROM changes WHERE status = 'completed') AS pending_verify,
               (SELECT COUNT(*) FROM tasks WHERE status IN ('todo','in_progress','blocked')) AS tasks_open,
               (SELECT COUNT(*) FROM tasks WHERE status IN ('todo','in_progress','blocked') AND due_date < CURDATE()) AS tasks_overdue,
               (SELECT COUNT(*) FROM tasks WHERE status = 'done' AND completed_at BETWEEN ? AND ?) AS tasks_done",
            [$f, $t, $f, $t, $f, $t, $f, $t, $f, $t, $f, $t, $f, $t, $f, $t, $f, $t, $f, $t]
        );

        $byDistrict = Database::all(
            "SELECT COALESCE(d.name, 'Not specified') AS name, COUNT(*) AS n FROM tickets t LEFT JOIN districts d ON d.id = t.district_id
              WHERE t.created_at BETWEEN ? AND ? GROUP BY d.id ORDER BY n DESC LIMIT 12",
            [$f, $t]
        );
        $byCategory = Database::all(
            'SELECT c.name, COUNT(*) AS n FROM tickets t JOIN categories c ON c.id = t.category_id WHERE t.created_at BETWEEN ? AND ? GROUP BY c.id ORDER BY n DESC LIMIT 10',
            [$f, $t]
        );
        $openByUnit = Database::all(
            "SELECT COALESCE(u.name, 'No unit') AS name, COUNT(*) AS n FROM tickets t LEFT JOIN units u ON u.id = t.assigned_unit_id
              WHERE t.status IN {$open} GROUP BY u.id ORDER BY n DESC",
        );
        $byDepartment = Database::all(
            "SELECT COALESCE(dep.name, 'Not specified') AS name, COUNT(*) AS n FROM tickets t LEFT JOIN departments dep ON dep.id = t.department_id
              WHERE t.kind = 'service_request' AND t.created_at BETWEEN ? AND ? GROUP BY dep.id ORDER BY n DESC LIMIT 10",
            [$f, $t]
        );
        $changesByArea = Database::all(
            "SELECT area, COUNT(*) AS n FROM changes WHERE status <> 'cancelled' AND COALESCE(actual_start, planned_start, created_at) BETWEEN ? AND ? GROUP BY area ORDER BY n DESC",
            [$f, $t]
        );
        $topSolvers = Database::all(
            'SELECT u.full_name AS name, COUNT(*) AS n FROM tickets t JOIN users u ON u.id = t.resolved_by WHERE t.resolved_at BETWEEN ? AND ? GROUP BY u.id ORDER BY n DESC LIMIT 8',
            [$f, $t]
        );

        // 30-day trend: tickets logged vs resolved per day
        $trendFrom = date('Y-m-d', strtotime('-29 days'));
        $trend = [];
        for ($d = $trendFrom; $d <= $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            $trend[$d] = [0, 0];
        }
        foreach (Database::all('SELECT DATE(created_at) d, COUNT(*) n FROM tickets WHERE created_at >= ? GROUP BY DATE(created_at)', [$trendFrom]) as $r) {
            if (isset($trend[$r['d']])) {
                $trend[$r['d']][0] = (int) $r['n'];
            }
        }
        foreach (Database::all('SELECT DATE(resolved_at) d, COUNT(*) n FROM tickets WHERE resolved_at >= ? GROUP BY DATE(resolved_at)', [$trendFrom]) as $r) {
            if (isset($trend[$r['d']])) {
                $trend[$r['d']][1] = (int) $r['n'];
            }
        }

        // Daily report compliance over the last 5 working days
        $days = array_slice(Reports::workingDays(date('Y-m-d', strtotime('-14 days')), today()), -5);
        $staff = (int) Database::value(
            "SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN role_permissions rp ON rp.role_id = ur.role_id
               JOIN permissions p ON p.id = rp.permission_id WHERE u.is_active = 1 AND p.code = 'daily.submit'"
        );
        $compliance = [];
        foreach ($days as $d) {
            $r = Database::one('SELECT SUM(plan_submitted_at IS NOT NULL) p, SUM(report_submitted_at IS NOT NULL) r FROM daily_reports WHERE report_date = ?', [$d]);
            $compliance[$d] = ['plans' => (int) $r['p'], 'reports' => (int) $r['r']];
        }

        $urgent = Database::all(
            "SELECT t.id, t.ref, t.title, t.status, t.created_at, d.name AS district, u.full_name AS assignee FROM tickets t
               LEFT JOIN districts d ON d.id = t.district_id LEFT JOIN users u ON u.id = t.assigned_to
              WHERE t.priority = 'P1' AND (t.status IN {$open} OR t.created_at BETWEEN ? AND ?) ORDER BY t.status IN {$open} DESC, t.created_at DESC LIMIT 8",
            [$f, $t]
        );
        $exceptions = Database::all(
            "SELECT id, ref, title, area, category, result, status, actual_start FROM changes
              WHERE (category = 'emergency' OR result IN ('rolled_back','failed')) AND COALESCE(actual_start, created_at) BETWEEN ? AND ?
              ORDER BY COALESCE(actual_start, created_at) DESC LIMIT 8",
            [$f, $t]
        );

        // Live Support Tickets tracker for Registrar General (with time taken & latest comments)
        $ticketTab = query('tview', 'all');
        if (!in_array($ticketTab, ['all', 'solved', 'open', 'overdue'], true)) {
            $ticketTab = 'all';
        }
        $tWhere = match ($ticketTab) {
            'solved'  => "t.status IN ('resolved','closed')",
            'open'    => "t.status IN {$open}",
            'overdue' => "t.status IN {$open} AND t.resolve_due_at < NOW()",
            default   => '1 = 1',
        };
        $recentTickets = Database::all(
            "SELECT t.id, t.ref, t.title, t.status, t.priority, t.created_at, t.resolved_at, t.resolve_due_at,
                    d.name AS district, au.full_name AS assignee, rv.full_name AS resolver, un.name AS unit_name,
                    (SELECT COUNT(*) FROM comments cm WHERE cm.entity_type = 'ticket' AND cm.entity_id = t.id) AS comment_count,
                    (SELECT cm.body FROM comments cm WHERE cm.entity_type = 'ticket' AND cm.entity_id = t.id ORDER BY cm.id DESC LIMIT 1) AS latest_comment,
                    (SELECT u2.full_name FROM comments cm JOIN users u2 ON u2.id = cm.user_id WHERE cm.entity_type = 'ticket' AND cm.entity_id = t.id ORDER BY cm.id DESC LIMIT 1) AS latest_comment_by
               FROM tickets t
          LEFT JOIN districts d ON d.id = t.district_id
          LEFT JOIN users au ON au.id = t.assigned_to
          LEFT JOIN users rv ON rv.id = t.resolved_by
          LEFT JOIN units un ON un.id = t.assigned_unit_id
              WHERE {$tWhere}
           ORDER BY COALESCE(t.resolved_at, t.updated_at, t.created_at) DESC
              LIMIT 15"
        );

        // Active Sprint & ICT Task Tracker for Registrar General
        $activeSprint = SprintRepository::active();
        $sprintDaysLeft = SprintRepository::daysRemaining($activeSprint);
        $sprintTasks = $activeSprint
            ? SprintRepository::tasksForSprint((int) $activeSprint['id'])
            : Database::all(
                "SELECT k.*, un.name AS unit_name, au.full_name AS assignee_name, t.ref AS ticket_ref,
                        (SELECT COUNT(*) FROM comments cm WHERE cm.entity_type = 'task' AND cm.entity_id = k.id) AS comment_count,
                        (SELECT cm.body FROM comments cm WHERE cm.entity_type = 'task' AND cm.entity_id = k.id ORDER BY cm.id DESC LIMIT 1) AS latest_comment,
                        (SELECT u2.full_name FROM comments cm JOIN users u2 ON u2.id = cm.user_id WHERE cm.entity_type = 'task' AND cm.entity_id = k.id ORDER BY cm.id DESC LIMIT 1) AS latest_comment_by
                   FROM tasks k
              LEFT JOIN units un ON un.id = k.unit_id
              LEFT JOIN users au ON au.id = k.assigned_to
              LEFT JOIN tickets t ON t.id = k.ticket_id
                  WHERE k.status IN ('todo','in_progress','blocked','done')
               ORDER BY FIELD(k.status,'blocked','in_progress','todo','done'), k.due_date IS NULL, k.due_date
                  LIMIT 15"
            );

        // Per-officer ICT workload (sprint tasks + ticket solve performance)
        $teamPerf = Database::all(
            "SELECT u.id, u.full_name, un.name AS unit_name,
                    (SELECT COUNT(*) FROM tasks k WHERE k.assigned_to = u.id AND k.status IN ('todo','in_progress','blocked')" . ($activeSprint ? ' AND k.sprint_id = ' . (int) $activeSprint['id'] : '') . ") AS active_tasks,
                    (SELECT COUNT(*) FROM tasks k WHERE k.assigned_to = u.id AND k.status = 'blocked'" . ($activeSprint ? ' AND k.sprint_id = ' . (int) $activeSprint['id'] : '') . ") AS blocked_tasks,
                    (SELECT COUNT(*) FROM tasks k WHERE k.assigned_to = u.id AND k.status = 'done'" . ($activeSprint ? ' AND k.sprint_id = ' . (int) $activeSprint['id'] : '') . ") AS done_tasks,
                    (SELECT COUNT(*) FROM tickets t WHERE t.assigned_to = u.id AND t.status IN {$open}) AS open_tickets,
                    (SELECT COUNT(*) FROM tickets t WHERE t.resolved_by = u.id AND t.resolved_at BETWEEN ? AND ?) AS solved_tickets,
                    (SELECT AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at)) / 60 FROM tickets t WHERE t.resolved_by = u.id AND t.resolved_at BETWEEN ? AND ?) AS avg_solve_hours
               FROM users u
          LEFT JOIN units un ON un.id = u.unit_id
               JOIN departments dep ON dep.id = u.department_id
              WHERE u.is_active = 1 AND dep.is_ict = 1
           ORDER BY solved_tickets DESC, active_tasks DESC, u.full_name",
            [$f, $t, $f, $t]
        );

        $this->view('dashboard/executive', compact(
            'periods', 'period', 'from', 'to', 'k', 'byDistrict', 'byCategory', 'openByUnit', 'byDepartment',
            'changesByArea', 'topSolvers', 'trend', 'compliance', 'staff', 'urgent', 'exceptions',
            'ticketTab', 'recentTickets', 'activeSprint', 'sprintDaysLeft', 'sprintTasks', 'teamPerf'
        ) + ['title' => 'Executive dashboard']);
    }
}
