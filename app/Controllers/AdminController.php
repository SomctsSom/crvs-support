<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Labels;
use App\Core\Paginator;
use App\Repositories\Lookups;

final class AdminController extends Controller
{
    // ---------------------------------------------------------------- Report access

    public function reportAccess(): void
    {
        $this->authorize('admin.reports');
        $roles = Database::all("SELECT r.*, (SELECT GROUP_CONCAT(rp.scope) FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = r.id AND p.code = 'reports.view') AS report_scope FROM roles r ORDER BY r.id");
        $reports = Database::all('SELECT * FROM reports ORDER BY sort_order');
        $matrix = [];
        foreach (Database::all('SELECT role_id, report_id, restriction FROM role_report_access') as $g) {
            $matrix[(int) $g['role_id']][(int) $g['report_id']] = $g['restriction'];
        }
        $grants = Database::all(
            'SELECT g.*, u.full_name, r.code, r.name AS report_name, un.name AS unit_name, d.name AS district_name, gb.full_name AS granted_by_name,
                    EXISTS(SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id WHERE ur.user_id = g.user_id AND p.code = \'reports.view\') AS can_open
               FROM user_report_access g JOIN users u ON u.id = g.user_id JOIN reports r ON r.id = g.report_id
          LEFT JOIN units un ON un.id = g.unit_id LEFT JOIN districts d ON d.id = g.district_id LEFT JOIN users gb ON gb.id = g.granted_by
           ORDER BY u.full_name, r.sort_order'
        );
        $this->view('admin/report_access', [
            'title' => 'Report access', 'roles' => $roles, 'reports' => $reports, 'matrix' => $matrix, 'grants' => $grants,
            'users' => Lookups::users(), 'units' => Lookups::units(), 'districts' => Lookups::districts(),
        ]);
    }

    public function saveRoleReports(): void
    {
        $this->authorize('admin.reports');
        $sent = (array) ($_POST['access'] ?? []);
        $roles = array_map('intval', Database::column('SELECT id FROM roles'));
        $reports = array_map('intval', Database::column('SELECT id FROM reports'));
        $rows = [];
        foreach ($roles as $rid) {
            foreach ($reports as $rep) {
                $v = $sent[$rid][$rep] ?? '';
                if (in_array($v, ['none', 'own_unit', 'own_district'], true)) {
                    $rows[] = [$rid, $rep, $v];
                }
            }
        }
        Database::transaction(function () use ($rows) {
            Database::run('DELETE FROM role_report_access');
            foreach ($rows as [$rid, $rep, $v]) {
                Database::insert('role_report_access', ['role_id' => $rid, 'report_id' => $rep, 'restriction' => $v]);
            }
        });
        Audit::log('report_access.roles', 'report', null, ['grants' => count($rows)]);
        flash('success', 'Role report access saved.');
        redirect('/admin/report-access');
    }

    public function grantUserReport(): void
    {
        $this->authorize('admin.reports');
        $userId = input_int('user_id');
        $reportIds = array_map('intval', (array) ($_POST['report_ids'] ?? []));
        $unit = input_int('unit_id');
        $district = input_int('district_id');
        $expires = input('expires_on');
        if (!$userId || !Database::value('SELECT 1 FROM users WHERE id = ?', [$userId]) || !$reportIds) {
            flash('error', 'Choose a user and at least one report.');
            redirect('/admin/report-access');
        }
        if ($expires !== '' && (!is_valid_date($expires) || $expires < today())) {
            flash('error', 'The expiry date must be today or later.');
            redirect('/admin/report-access');
        }
        if (($unit && !Database::value('SELECT 1 FROM units WHERE id = ?', [$unit])) || ($district && !Database::value('SELECT 1 FROM districts WHERE id = ?', [$district]))) {
            flash('error', 'Choose a valid unit and district.');
            redirect('/admin/report-access');
        }
        $valid = array_map('intval', Database::column('SELECT id FROM reports'));
        $n = 0;
        foreach (array_intersect($reportIds, $valid) as $rid) {
            Database::insert('user_report_access', ['user_id' => $userId, 'report_id' => $rid, 'unit_id' => $unit, 'district_id' => $district, 'expires_on' => $expires ?: null, 'granted_by' => uid()]);
            $n++;
        }
        Audit::log('report_access.grant', 'user', $userId, ['reports' => $reportIds, 'unit_id' => $unit, 'district_id' => $district, 'expires_on' => $expires ?: null]);
        $canOpen = Database::value("SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id WHERE ur.user_id = ? AND p.code = 'reports.view'", [$userId]);
        flash('success', $n . ' report grant(s) added.' . ($canOpen ? '' : ' Note: this user has no role with "Open reports". Give them the Report Viewer role so they can see the reports.'));
        redirect('/admin/report-access');
    }

    public function revokeUserReport(int $id): void
    {
        $this->authorize('admin.reports');
        $g = Database::one('SELECT * FROM user_report_access WHERE id = ?', [$id]) ?? $this->notFound();
        Database::run('DELETE FROM user_report_access WHERE id = ?', [$id]);
        Audit::log('report_access.revoke', 'user', (int) $g['user_id'], ['report_id' => (int) $g['report_id']]);
        flash('success', 'Report access removed.');
        redirect('/admin/report-access');
    }

    // ---------------------------------------------------------------- Lists and settings

    private const TABS = ['departments' => 'Departments', 'units' => 'ICT units', 'districts' => 'Districts', 'categories' => 'Ticket categories', 'sla' => 'SLA targets', 'settings' => 'Settings'];

    public function lookups(): void
    {
        $this->authorize('admin.lookups');
        $tab = query('tab', 'departments');
        if (!isset(self::TABS[$tab])) {
            $tab = 'departments';
        }
        $data = ['title' => 'Lists and settings', 'tab' => $tab, 'tabs' => self::TABS];
        $data['rows'] = match ($tab) {
            'departments' => Database::all('SELECT * FROM departments ORDER BY is_ict DESC, name'),
            'units'       => Database::all('SELECT * FROM units ORDER BY name'),
            'districts'   => Database::all('SELECT * FROM districts ORDER BY state, name'),
            'categories'  => Database::all('SELECT * FROM categories ORDER BY kind, sort_order, name'),
            'sla'         => Database::all('SELECT * FROM sla_policies ORDER BY priority'),
            'settings'    => Database::pairs('SELECT name, value FROM settings'),
        };
        $data['departments'] = Lookups::departments(false);
        $data['unitList'] = Lookups::units(false);
        $data['users'] = Lookups::users();
        $this->view('admin/lookups', $data);
    }

    public function saveLookup(): void
    {
        $this->authorize('admin.lookups');
        $type = input('type');
        $id = input_int('id');
        $active = input('active') === '1' ? 1 : 0;
        $err = null;
        switch ($type) {
            case 'departments':
                $row = ['name' => input('name'), 'code' => strtoupper(input('code')), 'is_ict' => input('is_ict') === '1' ? 1 : 0, 'active' => $active];
                $err = $this->checkNameCode($row, 'departments', $id);
                break;
            case 'units':
                $row = ['department_id' => input_int('department_id'), 'name' => input('name'), 'code' => strtoupper(input('code')), 'head_user_id' => input_int('head_user_id'), 'active' => $active];
                $err = $this->checkNameCode($row, 'units', $id) ?? (!$row['department_id'] ? 'Choose a department.' : null);
                break;
            case 'districts':
                $row = ['state' => input('state'), 'name' => input('name'), 'code' => strtoupper(input('code')), 'active' => $active];
                $err = $this->checkNameCode($row, 'districts', $id) ?? ($row['state'] === '' ? 'State is required.' : null);
                break;
            case 'categories':
                $row = ['kind' => input('kind'), 'name' => input('name'), 'default_unit_id' => input_int('default_unit_id'), 'default_priority' => input('default_priority'), 'sort_order' => (int) input('sort_order', '0'), 'active' => $active];
                $err = $row['name'] === '' ? 'Name is required.' : (!in_array($row['kind'], ['incident', 'service_request'], true) || !in_array($row['default_priority'], Labels::keys('priority'), true) ? 'Choose a valid type and priority.' : null);
                break;
            case 'sla':
                $p = input('priority');
                $resp = (float) input('response_hours');
                $res = (float) input('resolve_hours');
                if (!in_array($p, Labels::keys('priority'), true) || $resp <= 0 || $res < $resp || $res > 2000) {
                    flash('error', 'Hours must be positive, and resolve time at least the response time.');
                    redirect('/admin/lookups', ['tab' => 'sla']);
                }
                Database::run('UPDATE sla_policies SET name = ?, response_hours = ?, resolve_hours = ? WHERE priority = ?', [mb_substr(input('name'), 0, 40) ?: $p, $resp, $res, $p]);
                Audit::log('sla.update', 'sla', null, ['priority' => $p, 'response' => $resp, 'resolve' => $res]);
                flash('success', 'SLA target for ' . $p . ' saved. It applies to new tickets and to priority changes.');
                redirect('/admin/lookups', ['tab' => 'sla']);
            case 'settings':
                $days = array_values(array_intersect(array_map('strval', range(1, 7)), (array) ($_POST['working_days'] ?? [])));
                $vals = [
                    'org_name'          => mb_substr(input('org_name'), 0, 200),
                    'department_name'   => mb_substr(input('department_name'), 0, 200),
                    'auto_close_days'   => (string) max(1, min(30, (int) input('auto_close_days', '3'))),
                    'working_days'      => implode(',', $days ?: ['6', '7', '1', '2', '3', '4']),
                    'daily_plan_cutoff' => preg_match('/^\d{2}:\d{2}$/', input('daily_plan_cutoff')) ? input('daily_plan_cutoff') : '10:00',
                ];
                foreach ($vals as $k => $v) {
                    Database::run('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$k, $v]);
                }
                Audit::log('settings.update', 'settings', null, $vals);
                flash('success', 'Settings saved.');
                redirect('/admin/lookups', ['tab' => 'settings']);
            default:
                $this->notFound();
        }
        if ($err) {
            flash('error', $err);
            redirect('/admin/lookups', ['tab' => $type]);
        }
        if ($id) {
            Database::update($type, $id, $row);
            Audit::log($type . '.update', $type, $id, $row);
        } else {
            $id = Database::insert($type, $row);
            Audit::log($type . '.create', $type, $id, $row);
        }
        flash('success', 'Saved.');
        redirect('/admin/lookups', ['tab' => $type]);
    }

    private function checkNameCode(array $row, string $table, ?int $id): ?string
    {
        if ($row['name'] === '' || mb_strlen($row['name']) > 120) {
            return 'Name is required (up to 120 characters).';
        }
        if (!preg_match('/^[A-Z0-9_-]{1,20}$/', $row['code'])) {
            return 'Code must be 1–20 letters, numbers, dashes or underscores.';
        }
        if (Database::value("SELECT id FROM `{$table}` WHERE code = ? AND id <> ?", [$row['code'], $id ?? 0])) {
            return 'That code is already used.';
        }
        return null;
    }

    // ---------------------------------------------------------------- Audit trail

    public function audit(): void
    {
        $this->authorize('audit.view');
        $where = ['1 = 1'];
        $params = [];
        if (query('user_id') !== '') {
            $where[] = 'a.user_id = ?';
            $params[] = (int) query('user_id');
        }
        if (query('action') !== '') {
            $where[] = 'a.action LIKE ?';
            $params[] = str_replace(['%', '_'], ['\\%', '\\_'], query('action')) . '%';
        }
        if (query('entity') !== '') {
            $where[] = 'a.entity_type = ?';
            $params[] = query('entity');
            if (query('entity_id') !== '' && ctype_digit(query('entity_id'))) {
                $where[] = 'a.entity_id = ?';
                $params[] = (int) query('entity_id');
            }
        }
        foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
            if (query($k) !== '' && is_valid_date(query($k))) {
                $where[] = "a.created_at {$op} ?";
                $params[] = query($k) . ($k === 'from' ? ' 00:00:00' : ' 23:59:59');
            }
        }
        $w = ' WHERE ' . implode(' AND ', $where);
        $pager = new Paginator((int) Database::value('SELECT COUNT(*) FROM audit_log a' . $w, $params), 50);
        $rows = Database::all('SELECT a.*, u.full_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id' . $w . ' ORDER BY a.id DESC' . $pager->sql(), $params);
        $this->view('admin/audit', ['title' => 'Audit trail', 'rows' => $rows, 'pager' => $pager, 'users' => Lookups::users(),
            'entities' => Database::column('SELECT DISTINCT entity_type FROM audit_log WHERE entity_type IS NOT NULL ORDER BY entity_type')]);
    }
}
