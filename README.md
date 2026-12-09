# Hazri

Hazri is a Laravel-based HRMS. Read [`implement.md`](implement.md), [`plan.md`](plan.md) and [`progress.md`](progress.md) before continuing development.

## Current scope

- Laravel 13 application foundation with administrator-provisioned accounts, secure sessions, role-based permissions and audited user administration.
- Organization setup and employee lifecycle workflows, including encrypted contact fields, private documents/photos, offboarding history and branch-scoped access.
- Employee CSV import/export includes preview, row validation, duplicate detection, sensitive-field permissions and audit events. Salary and bank history use separate permissions, effective dates, encrypted allowances/bank fields and audit logs. Profile print views exclude personal and financial details unless separately authorized.
- Manual attendance supports configured shifts/status categories, dated assignments, staff entry, supervisor review/reopen, retained corrections and monthly reports. Policy values must be configured rather than inferred.
- Leave requests, holiday calendars and advance repayments use branch-scoped approval/event histories. Leave balances, accruals, payroll deductions and advance eligibility are not calculated without owner-confirmed policies.
- Recruitment includes a candidate pipeline, private CVs, employee conversion history, hiring-budget/expense approvals and versioned HR letters with permission-checked PDF downloads.
- Payroll is currently a manual, auditable component ledger: staff enter earning and deduction amounts; the app only totals those explicit entries. The owner approved finalizing manually entered amounts without an explicit policy record. Salary-frequency, attendance, leave, advance, tax, statutory and overtime calculations remain disabled until the organization confirms the rules. Finalized runs are locked; corrections are stored separately.
- Dashboard counts are role- and branch-scoped. Today's attendance summarizes entered records only and does not infer absence from an unmarked employee.
- Web responses receive anti-framing/content-sniffing/referrer/privacy headers and private no-store caching. Session cookies default to Secure when `APP_ENV=production`; verify HTTPS and proxy configuration before deployment.
- ZKTeco K50 and all other biometric device integrations are deferred.
- StackCP by Shadow Hoster is the reported deployment target, but the account's PHP, database and deployment capabilities are not yet verified.

## Local development

Requirements: PHP 8.3 or later, Composer, Node.js/npm and a database. `.env.example` currently defaults to SQLite for local setup and automated tests.
The example environment keeps `APP_DEBUG=false` by default. If detailed errors are needed, enable debug only in a local development environment; never expose debug pages publicly.

```bash
composer install
cp .env.example .env
touch database/database.sqlite
php artisan key:generate
php artisan migrate --seed
php artisan hazri:admin
npm install
npm run build
php artisan serve
```

The admin command prompts for account details and a password; there is no public registration route. Never reuse development credentials in production.

Super administrators can create accounts, assign roles, and activate or deactivate access from User management. New accounts receive a password setup link; local mail is logged by Laravel, so inspect `storage/logs` during development. Configure and verify a mail provider before production.

To create an account directly from Terminal (including an additional super-admin when local mail is unavailable), run `php artisan hazri:user --name="Full Name" --email="user@example.com" --role=super-admin`. The command prompts for the password without echoing it. Use an existing web role; employee-access roles also require selecting active branches.

The example environment uses SQLite for a simple start. This development checkout is configured for a local, database-scoped MySQL account. Automated tests are pinned to in-memory SQLite so they cannot reset the application database; do not override this isolation.

Employee personal and emergency contact fields are encrypted with Laravel's application key. Back up `APP_KEY` securely and keep it stable; existing encrypted records cannot be read after key loss or rotation without a planned re-encryption procedure.

To enter employee records, first create a branch, department and designation under Organization. Organization managers can edit these settings and deactivate or reactivate them; deactivation retains employee references and history while preventing new employees from using inactive settings. Assign one or more branches to branch-scoped users in User management. HR Admin and Super Admin have organization-wide employee access; other employee readers see only assigned branches.

Employee documents accept PDF/JPG/PNG uploads up to 10 MB and are stored on the private `employee_private` disk, outside the public storage link. Photos are also private. Document/photo viewing, uploading and archiving have separate permissions; reads and changes are audited. Include `storage/app/private/employee-documents` and `storage/app/private/employee-photos` in protected backups, and do not move either under the public web root.

Employee CSV import is limited to 250 rows and 2 MiB per file. It validates a preview before any records are created; duplicate IDs and invalid/inaccessible organization references are reported by row. Only valid rows can be committed, and the error report does not include imported personal data. CSV exports follow the viewer's branch scope; personal contact fields require additional sensitive-view and sensitive-export permissions. Sensitive contact, salary and bank fields on printed profiles require separate print permissions. Offboarding records preserve history, close/cancel shift assignments and disable linked accounts; rehire reuses the employee identity.

Attendance has no seeded status categories or workdays. An authorized administrator must configure each branch's shift schedule and attendance labels. The app does not infer lateness, absence, overtime, holidays or missing attendance; “no manual entry” is not an absence. Shift grace/break values are stored as configured data only and are not used to calculate results.

## Checks

```bash
php artisan test
vendor/bin/pint --test app database routes tests
npm audit
npm run build
```

Automated tests are pinned to in-memory SQLite so they cannot reset the local or production MySQL database.

Production deployment must wait until the StackCP PHP/database versions, SSH/Composer, cron and document-root capabilities are confirmed. Keep the Laravel application, `.env`, storage and private uploads outside the public web root where the hosting layout allows; serve only Laravel's `public` directory. Automated payroll rules and ZKTeco/device integration remain deferred; device integration is explicitly out of current scope.
