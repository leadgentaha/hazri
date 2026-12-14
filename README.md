# Hazri

Hazri is a Laravel-based HRMS. Read [`implement.md`](implement.md), [`plan.md`](plan.md) and [`progress.md`](progress.md) before continuing development.
For production prerequisites and the gated deployment procedure, see [`deployment.md`](deployment.md).

## Current scope

- Laravel 13 application foundation with administrator-provisioned accounts, secure sessions, role-based permissions and audited user administration.
- Organization setup and employee lifecycle workflows, including encrypted contact fields, private documents/photos, offboarding history and branch-scoped access.
- Employee CSV import/export includes preview, row validation, duplicate detection, sensitive-field permissions and audit events. Salary and bank history use separate permissions, effective dates, encrypted allowances/bank fields and audit logs. Profile print views exclude personal and financial details unless separately authorized.
- Manual attendance supports configured shifts/status categories, dated assignments, staff entry, supervisor review/reopen, retained corrections and monthly reports. Policy values must be configured rather than inferred.
- Leave requests, holiday calendars and advance repayments use branch-scoped approval/event histories. Leave balances, accruals, payroll deductions and advance eligibility are not calculated without owner-confirmed policies.
- Recruitment includes a candidate pipeline, private CVs, employee conversion history, hiring-budget/expense approvals and versioned HR letters with permission-checked PDF downloads.
- Payroll supports manual lines and, for one-month draft periods, a Calculate action that adds basic salary, allowances and deductions for off days beyond the monthly allowance, days before joining and late arrivals. Rules are set per branch on the Payroll page (defaults confirmed by the owner on 2026-12-12: salary covers 30 days including 4 allowed off days per month; off days beyond that are deducted at basic ÷ 30; every 3 lates = 1 day with late deduction On/Off; manual adjustments are kept on recalculation). Advance, tax, statutory and overtime calculations remain disabled until the organization confirms the rules. Finalized runs are locked; corrections are stored separately.
- Dashboard counts are role- and branch-scoped. Today's attendance summarizes entered records only and does not infer absence from an unmarked employee.
- Web responses receive anti-framing/content-sniffing/referrer/privacy headers and private no-store caching. Session cookies default to Secure when `APP_ENV=production`; verify HTTPS and proxy configuration before deployment.
- ZKTeco K50 and all other biometric device integrations are deferred.
- StackCP by Shadow Hoster was inspected on 2026-12-10. Web PHP 8.4 and owner-verified CLI PHP 8.3.37 with Composer 2.11.3 are available. The owner-authorized `hr.tahafaisal.me` subdomain, its empty `hazri/public` document root, and a separate empty Hazri database are provisioned; no application or employee data is uploaded. Database version, SMTP delivery, web-SAPI extension parity, and a tested off-account backup/restore remain unverified. The Web Hosting Basic package is a shared environment located in the UK; the owner chose this package, and data-residency requirements still need review. See [`deployment.md`](deployment.md).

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

The admin command prompts for account details and a password; there is no public registration route.

**Test login (not production).** Outside production, `php artisan migrate --seed` (or `php artisan db:seed --class=TestAdminSeeder`) creates one fixed super-admin for testing: `admin@hazri.test` / `Hazri@12345`. Running it again resets that account's password and role. It is never created when `APP_ENV=production`; on a live server, create real accounts with `php artisan hazri:admin` instead.

To try the app with fictional data, point a separate empty database at it (for example `DB_CONNECTION=sqlite DB_DATABASE=/path/to/demo.sqlite`), run `php artisan migrate` and `php artisan db:seed --class=DemoDataSeeder`, then sign in with the test login above. The seeder refuses to run in production or on a database that already has employees. Never reuse development credentials in production.

Super administrators can create accounts, assign roles, and activate or deactivate access from User management. New accounts receive a password setup link; local mail is logged by Laravel, so inspect `storage/logs` during development. Configure and verify a mail provider before production.

To create an account directly from Terminal (including an additional super-admin when local mail is unavailable), run `php artisan hazri:user --name="Full Name" --email="user@example.com" --role=super-admin`. The command prompts for the password without echoing it. Use an existing web role; employee-access roles also require selecting active branches.

The example environment uses SQLite for a simple start. This development checkout is configured for a local, database-scoped MySQL account. Automated tests are pinned to in-memory SQLite so they cannot reset the application database; do not override this isolation.

Employee personal and emergency contact fields are encrypted with Laravel's application key. Back up `APP_KEY` securely and keep it stable; existing encrypted records cannot be read after key loss or rotation without a planned re-encryption procedure.

To enter employee records, first create a branch, department and designation under Organization. Organization managers can edit these settings and deactivate or reactivate them; deactivation retains employee references and history while preventing new employees from using inactive settings. Assign one or more branches to branch-scoped users in User management. HR Admin and Super Admin have organization-wide employee access; other employee readers see only assigned branches.

Employee documents accept PDF/JPG/PNG uploads up to 10 MB and are stored on the private `employee_private` disk, outside the public storage link. Photos are also private. Document/photo viewing, uploading and archiving have separate permissions; reads and changes are audited. Include `storage/app/private/employee-documents` in protected backups, and do not move it under the public web root.

Employee CSV import is limited to 250 rows and 2 MiB per file. It validates a preview before any records are created; duplicate IDs and invalid/inaccessible organization references are reported by row. Only valid rows can be committed, and the error report does not include imported personal data. CSV exports follow the viewer's branch scope; personal contact fields require additional sensitive-view and sensitive-export permissions. Sensitive contact, salary and bank fields on printed profiles require separate print permissions. Offboarding records preserve history, close/cancel shift assignments and disable linked accounts; rehire reuses the employee identity.

Attendance has no seeded status categories or workdays. An authorized administrator must configure each branch's shift schedule and attendance labels. Attendance screens do not infer absence. Payroll calculation does: a day with no entry counts as an off day and a check-in after shift start plus grace minutes counts as late, following each branch's payroll rules. Overtime is not calculated.

## Checks

```bash
php artisan test
vendor/bin/pint --test app database routes tests
npm audit
npm run build
```

Automated tests are pinned to in-memory SQLite so they cannot reset the local or production MySQL database.

Production deployment must wait until the StackCP PHP/database versions, SSH/Composer, cron and document-root capabilities are confirmed. Keep the Laravel application, `.env`, storage and private uploads outside the public web root where the hosting layout allows; serve only Laravel's `public` directory. Automated payroll rules and ZKTeco/device integration remain deferred; device integration is explicitly out of current scope.
