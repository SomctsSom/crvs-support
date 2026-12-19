# CRVS Support deployment

Local project: `/home/dev/projects/crvs/support` in Ubuntu-22.04.
Run `./bin/start-local.sh`, then open http://localhost:8092.
The local MySQL database is `crvs_support_local`; connection details are in the ignored `config/config.php`.
The local database contains demo records. Demo logins use `Demo-pass-2026`.
The administrator is `baargeel`, with the `super_admin` role.

The interface uses a horizontal navigation bar, permission-aware dropdown menus,
white panels and pale accent colors. Native details controls remain usable without JavaScript.

Production is served at https://support.crvs.gov.so.
SSH alias: `crvs-server` (configured in the Windows SSH client).
Public files: `/home/u609641177/domains/support.crvs.gov.so/public_html`.
Application releases, configuration, and uploads live outside the public web root
in the sibling `support-app` directory. Its `current` symlink selects a release.
The production database schema and reference data were imported by the owner.
Deployment does not re-import schema, seeds, demo accounts, or local database contents.
Configuration and runtime storage are shared across releases, with restricted permissions.
The super administrator must change the initial password at first production sign-in.

Local verification: all 77 PHP files passed syntax checks; 41 HTTP assertions passed,
covering 19 administrator pages, 12 reports, password change, CSRF, role isolation,
and support-ticket creation. Browser checks verified the light theme and horizontal dropdowns.

Production verification: HTTPS login returns 200, the `baargeel` credentials authenticate
and enforce the first password change, and both CSS/JavaScript assets return 200.
All 25 owner-imported production tables were preserved; no demo users were deployed.
The former placeholder is backed up outside the web root in `support-app/backups/`.
The live browser is left on the password setup screen for the owner to complete.
