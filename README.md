# CRVS ICT Daily Management System

One system for everything the CRVS ICT Department does and everything others ask of it:

- **Support tickets**: technical issues from districts and HQ, with the district, office, device, who reported it, who solved it, how, the root cause and the time taken.
- **Service requests**: user account creation, password resets, access, presentation and event support, training, equipment, software and data extracts, from any department.
- **Change logsheet**: every change to FortiGate, network, databases, GitHub/source code, cyber security, servers and applications. It records the advance notice, approval, changed from, changed to, reason, planned and actual times, result, and verification by the Director (CRVS-ICT-POL/STD/PRO-001).
- **Daily plans and reports**: each ICT officer's plan for the day, urgent and unplanned work, hours, outcomes and blockers, reviewed by unit heads.
- **Tasks**: directives and internal work, with an owner, due date and status.
- **Dashboards**: an executive dashboard for the Registrar General and Director, and a personal dashboard for everyone.
- **Reports**: 12 standard reports with CSV export. Access is granted per role or per person, and a grant can be limited to one unit or district.
- **Access**: role- and scope-based. Each permission is granted at the scope own, unit, district, all, or granted reports only.
- **Audit trail and notifications**: sign-ins, record changes, approvals and downloads are logged, and users get in-app notifications.

See `docs/ARCHITECTURE.md` for the design, workflows and security controls.

## Requirements

| Component | Version |
| --- | --- |
| PHP | 8.1 or later, with `pdo_mysql`, `mbstring`, `fileinfo`, `json` |
| Database | MariaDB 10.11 or 11.x (MySQL 8 also works) |
| Web server | Apache 2.4 (mod_rewrite) or Nginx + PHP-FPM |
| Internet | Not needed. No CDN, no Composer packages |

The system was tested on PHP 8.3 and MariaDB 10.11. It uses no features specific to 10.11, so it runs on MariaDB 11.

## Installation

### 1. Copy the files

Copy the files to the server, for example `/var/www/crvs-ict-dms`. Only the `public/` folder is served to browsers.

### 2. Create the database and a limited user

```sql
CREATE DATABASE crvs_ict CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'crvs_ict'@'localhost' IDENTIFIED BY 'a-long-random-password';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE TEMPORARY TABLES ON crvs_ict.* TO 'crvs_ict'@'localhost';
FLUSH PRIVILEGES;
```

### 3. Load the schema and reference data

Run these with an administrative database account:

```bash
mariadb -u root -p crvs_ict < database/schema.sql
mariadb -u root -p crvs_ict < database/seed.sql
```

### 4. Configure

```bash
cp config/config.example.php config/config.php
chmod 640 config/config.php
```

Edit `config/config.php`:
- Set the database password.
- Set `base_path` if the app is served under a sub-path such as `/ictdms`.
- Set `'https' => true` once the site has a TLS certificate.

### 5. Set permissions

```bash
chown -R root:www-data /var/www/crvs-ict-dms
chown -R www-data:www-data /var/www/crvs-ict-dms/storage
chmod -R 750 /var/www/crvs-ict-dms/storage
```

### 6. Configure the web server

Point the document root at `public/`.

Nginx:

```nginx
server {
    listen 443 ssl;
    server_name ictdms.crvs.local;
    root /var/www/crvs-ict-dms/public;
    index index.php;
    client_max_body_size 12m;
    location / { try_files $uri /index.php?$query_string; }
    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ /\. { deny all; }
}
```

Apache: set `DocumentRoot /var/www/crvs-ict-dms/public` and `AllowOverride All` so that `public/.htaccess` works.

### 7. Create the first administrator

```bash
php bin/install.php --username=sysadmin --name="System Administrator" --email=sysadmin@example.org
```

This prints a temporary password. Sign in and change it.

### 8. Schedule the hourly job

The job closes resolved tickets the requester has not answered within the configured number of days, and reminds staff who have not sent their daily plan by the cut-off time.

```cron
5 * * * * www-data php /var/www/crvs-ict-dms/bin/auto-close.php >> /var/www/crvs-ict-dms/storage/logs/cron.log 2>&1
```

### 9. Set up the organisation

Go to **Administration → Lists and settings** and enter:
- the 18 district offices,
- the departments,
- the ICT units and their unit heads,
- the ticket categories,
- the SLA targets,
- the working days.

Then create users in **Administration → Users**. A user's ICT unit and district decide what the "own unit" and "own district" scopes reach.

### Optional: demo data for training

Use this on a test database only:

```bash
php bin/seed-demo.php --yes     # one user per role, password Demo-pass-2026
```

To try it on a laptop:

```bash
php -S 127.0.0.1:8080 -t public bin/dev-router.php
```

## Roles and default access

| Role | Who | What they can do |
| --- | --- | --- |
| System Administrator | ICT systems admin | Everything, including roles and settings |
| Registrar General | RG | Executive dashboard, read-only view of all tickets, changes, daily reports and tasks, all reports |
| Director of Technology Services | DTS | Everything in ICT; approves and verifies changes; reviews daily reports; manages users and report access; audit trail |
| Unit Head | Heads of Infrastructure, Cyber Security, Database, Software, Systems | Their unit's queue: view, work and assign tickets; log changes; review the unit's daily reports; assign tasks; unit-limited reports |
| ICT Officer | Engineers and technicians | Work tickets assigned to them, see the unit queue, log changes, daily plan and report, own tasks |
| Service Desk | Helpdesk | Log tickets for callers (phone, WhatsApp, walk-in, radio); view, triage and assign all tickets |
| District Focal Person | District office managers | Raise issues; see every ticket from their district; district-limited reports |
| Requester | Any CRVS staff | Raise issues and service requests; follow, comment on, confirm or reopen their own |
| Report Viewer | Partners, auditors, managers | Only the reports granted to them, optionally limited to a unit or district and with an expiry date |

**Changing access.** Change any role's permissions and scopes in **Administration → Roles and scopes**, or create new roles there (for example a CAB Member with `changes.approve`). Grant reports in **Administration → Report access**, by role or to a named person. A person's grant can be limited to one unit or district and can carry an expiry date.

**Built-in safeguards:**
- Nobody can approve or verify a change they requested or implemented.
- Only a System Administrator can grant the System Administrator role.
- Scopes are applied in the database query for every list, record, dashboard figure and report.

## Security

- **Passwords and sign-in:** passwords are hashed with PHP's `password_hash`; the account locks for 15 minutes after 5 failed attempts; users must change their password at first sign-in.
- **Sessions:** cookies are HttpOnly and SameSite, and also Secure under HTTPS. Sessions end after 30 minutes idle or 12 hours in total.
- **Forms and queries:** every form carries a CSRF token, and every query uses a native prepared statement.
- **Page protection:** responses send a Content-Security-Policy that allows no inline scripts or styles, plus `X-Frame-Options: DENY` and `nosniff`.
- **Uploads:** files are checked against an extension and MIME allow-list, limited to 10 MB, stored outside the web root under random names, and downloadable only after a permission check.
- **Audit trail:** it records sign-ins, failures, every change, approval, export and download. It cannot be edited from the application.

**Backups:** back up the database and `storage/uploads/` every night, for example with `mariadb-dump --single-transaction crvs_ict`.

## Project layout

```
public/            web root: index.php, assets/app.css, assets/app.js
app/Core/          Database, Router, Auth, Session, Gate (roles + scopes), Csrf, Audit, Notifier, Upload, Csv, Labels
app/Controllers/   Tickets, Changes, Daily, Tasks, Dashboard, Reports, Users, Roles, Admin
app/Repositories/  SQL per module, report engine
app/Views/         templates
database/          schema.sql, seed.sql
bin/               install.php, auto-close.php, seed-demo.php, dev-router.php
docs/              ARCHITECTURE.md
storage/           uploads/, logs/, sessions/ (writable by the web server, never served)
```

## Testing performed

The following were exercised against PHP 8.3 and MariaDB 10.11:

- **Page access:** every page, as all 9 roles, to confirm the expected 200 or 403/404 response and no server errors.
- **Workflows:** 49 end-to-end workflow checks:
  - a district issue raised, assigned, worked, resolved, rated and reopened, plus a service request;
  - scope isolation between districts, units and requesters;
  - the full change lifecycle, with self-approval blocked and emergency logging;
  - daily plan, report and review;
  - tasks;
  - report grants limited to one district;
  - CSV export and CSRF rejection.
- **Administration:** 27 administration checks, covering the forced password change, password policy, users, the role matrix, lists, SLA, report grants, lockout, unlock and the auto-close job.
