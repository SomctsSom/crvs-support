-- CRVS ICT Daily Management System — reference data
-- Run after schema.sql:  mariadb -u root -p crvs_ict < database/seed.sql
-- Departments, units, categories and districts are starting points; edit them in Administration.

SET NAMES utf8mb4;
SET time_zone = '+03:00';

-- ---------------------------------------------------------------------------
-- Settings
-- ---------------------------------------------------------------------------
INSERT INTO settings (name, value) VALUES
('org_name',          'Civil Registration and Vital Statistics (CRVS)'),
('department_name',   'ICT Department'),
('auto_close_days',   '3'),
('working_days',      '6,7,1,2,3,4'),   -- ISO weekday numbers: Sat, Sun, Mon, Tue, Wed, Thu
('daily_plan_cutoff', '10:00');

-- ---------------------------------------------------------------------------
-- Organisation
-- ---------------------------------------------------------------------------
INSERT INTO departments (name, code, is_ict) VALUES
('ICT Department',                    'ICT', 1),
('Office of the Registrar General',   'ORG', 0),
('Civil Registration',                'REG', 0),
('Vital Statistics',                  'VS',  0),
('Finance and Administration',        'FIN', 0),
('Human Resources',                   'HR',  0),
('Legal Affairs',                     'LEG', 0),
('Planning, Monitoring and Evaluation','PME', 0),
('Communications',                    'COM', 0);

INSERT INTO units (department_id, name, code)
SELECT d.id, u.name, u.code FROM departments d
JOIN (
  SELECT 'Infrastructure Unit' AS name, 'INFRA' AS code UNION ALL
  SELECT 'Cyber Security Unit', 'CYBER' UNION ALL
  SELECT 'Database Administration Unit', 'DBA' UNION ALL
  SELECT 'Software Development Unit', 'DEV' UNION ALL
  SELECT 'Systems Administration Unit', 'SYS' UNION ALL
  SELECT 'Service Desk', 'DESK'
) u
WHERE d.code = 'ICT';

INSERT INTO districts (state, name, code) VALUES
('Banadir', 'Headquarters (Mogadishu)', 'HQ');

-- ---------------------------------------------------------------------------
-- Roles
-- ---------------------------------------------------------------------------
INSERT INTO roles (code, name, description, is_system) VALUES
('super_admin',       'System Administrator',            'Full access, including users, roles and settings', 1),
('registrar_general', 'Registrar General',               'Executive dashboard and read access to everything', 1),
('director',          'Director of Technology Services', 'Runs the ICT Department: approves and verifies changes, reviews reports, manages users', 1),
('unit_head',         'Unit Head',                       'Heads an ICT unit: unit queue, changes, daily report review, tasks', 1),
('ict_staff',         'ICT Officer',                     'ICT engineer or technician: assigned work, changes, daily reports', 1),
('service_desk',      'Service Desk',                    'Logs and triages every ticket and assigns it to units and technicians', 1),
('district_focal',    'District Focal Person',           'Raises issues for a district office and follows all tickets from that district', 1),
('requester',         'Requester',                       'Any CRVS staff member: raises issues and service requests and follows their own', 1),
('report_viewer',     'Report Viewer',                   'Sees only the reports granted to them', 1);

-- ---------------------------------------------------------------------------
-- Permissions
-- ---------------------------------------------------------------------------
INSERT INTO permissions (code, module, description, allowed_scopes, sort_order) VALUES
('dashboard.personal',  'dashboard', 'See the personal dashboard',                                          'all', 10),
('dashboard.executive', 'dashboard', 'See the executive dashboard',                                         'all', 11),
('tickets.create',      'tickets',   'Raise support tickets and service requests',                          'all', 20),
('tickets.view',        'tickets',   'View tickets',                                                        'own,unit,district,all', 21),
('tickets.work',        'tickets',   'Work tickets: change status, resolve, add internal notes',            'own,unit,all', 22),
('tickets.assign',      'tickets',   'Triage tickets: assign unit and technician, set priority',            'unit,all', 23),
('changes.create',      'changes',   'Log changes and send advance notices',                                'all', 30),
('changes.view',        'changes',   'View change records',                                                 'own,unit,all', 31),
('changes.approve',     'changes',   'Approve or reject planned changes',                                   'all', 32),
('changes.verify',      'changes',   'Verify or return completed changes',                                  'all', 33),
('daily.submit',        'daily',     'Submit own daily plan and report',                                    'all', 40),
('daily.view',          'daily',     'View daily plans and reports',                                        'own,unit,all', 41),
('daily.review',        'daily',     'Review daily reports',                                                'unit,all', 42),
('tasks.create',        'tasks',     'Create tasks',                                                        'all', 50),
('tasks.view',          'tasks',     'View tasks',                                                          'own,unit,all', 51),
('tasks.assign',        'tasks',     'Assign and manage other people''s tasks',                             'unit,all', 52),
('reports.view',        'reports',   'Open reports',                                                        'granted,all', 60),
('admin.users',         'admin',     'Manage users and their roles',                                        'all', 70),
('admin.roles',         'admin',     'Manage roles and permission scopes',                                  'all', 71),
('admin.reports',       'admin',     'Grant report access to roles and users',                              'all', 72),
('admin.lookups',       'admin',     'Manage departments, units, districts, categories, SLA and settings',  'all', 73),
('audit.view',          'admin',     'View the audit trail',                                                'all', 74);

-- Role → permission → scope
CREATE TEMPORARY TABLE seed_rp (role_code VARCHAR(40), perm_code VARCHAR(60), scope VARCHAR(10));
INSERT INTO seed_rp VALUES
-- Registrar General: read-only, everything
('registrar_general','dashboard.personal','all'),
('registrar_general','dashboard.executive','all'),
('registrar_general','tickets.create','all'),
('registrar_general','tickets.view','all'),
('registrar_general','changes.view','all'),
('registrar_general','daily.view','all'),
('registrar_general','tasks.view','all'),
('registrar_general','reports.view','all'),
-- Director of Technology Services
('director','dashboard.personal','all'),
('director','dashboard.executive','all'),
('director','tickets.create','all'),
('director','tickets.view','all'),
('director','tickets.work','all'),
('director','tickets.assign','all'),
('director','changes.create','all'),
('director','changes.view','all'),
('director','changes.approve','all'),
('director','changes.verify','all'),
('director','daily.submit','all'),
('director','daily.view','all'),
('director','daily.review','all'),
('director','tasks.create','all'),
('director','tasks.view','all'),
('director','tasks.assign','all'),
('director','reports.view','all'),
('director','admin.users','all'),
('director','admin.reports','all'),
('director','audit.view','all'),
-- Unit Head
('unit_head','dashboard.personal','all'),
('unit_head','tickets.create','all'),
('unit_head','tickets.view','unit'),
('unit_head','tickets.work','unit'),
('unit_head','tickets.assign','unit'),
('unit_head','changes.create','all'),
('unit_head','changes.view','unit'),
('unit_head','daily.submit','all'),
('unit_head','daily.view','unit'),
('unit_head','daily.review','unit'),
('unit_head','tasks.create','all'),
('unit_head','tasks.view','unit'),
('unit_head','tasks.assign','unit'),
('unit_head','reports.view','granted'),
-- ICT Officer
('ict_staff','dashboard.personal','all'),
('ict_staff','tickets.create','all'),
('ict_staff','tickets.view','unit'),
('ict_staff','tickets.work','own'),
('ict_staff','changes.create','all'),
('ict_staff','changes.view','own'),
('ict_staff','daily.submit','all'),
('ict_staff','daily.view','own'),
('ict_staff','tasks.create','all'),
('ict_staff','tasks.view','own'),
-- Service Desk
('service_desk','dashboard.personal','all'),
('service_desk','tickets.create','all'),
('service_desk','tickets.view','all'),
('service_desk','tickets.work','all'),
('service_desk','tickets.assign','all'),
('service_desk','daily.submit','all'),
('service_desk','daily.view','own'),
('service_desk','tasks.create','all'),
('service_desk','tasks.view','own'),
('service_desk','reports.view','granted'),
-- District Focal Person
('district_focal','dashboard.personal','all'),
('district_focal','tickets.create','all'),
('district_focal','tickets.view','district'),
('district_focal','reports.view','granted'),
-- Requester
('requester','dashboard.personal','all'),
('requester','tickets.create','all'),
('requester','tickets.view','own'),
-- Report Viewer
('report_viewer','reports.view','granted');

INSERT INTO role_permissions (role_id, permission_id, scope)
SELECT r.id, p.id, 'all' FROM roles r CROSS JOIN permissions p WHERE r.code = 'super_admin';

INSERT INTO role_permissions (role_id, permission_id, scope)
SELECT r.id, p.id, s.scope
FROM seed_rp s JOIN roles r ON r.code = s.role_code JOIN permissions p ON p.code = s.perm_code;

DROP TEMPORARY TABLE seed_rp;

-- ---------------------------------------------------------------------------
-- Report catalogue and default role grants
-- ---------------------------------------------------------------------------
INSERT INTO reports (code, name, description, module, sort_order) VALUES
('R01', 'Ticket register',                     'Every ticket with requester, district, category, priority, solver, resolution and times', 'tickets', 1),
('R02', 'Tickets by district',                 'Volume, open, resolved and average resolution time for each district',                  'tickets', 2),
('R03', 'SLA performance',                     'Tickets resolved within target, by priority',                                           'tickets', 3),
('R04', 'Technician workload and performance', 'Assigned, resolved, open and average resolution time for each solver',                  'tickets', 4),
('R05', 'Service requests by department',      'What each department asked ICT for, by category and status',                            'tickets', 5),
('R06', 'Change register',                     'Every change: changed from, changed to, reason, planned and actual times, result',      'changes', 6),
('R07', 'Change summary by area',              'Changes by area and result',                                                            'changes', 7),
('R08', 'Emergency and failed changes',        'Emergency changes and changes that failed or were rolled back',                         'changes', 8),
('R09', 'Daily report compliance',             'Plans and end-of-day reports submitted by each staff member on working days',           'daily',   9),
('R10', 'Daily activity log',                  'Every daily plan and report item with hours and outcome',                               'daily',  10),
('R11', 'Task status by unit',                 'Open, overdue and completed tasks for each unit and person',                            'tasks',  11),
('R12', 'Audit trail',                         'Logins, record changes, approvals and administration actions',                          'admin',  12);

CREATE TEMPORARY TABLE seed_rr (role_code VARCHAR(40), report_code VARCHAR(10), restriction VARCHAR(20));
INSERT INTO seed_rr VALUES
('unit_head','R01','own_unit'),
('unit_head','R04','own_unit'),
('unit_head','R06','own_unit'),
('unit_head','R09','own_unit'),
('unit_head','R10','own_unit'),
('unit_head','R11','own_unit'),
('service_desk','R01','none'),
('service_desk','R02','none'),
('service_desk','R03','none'),
('district_focal','R01','own_district'),
('district_focal','R02','own_district');

INSERT INTO role_report_access (role_id, report_id, restriction)
SELECT r.id, rp.id, s.restriction
FROM seed_rr s JOIN roles r ON r.code = s.role_code JOIN reports rp ON rp.code = s.report_code;

DROP TEMPORARY TABLE seed_rr;

-- ---------------------------------------------------------------------------
-- SLA targets
-- ---------------------------------------------------------------------------
INSERT INTO sla_policies (priority, name, response_hours, resolve_hours) VALUES
('P1', 'Urgent', 1,  4),
('P2', 'High',   4,  24),
('P3', 'Normal', 8,  72),
('P4', 'Low',    24, 120);

-- ---------------------------------------------------------------------------
-- Ticket categories (kind, name, default unit, default priority)
-- ---------------------------------------------------------------------------
CREATE TEMPORARY TABLE seed_cat (kind VARCHAR(20), name VARCHAR(120), unit_code VARCHAR(20), prio CHAR(2), sort_order SMALLINT);
INSERT INTO seed_cat VALUES
('incident', 'Network or internet connectivity',          'INFRA', 'P2', 1),
('incident', 'OpenCRVS / registration system',            'SYS',   'P2', 2),
('incident', 'Computer or laptop',                        'DESK',  'P3', 3),
('incident', 'Printer or scanner',                        'DESK',  'P3', 4),
('incident', 'Biometric, camera or tablet device',        'DESK',  'P3', 5),
('incident', 'Power, UPS or solar',                       'INFRA', 'P2', 6),
('incident', 'Email or office applications',              'SYS',   'P3', 7),
('incident', 'Security incident (virus, phishing, breach)','CYBER','P1', 8),
('incident', 'Data error or record correction',           'DBA',   'P3', 9),
('incident', 'Other technical issue',                     'DESK',  'P3', 10),
('service_request', 'User account creation',              'SYS',   'P3', 1),
('service_request', 'Password reset or account unlock',   'DESK',  'P2', 2),
('service_request', 'Access or permission change',        'CYBER', 'P3', 3),
('service_request', 'Presentation or event AV support',   'DESK',  'P3', 4),
('service_request', 'Training request',                   'SYS',   'P4', 5),
('service_request', 'Equipment request',                  'DESK',  'P4', 6),
('service_request', 'Software installation',              'DESK',  'P3', 7),
('service_request', 'Report or data extract',             'DBA',   'P3', 8),
('service_request', 'New network point or connectivity',  'INFRA', 'P3', 9),
('service_request', 'Other request',                      'DESK',  'P4', 10);

INSERT INTO categories (kind, name, default_unit_id, default_priority, sort_order)
SELECT c.kind, c.name, u.id, c.prio, c.sort_order FROM seed_cat c LEFT JOIN units u ON u.code = c.unit_code;

DROP TEMPORARY TABLE seed_cat;
