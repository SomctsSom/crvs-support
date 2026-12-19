# CRVS ICT Daily Management System — Architecture

Version 1.0 · ICT Department, Civil Registration and Vital Statistics (CRVS)
Owner: Director of Technology Services · Executive viewer: Registrar General

## 1. Purpose

One system where everything the ICT Department does, and everything other departments and district offices ask of it, is recorded, assigned, tracked and reported:

| Module | What it records | Who uses it |
| --- | --- | --- |
| Support tickets (incidents) | Technical issues from districts and HQ: what happened, where, who reported it, who solved it, how, and how long it took | District staff, all CRVS staff, Service Desk, ICT units |
| Service requests | Work other departments ask ICT for: user account creation, password resets, access requests, presentation and event support, training, equipment, software | All departments, Service Desk, ICT units |
| Change logsheet | Every change to FortiGate, network, databases, GitHub/source code, cyber security controls, servers and applications: advance notice, approval, changed from / changed to, reason, planned and actual times, result, Director verification | Unit heads and ICT staff, Director (approve/verify) |
| Daily plans and reports | Each ICT staff member's plan for the day (what they are going to do) and end-of-day report (what was done, hours, blockers, urgent work) | All ICT staff, unit heads review |
| Tasks | Internal ICT work: directives, follow-ups, project tasks, with owner, due date, status | ICT staff, unit heads, Director |
| Dashboards | Executive dashboard (Registrar General, Director) and personal dashboard (everyone) | All |
| Reports | 12 standard reports with filters and CSV export; access granted per role or per user, optionally limited to one unit or district | Report viewers, unit heads, Director, RG |
| Administration | Users, roles and permission scopes, report grants, departments, units, districts, categories, SLA targets, audit trail | System administrator, Director |

It implements the CRVS FortiGate Change Management Policy, Standard and Procedure (CRVS-ICT-POL/STD/PRO-001), extended to every ICT change area, and supports ISO/IEC 27001:2022 controls A.5.15–5.18 (access control), A.5.24–5.26 (incident management), A.8.15 (logging), A.8.32 (change management) and A.5.37 (documented operating procedures).

## 2. Technology

- PHP 8.1 or later (tested on 8.3), no framework and no Composer packages, so it runs on any hardened LAMP/LEMP server inside the CRVS network without internet access.
- MariaDB 10.11 / 11.x through PDO (`pdo_mysql`), utf8mb4, InnoDB, foreign keys, prepared statements only.
- Server-rendered pages with one stylesheet and one small script. No CDN, so it works on an isolated intranet.
- Time zone: East Africa Time (`Africa/Mogadishu`, UTC+3) for PHP and the database session.

```
public/              web root (index.php front controller, assets)
app/Core/            Database, Router, Auth, Gate (RBAC), Csrf, View, Audit, Notifier, Upload, Refs, Csv, Validator
app/Controllers/     one controller per module
app/Repositories/    all SQL lives here, grouped by module
app/Views/           PHP templates (layout + per-module views)
config/              config.php (copied from config.example.php)
database/            schema.sql, seed.sql
bin/                 install.php (create first admin), seed-demo.php (optional sample data)
storage/             uploads/ and logs/ (outside the web root, not web-served)
```

## 3. Access model: roles, permissions and scopes

Access is granted in three layers.

1. **Roles** group permissions. A user can hold several roles; their rights are the union.
2. **Permissions** name an action (`tickets.view`, `changes.approve`…). Each grant of a permission to a role carries a **scope** that limits which records it reaches:

   | Scope | Reaches |
   | --- | --- |
   | `own` | Records the user created, requested, is assigned to or implements |
   | `unit` | Records belonging to the user's ICT unit (plus `own`) |
   | `district` | Records from the user's district (plus `own`) |
   | `all` | Every record |
   | `granted` | Reports only: the reports explicitly granted to the role or user |

   When a user holds the same permission with several scopes through different roles, the scopes are combined (for example `unit` OR `district`). `all` overrides the rest.

3. **Report grants** decide which reports a user can open. `reports.view` at scope `all` opens every report. At scope `granted` the user sees only reports granted to one of their roles or to them personally. A personal grant can be limited to one unit and/or one district, so a district manager can see the district ticket report for their district only.

Every list, record page, dashboard figure and report query is filtered by the Gate in SQL, never only in the menu.

### Default roles

| Role | Typical holder | Key rights (scope) |
| --- | --- | --- |
| System Administrator | ICT systems admin | Everything (`all`), user and role administration |
| Registrar General | RG | Executive dashboard; view tickets, changes, daily reports, tasks (`all`); all reports. Read-only |
| Director of Technology Services | DTS | Executive dashboard; everything in ICT (`all`); approve and verify changes; review daily reports; manage users and report grants; audit trail |
| Unit Head | Heads of Infrastructure, Cyber Security, Database, Software, Systems | Unit queue (`unit`): view, work and assign tickets; log changes; review the unit's daily reports; assign tasks; reports granted to the role |
| ICT Officer | Engineers and technicians | Work tickets assigned to them (`own`), see the unit queue (`unit`), log changes (`own`), submit daily plans and reports, own tasks |
| Service Desk | Helpdesk agents | Log tickets on behalf of callers; view, triage and assign every ticket (`all`) |
| District Focal Person | District office managers / registrars | Raise issues; see all tickets from their district (`district`) |
| Requester | Any CRVS staff member | Raise issues and service requests; see and follow their own (`own`); confirm or reopen resolutions |
| Report Viewer | Partners, managers, auditors | Only the reports granted to them, optionally limited to a unit or district |

Administrators can create new roles and change any role's permissions and scopes from Administration → Roles, and grant reports to roles or individual users from Administration → Report access.

## 4. Workflows

### 4.1 Support tickets and service requests

```
new ──assign──▶ assigned ──start──▶ in_progress ──▶ resolved ──requester confirms / 3 days──▶ closed
 │                  │                   │  ▲            │
 │                  └──────────────▶ pending_user ──────┘ (user replies)
 │                                                      └──requester reopens──▶ in_progress
 └──▶ rejected / cancelled
```

- Raised from the portal by the requester, or by Service Desk on behalf of a caller (phone, WhatsApp, walk-in, radio, email), recording the caller's name, phone, district and office.
- Category decides the default ICT unit. Priority sets SLA targets (P1 Urgent: respond 1 h, resolve 4 h; P2 High: 4 h / 24 h; P3 Normal: 8 h / 72 h; P4 Low: 24 h / 120 h; editable).
- Every status change, assignment and priority change is written to the ticket timeline with who and when. Comments can be public (requester sees them) or internal.
- Resolution records the solver, resolution text, root cause and resolution code. The requester can rate the support (1–5) and close, or reopen.
- Service requests also carry the date needed and, for training or presentation support, the number of participants and the venue.

### 4.2 Change logsheet

```
draft ──submit (advance notice)──▶ submitted ──approve──▶ approved ──report outcome──▶ completed ──verify──▶ verified
                                      └──reject──▶ rejected                               └──return──▶ returned ──correct──▶ completed
Standard and Emergency changes may be logged directly as completed; Emergency records who approved verbally and when.
```

Mandatory fields follow CRVS-ICT-STD-001 §3: area, category, system/asset, changed from, changed to, reason, planned window, actual start/end, implementer, approver, result, tests and evidence. Normal and Major changes require the advance notice before approval. The Director approves and verifies; the record is locked after verification.

### 4.3 Daily plans and reports

1. Morning: each ICT staff member opens **My day** and lists what they are going to do (items can link to a ticket, change or task, and can be flagged urgent).
2. During the day they add unplanned and urgent work.
3. End of day: they mark each item done / in progress / not started / carried over, record hours and outcome, note blockers, and submit.
4. The unit head (or Director) reviews and comments. Compliance (plans and reports submitted per working day) is reported in R09.

### 4.4 Tasks

Directives and internal work with owner, unit, priority, due date and status (to do, in progress, blocked, done, cancelled), optionally linked to a ticket. Overdue tasks surface on dashboards.

## 5. Reports

| Code | Report | Default access |
| --- | --- | --- |
| R01 | Ticket register | Unit heads (own unit), Service Desk, Director, RG |
| R02 | Tickets by district | Director, RG, district focal persons (own district) |
| R03 | SLA performance by priority | Director, RG |
| R04 | Technician workload and performance | Unit heads (own unit), Director |
| R05 | Service requests by department | Director, RG |
| R06 | Change register (from / to, reason, times, result) | Unit heads (own unit), Director, RG |
| R07 | Change summary by area and result | Director, RG |
| R08 | Emergency, failed and rolled-back changes | Director, RG |
| R09 | Daily report compliance | Unit heads (own unit), Director, RG |
| R10 | Daily activity log | Unit heads (own unit), Director |
| R11 | Task status by unit | Unit heads (own unit), Director, RG |
| R12 | Audit trail | System Administrator, Director |

All reports filter by date range and, where it applies, unit, district, status and category, and export to CSV (formula-injection safe).

## 6. Security controls

| Control | Implementation |
| --- | --- |
| Authentication | Username + password, `password_hash` (bcrypt/argon2 per PHP default), minimum 10 characters, forced change on first login |
| Brute force | Account locked for 15 minutes after 5 failed attempts; every failure audited |
| Sessions | HttpOnly, SameSite=Lax, Secure under HTTPS, strict mode, ID regenerated at login, 30-minute idle and 12-hour absolute timeout |
| CSRF | Per-session token on every POST form, checked with `hash_equals` |
| Injection | PDO with native prepared statements only; output escaped with `htmlspecialchars` |
| Authorisation | Gate check on every route and every record, scope applied in SQL |
| Uploads | 10 MB limit, extension + MIME allow-list (finfo), random file names, stored outside the web root, served only through a permission check with `Content-Disposition: attachment` |
| Headers | Content-Security-Policy `default-src 'self'`, X-Frame-Options DENY, nosniff, Referrer-Policy |
| Audit | Logins, failures, every create, update, status change, approval and admin change, with user, IP, user agent and before/after values |
| Errors | Generic error pages to users; details only in `storage/logs` |

## 7. Data model (summary)

Organisation: `departments`, `units`, `districts`, `users`.
Access: `roles`, `permissions`, `role_permissions(role, permission, scope)`, `user_roles`, `reports`, `role_report_access(role, report, restriction)`, `user_report_access(user, report, unit, district)`.
Work: `tickets`, `categories`, `sla_policies`, `changes`, `daily_reports`, `daily_items`, `tasks`.
Shared: `comments`, `entity_events` (timelines), `attachments`, `notifications`, `audit_log`, `counters` (reference numbers such as INC-2026-00001, SR-, CR-/ECR-, TSK-), `settings`.

Full definitions are in `database/schema.sql`.
