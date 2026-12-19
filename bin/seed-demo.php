<?php
declare(strict_types=1);

/**
 * OPTIONAL demo data for training and evaluation. Do NOT run on the production database.
 *
 *   php bin/seed-demo.php --yes
 *
 * Creates sample districts, one user per role (password: Demo-pass-2026), and a month of
 * tickets, changes, daily reports and tasks. All demo users have usernames starting "demo.".
 */

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Core\Refs;

if (!in_array('--yes', $argv, true)) {
    fwrite(STDERR, "This adds demo users and records. Re-run with --yes to continue.\n");
    exit(1);
}
if (Database::value("SELECT COUNT(*) FROM users WHERE username LIKE 'demo.%'")) {
    fwrite(STDERR, "Demo data already exists.\n");
    exit(1);
}
mt_srand(2026);
$pick = static fn(array $a) => $a[mt_rand(0, count($a) - 1)];
$dt = static fn(int $daysAgo, int $hour, int $min = 0) => date('Y-m-d H:i:s', strtotime("-{$daysAgo} days " . sprintf('%02d:%02d', $hour, $min)));

// Districts
$districts = [['Banadir', 'Hodan', 'DEMO-HDN'], ['Banadir', 'Wadajir', 'DEMO-WDJ'], ['Banadir', 'Kaaraan', 'DEMO-KRN'], ['Puntland', 'Garowe', 'DEMO-GRW'],
    ['South West', 'Baidoa', 'DEMO-BDA'], ['Hirshabelle', 'Beledweyne', 'DEMO-BLW'], ['Jubaland', 'Kismayo', 'DEMO-KSM'], ['Galmudug', 'Dhusamareb', 'DEMO-DSM']];
$districtIds = [];
foreach ($districts as [$s, $n, $c]) {
    $districtIds[$n] = Database::insert('districts', ['state' => $s, 'name' => $n, 'code' => $c]);
}
$districtIds['HQ'] = (int) Database::value("SELECT id FROM districts WHERE code = 'HQ'");

$unit = Database::pairs('SELECT code, id FROM units');
$dept = Database::pairs('SELECT code, id FROM departments');
$role = Database::pairs('SELECT code, id FROM roles');
$hash = password_hash('Demo-pass-2026', PASSWORD_DEFAULT);

$people = [
    // username, name, title, roles, unit, dept, district
    ['demo.dts', 'Abdirahman Warsame', 'Director of Technology Services', ['director'], null, 'ICT', 'HQ'],
    ['demo.rg', 'Faduma Ali Hassan', 'Registrar General', ['registrar_general'], null, 'ORG', 'HQ'],
    ['demo.head.infra', 'Yusuf Mohamed Nur', 'Head of Infrastructure', ['unit_head'], 'INFRA', 'ICT', 'HQ'],
    ['demo.head.cyber', 'Hodan Abdi Farah', 'Head of Cyber Security', ['unit_head'], 'CYBER', 'ICT', 'HQ'],
    ['demo.head.dba', 'Ismail Osman Jama', 'Head of Database Administration', ['unit_head'], 'DBA', 'ICT', 'HQ'],
    ['demo.eng.net1', 'Mahad Ahmed Ali', 'Network Engineer', ['ict_staff'], 'INFRA', 'ICT', 'HQ'],
    ['demo.eng.net2', 'Sagal Hussein', 'Network Technician', ['ict_staff'], 'INFRA', 'ICT', 'HQ'],
    ['demo.eng.sec', 'Abdullahi Hassan Omar', 'Security Analyst', ['ict_staff'], 'CYBER', 'ICT', 'HQ'],
    ['demo.eng.dba', 'Khadija Mohamud', 'Database Administrator', ['ict_staff'], 'DBA', 'ICT', 'HQ'],
    ['demo.eng.sys', 'Bashir Abdullahi', 'Systems Administrator', ['ict_staff'], 'SYS', 'ICT', 'HQ'],
    ['demo.eng.dev', 'Ayaan Yusuf', 'Software Developer', ['ict_staff'], 'DEV', 'ICT', 'HQ'],
    ['demo.desk1', 'Nasra Ahmed', 'Service Desk Officer', ['service_desk'], 'DESK', 'ICT', 'HQ'],
    ['demo.focal.garowe', 'Said Mohamed Farah', 'District Registration Manager', ['district_focal', 'requester'], null, 'REG', 'Garowe'],
    ['demo.focal.hodan', 'Amina Abdirahman', 'District Registrar', ['district_focal', 'requester'], null, 'REG', 'Hodan'],
    ['demo.hr', 'Zamzam Osman', 'HR Officer', ['requester'], null, 'HR', 'HQ'],
    ['demo.finance', 'Mohamed Abdi Warsame', 'Finance Officer', ['requester'], null, 'FIN', 'HQ'],
    ['demo.viewer', 'Partner Monitoring Officer', 'M&E Partner', ['report_viewer'], null, 'PME', null],
];
$uid = [];
foreach ($people as [$un, $name, $title, $roles, $u, $d, $dist]) {
    $id = Database::insert('users', ['full_name' => $name, 'username' => $un, 'job_title' => $title, 'password_hash' => $hash, 'must_change_password' => 0,
        'department_id' => $dept[$d] ?? null, 'unit_id' => $u ? $unit[$u] : null, 'district_id' => $dist ? $districtIds[$dist] : null, 'phone' => '+252 61 ' . mt_rand(1000000, 9999999)]);
    foreach ($roles as $r) {
        Database::insert('user_roles', ['user_id' => $id, 'role_id' => $role[$r]]);
    }
    $uid[$un] = $id;
}
Database::run('UPDATE units SET head_user_id = ? WHERE code = ?', [$uid['demo.head.infra'], 'INFRA']);
Database::run('UPDATE units SET head_user_id = ? WHERE code = ?', [$uid['demo.head.cyber'], 'CYBER']);
Database::run('UPDATE units SET head_user_id = ? WHERE code = ?', [$uid['demo.head.dba'], 'DBA']);
// The partner may see the district report for Garowe only, until the end of next year
Database::insert('user_report_access', ['user_id' => $uid['demo.viewer'], 'report_id' => Database::value("SELECT id FROM reports WHERE code = 'R02'"), 'district_id' => $districtIds['Garowe'], 'expires_on' => (date('Y') + 1) . '-12-31', 'granted_by' => $uid['demo.dts']]);
Database::insert('user_report_access', ['user_id' => $uid['demo.viewer'], 'report_id' => Database::value("SELECT id FROM reports WHERE code = 'R03'"), 'granted_by' => $uid['demo.dts']]);

// Tickets
$cats = Database::all('SELECT * FROM categories');
$sla = Database::pairs('SELECT priority, resolve_hours FROM sla_policies');
$staffByUnit = [];
foreach (Database::all('SELECT id, unit_id FROM users WHERE unit_id IS NOT NULL AND username LIKE "demo.%"') as $s) {
    $staffByUnit[$s['unit_id']][] = (int) $s['id'];
}
$issues = [
    'No internet at the district office since morning', 'OpenCRVS login page does not load', 'Printer jams when printing birth certificates',
    'Laptop will not start after power cut', 'UPS beeping and shutting down', 'Biometric scanner not detected', 'Suspicious email asking for passwords',
    'Duplicate birth record needs correction', 'VPN to HQ keeps dropping', 'Email not syncing on phone', 'Tablet camera not focusing for photos',
];
$requests = [
    'Create OpenCRVS accounts for new registrars', 'Reset password for district registrar', 'Projector and sound for the quarterly review meeting',
    'Training on the new death registration form', 'Two laptops for new HR staff', 'Install Office on finance computer', 'Monthly registrations extract for planning',
    'Network point for the new archive room', 'Read access to the statistics dashboard',
];
$requesters = ['demo.focal.garowe', 'demo.focal.hodan', 'demo.hr', 'demo.finance', 'demo.rg'];
for ($i = 0; $i < 46; $i++) {
    $kind = mt_rand(0, 100) < 65 ? 'incident' : 'service_request';
    $cat = $pick(array_values(array_filter($cats, static fn($c) => $c['kind'] === $kind)));
    $prio = mt_rand(0, 100) < 12 ? 'P1' : $cat['default_priority'];
    $ago = mt_rand(0, 34);
    $created = $dt($ago, mt_rand(7, 15), mt_rand(0, 59));
    $req = $pick($requesters);
    $reqUser = Database::one('SELECT * FROM users WHERE id = ?', [$uid[$req]]);
    $unitId = (int) ($cat['default_unit_id'] ?: $unit['DESK']);
    $assignee = $ago > 0 || mt_rand(0, 1) ? $pick($staffByUnit[$unitId] ?? $staffByUnit[$unit['DESK']]) : null;
    $resolveDue = date('Y-m-d H:i:s', strtotime($created) + (int) ((float) $sla[$prio] * 3600));
    $status = 'new';
    $resolvedAt = null;
    if ($assignee) {
        $status = $ago > 3 ? $pick(['closed', 'closed', 'closed', 'resolved', 'in_progress']) : $pick(['assigned', 'in_progress', 'resolved', 'pending_user']);
    }
    if (in_array($status, ['resolved', 'closed'], true)) {
        $resolvedAt = date('Y-m-d H:i:s', min(time() - 600, strtotime($created) + mt_rand(1, (int) ((float) $sla[$prio] * 1.4)) * 3600));
    }
    $district = $reqUser['district_id'] ?: $districtIds[$pick(array_keys($districtIds))];
    if ($kind === 'incident' && mt_rand(0, 1)) {
        $district = $districtIds[$pick(array_keys($districtIds))];
    }
    $id = Database::insert('tickets', [
        'ref' => Refs::next($kind === 'incident' ? 'INC' : 'SR'), 'kind' => $kind,
        'title' => $kind === 'incident' ? $pick($issues) : $pick($requests),
        'description' => 'Demo record. ' . ($kind === 'incident' ? 'Reported by the office; affects daily registration work.' : 'Requested for upcoming work.'),
        'category_id' => $cat['id'], 'priority' => $prio, 'status' => $status, 'channel' => $pick(['portal', 'portal', 'phone', 'whatsapp']),
        'requester_id' => $reqUser['id'], 'department_id' => $reqUser['department_id'], 'district_id' => $district,
        'location' => $pick(['Registration hall', 'Records room', 'Front desk', 'Manager office', null]),
        'needed_by' => $kind === 'service_request' ? date('Y-m-d', strtotime($created . ' +' . mt_rand(2, 10) . ' days')) : null,
        'participants' => $kind === 'service_request' && str_contains($cat['name'], 'Training') ? mt_rand(8, 30) : null,
        'assigned_unit_id' => $unitId, 'assigned_to' => $assignee, 'created_by' => $reqUser['id'],
        'response_due_at' => date('Y-m-d H:i:s', strtotime($created) + 4 * 3600), 'resolve_due_at' => $resolveDue,
        'first_response_at' => $assignee ? date('Y-m-d H:i:s', strtotime($created) + mt_rand(10, 200) * 60) : null,
        'resolved_at' => $resolvedAt, 'resolved_by' => $resolvedAt ? $assignee : null,
        'closed_at' => $status === 'closed' ? date('Y-m-d H:i:s', strtotime($resolvedAt) + 86400) : null,
        'resolution' => $resolvedAt ? $pick(['Restarted the router and replaced the patch cable.', 'Account created and credentials shared with the manager.', 'Replaced the toner and cleaned the rollers.', 'Reconfigured the VPN client and tested the connection.', 'Equipment delivered and set up.']) : null,
        'root_cause' => $resolvedAt && $kind === 'incident' ? $pick(['Power fluctuation', 'Faulty cable', 'Expired password', 'Configuration error', null]) : null,
        'resolution_code' => $resolvedAt ? ($kind === 'incident' ? $pick(['fixed', 'workaround', 'replaced', 'configured']) : $pick(['delivered', 'account_created'])) : null,
        'satisfaction' => $status === 'closed' ? mt_rand(3, 5) : null,
        'created_at' => $created,
    ]);
    Database::insert('entity_events', ['entity_type' => 'ticket', 'entity_id' => $id, 'user_id' => $reqUser['id'], 'event' => 'created', 'to_value' => 'Demo', 'created_at' => $created]);
}

// Changes
$changeSamples = [
    ['firewall', 'normal', 'Firewall policy', 'FGT-HQ-01, VDOM root', 'Policy 37: service ALL, no security profiles', 'Policy 37: service HTTPS, AV + IPS profiles', 'Least privilege after quarterly rule review', 'demo.eng.net1', 'INFRA'],
    ['firewall', 'major', 'Firmware upgrade', 'FGT-HQ-01 HA cluster', 'FortiOS 7.2.8', 'FortiOS 7.4.4', 'Critical PSIRT advisory affecting SSL-VPN', 'demo.eng.net1', 'INFRA'],
    ['network', 'standard', 'Switch port', 'SW-HQ-ACC-02, Gi1/0/14', 'Port in VLAN 10 (Staff)', 'Port in VLAN 20 (Registration)', 'New registration desk', 'demo.eng.net2', 'INFRA'],
    ['database', 'normal', 'Performance tuning', 'crvs_reporting (PostgreSQL), schema stats', 'No index on births.reg_date', 'Index idx_births_reg_date created', 'Monthly report query took 9 minutes', 'demo.eng.dba', 'DBA'],
    ['database', 'emergency', 'Data correction', 'crvs_prod, table records', '14 duplicate records from failed sync', 'Duplicates merged, audit entries kept', 'Duplicates blocked certificate printing in Garowe', 'demo.eng.dba', 'DBA'],
    ['github', 'normal', 'Release / tag', 'Repository crvs-portal, branch main, PR #48', 'Release v1.3.2', 'Release v1.4.0', 'New district dashboard requested by planning', 'demo.eng.dev', 'DEV'],
    ['security', 'normal', 'MFA / authentication', 'SSL-VPN user group "district-staff"', 'MFA optional', 'MFA required (FortiToken Mobile)', 'Phishing attempts against district staff', 'demo.eng.sec', 'CYBER'],
    ['security', 'standard', 'Account disabled', 'Active Directory', 'Account j.ahmed enabled', 'Account disabled', 'Staff member left CRVS', 'demo.eng.sec', 'CYBER'],
    ['servers', 'normal', 'OS patch', 'srv-app-01 (Ubuntu 22.04)', 'Kernel 5.15.0-112', 'Kernel 5.15.0-118', 'Monthly security patching', 'demo.eng.sys', 'SYS'],
    ['apps', 'major', 'Version upgrade', 'OpenCRVS production', 'Version 1.9.10', 'Version 1.9.11', 'Bug fixes for death registration', 'demo.eng.sys', 'SYS'],
    ['network', 'emergency', 'Link / ISP', 'Garowe office ISP router', 'Primary link via ISP A', 'Failover to ISP B 4G link', 'Primary link down for the whole office', 'demo.eng.net2', 'INFRA'],
];
foreach ($changeSamples as $i => [$area, $cat, $type, $sys, $from, $to, $reason, $impl, $u]) {
    $ago = 28 - $i * 2 + mt_rand(-1, 1);
    $start = $dt(max(0, $ago), 20, 0);
    $future = $i >= 9 && $cat !== 'emergency';
    $status = $future ? 'submitted' : $pick(['verified', 'verified', 'completed']);
    if ($i === 3) {
        $status = 'approved';
    }
    $result = in_array($status, ['verified', 'completed'], true) ? ($i === 5 ? 'rolled_back' : ($i === 8 ? 'successful_with_issues' : 'successful')) : null;
    $id = Database::insert('changes', [
        'ref' => Refs::next($cat === 'emergency' ? 'ECR' : 'CR'), 'title' => $reason, 'area' => $area, 'category' => $cat, 'change_type' => $type,
        'system_asset' => $sys, 'unit_id' => $unit[$u], 'changed_from' => $from, 'changed_to' => $to, 'reason' => $reason,
        'impact' => 'Short interruption possible during the window.', 'test_plan' => 'Test from a client in the affected network.', 'rollback_plan' => 'Restore the BEFORE backup.',
        'planned_start' => $future ? date('Y-m-d 20:00:00', strtotime('+' . (3 + $i) . ' days')) : $start,
        'planned_end' => $future ? date('Y-m-d 22:00:00', strtotime('+' . (3 + $i) . ' days')) : date('Y-m-d H:i:s', strtotime($start) + 7200),
        'notice_sent_at' => $cat === 'emergency' || $cat === 'standard' ? null : date('Y-m-d H:i:s', strtotime(($future ? 'now' : $start) . ' -3 days')),
        'status' => $status, 'approver_id' => in_array($cat, ['normal', 'major'], true) && $status !== 'submitted' ? $uid['demo.dts'] : null,
        'approved_at' => in_array($cat, ['normal', 'major'], true) && $status !== 'submitted' ? date('Y-m-d H:i:s', strtotime($start) - 86400) : null,
        'verbal_approval' => $cat === 'emergency' ? 'Director of Technology Services, by phone' : null,
        'implementer_id' => $uid[$impl], 'created_by' => $uid[$impl],
        'actual_start' => $result ? $start : null, 'actual_end' => $result ? date('Y-m-d H:i:s', strtotime($start) + 5400) : null,
        'result' => $result, 'tests_evidence' => $result ? 'Tested from client; backup saved as BEFORE/AFTER files.' : null,
        'completed_at' => $result ? date('Y-m-d H:i:s', strtotime($start) + 7200) : null,
        'verified_by' => $status === 'verified' ? $uid['demo.dts'] : null, 'verified_at' => $status === 'verified' ? date('Y-m-d H:i:s', strtotime($start) + 86400) : null,
        'created_at' => date('Y-m-d H:i:s', strtotime(($future ? 'now' : $start) . ' -4 days')),
    ]);
    Database::insert('entity_events', ['entity_type' => 'change', 'entity_id' => $id, 'user_id' => $uid[$impl], 'event' => 'created', 'to_value' => 'Demo']);
}

// Daily reports for the last 10 days
$ictStaff = Database::all("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE u.username LIKE 'demo.%' AND r.code IN ('ict_staff','unit_head','service_desk')");
$activities = [['support', 'Follow up open tickets in the queue'], ['maintenance', 'Check backups and server health'], ['meeting', 'Unit coordination meeting'],
    ['project', 'Work on district connectivity project'], ['change', 'Prepare change and rollback plan'], ['training', 'Prepare training material for registrars'], ['user_admin', 'Create and update user accounts']];
for ($ago = 9; $ago >= 0; $ago--) {
    $date = date('Y-m-d', strtotime("-{$ago} days"));
    if (!App\Repositories\DailyRepository::isWorkingDay($date)) {
        continue;
    }
    foreach ($ictStaff as $s) {
        if (mt_rand(0, 100) < 12) {
            continue; // some days missed
        }
        $reported = $ago > 0 && mt_rand(0, 100) < 88;
        $rid = Database::insert('daily_reports', ['user_id' => $s['id'], 'report_date' => $date, 'status' => $reported ? ($ago > 2 ? 'reviewed' : 'submitted') : 'planned',
            'plan_submitted_at' => $date . ' 0' . mt_rand(7, 9) . ':' . mt_rand(10, 59) . ':00',
            'report_submitted_at' => $reported ? $date . ' 16:' . mt_rand(10, 59) . ':00' : null,
            'reviewed_by' => $reported && $ago > 2 ? $uid['demo.dts'] : null, 'reviewed_at' => $reported && $ago > 2 ? $date . ' 18:00:00' : null,
            'blockers' => mt_rand(0, 10) === 0 ? 'Waiting for ISP technician to visit the site.' : null]);
        $n = mt_rand(2, 4);
        for ($k = 0; $k < $n; $k++) {
            [$type, $desc] = $pick($activities);
            Database::insert('daily_items', ['daily_report_id' => $rid, 'description' => $desc, 'activity_type' => $type, 'is_planned' => $k < $n - 1 ? 1 : 0,
                'is_urgent' => $k === $n - 1 && mt_rand(0, 3) === 0 ? 1 : 0, 'status' => $reported ? $pick(['done', 'done', 'in_progress', 'carried_over']) : 'planned',
                'hours' => $reported ? mt_rand(1, 3) : null, 'outcome' => $reported ? 'Done as planned.' : null, 'sort_order' => $k]);
        }
    }
}

// Tasks
$taskTitles = ['Replace UPS batteries at Garowe office', 'Document VLAN plan for new building', 'Review FortiGate rules with zero hits', 'Prepare quarterly ICT report for the RG',
    'Renew SSL certificate for the portal', 'Set up monitoring alerts for database disk space', 'Train service desk on the new categories', 'Inventory of laptops in districts'];
foreach ($taskTitles as $i => $title) {
    $owner = $pick(array_column($ictStaff, 'id'));
    $st = $pick(['todo', 'in_progress', 'done', 'blocked', 'todo']);
    Database::insert('tasks', ['ref' => Refs::next('TSK'), 'title' => $title, 'description' => 'Demo task.', 'unit_id' => Database::value('SELECT unit_id FROM users WHERE id = ?', [$owner]),
        'assigned_to' => $owner, 'created_by' => $uid['demo.dts'], 'priority' => $pick(['P2', 'P3', 'P3', 'P4']), 'status' => $st,
        'source' => $pick(['directive', 'internal', 'meeting']), 'due_date' => date('Y-m-d', strtotime(mt_rand(-5, 14) . ' days')), 'completed_at' => $st === 'done' ? now() : null]);
}

echo "Demo data created. Sign in as any of these with password Demo-pass-2026:\n";
foreach ($people as [$un, $name, $title, $roles]) {
    printf("  %-20s %-32s %s\n", $un, $name, implode(', ', $roles));
}
