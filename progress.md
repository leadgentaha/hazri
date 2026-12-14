# Hazri Progress Log

## Current overall status

- **Status:** In progress
- **Current phase:** Local development continues alongside Phase 10 preflight (production deployment blocked; Phase 5 remains deferred)
- **Project state:** Phases 1–4 and 8 are complete. Phase 6 leave-balance policy and Phase 7 automated payroll rules remain pending owner confirmation. Phase 9 has database-backed dashboards and local checks; performance-scale, accessibility, backup-restore and formal security reviews are still outstanding. Deployment is not being performed.
- **Sequence date:** 2026-12-10

## Phase 10 preflight

- Added `deployment.md` with host capability gates, safe release/environment setup, first-install commands, upgrade/rollback guidance, private-file backup/restore requirements, smoke checks, and handover evidence.
- Added a feature test for the built-in `/up` liveness endpoint; it does not imply database, mail, storage, backup, or production health.
- Fixed the HR letters index Blade parse error caused by nested echo syntax in its literal placeholder examples; added a regression test that renders the page and checks the placeholders remain literal.
- Confirmed the repository currently has no application-specific scheduled task or queued job classes. Reassess cron/worker needs when such work is added.
- Production deployment remains blocked by unverified database/mail/web-SAPI configuration, missing restore evidence, and incomplete Phase 9 operational evidence. The owner chose the existing shared package; its isolation risk and UK data-residency implications remain documented.
- 2026-12-10: With the owner's authorization, inspected the StackCP account read-only and signed out. Verified Web Hosting Basic on shared Linux in London, web PHP 8.4 (8.3–8.6 selectable), SSH enabled with no keys configured, Scheduled Tasks available, editable document roots, `tahafaisal.me` attached with wildcard SSL, and manual file/database backups downloadable for 12 hours. The requested `hr.tahafaisal.me` subdomain is not present; its parent domain's package-wide Force HTTPS setting is disabled.
- 2026-12-10: The panel shows unlimited web space and bandwidth, unlimited database count, but a 1 GB per-database quota; one existing database is present and must not be reused. No database server version or SMTP delivery was verified. No prior backups exist. The hosting package shares its execution environment with multiple other sites and is located in the UK; the owner chose the existing package, and data-residency requirements still need review.
- 2026-12-10: During the initial inspection no hosting settings were changed. Do not put the Laravel project under the current `tahafaisal` public document root; keep its private root outside it and point only the subdomain to `public/`.
- 2026-12-10: Owner registered an SSH public key and successfully ran read-only checks from their Mac. CLI PHP 8.3.37 and Composer 2.11.3 are available. The listed CLI modules include `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `fileinfo`, `dom`, `gd`, and `zip`; verify web-SAPI extension parity and Composer platform requirements on the release. The private key and passphrase were not shared.
- 2026-12-10: With explicit authorization, created `hr.tahafaisal.me` under the existing shared package, mapped it to `hazri/public`, and created the `hazri` and `hazri/public` directories at the account home level. Both directories are empty; no code or employee data was uploaded.
- 2026-12-10: Created a separate empty database using the `hazrihrms` label; the hosting panel adds a suffix and generates a password. The existing database was not modified. The owner must set/reset the dedicated database password in StackCP and store it privately; no database secret was added to project files or shared in chat.
- 2026-12-10: Owner confirms the dedicated database password has now been changed and stored privately; no secret was shared. A request to `https://hr.tahafaisal.me` validates TLS but returns HTTP 403, and plain HTTP also returns 403 without redirecting. The document root is empty, so this is not an application health check. Configure and verify an HTTPS redirect scoped to this subdomain (do not toggle the package-wide setting), confirm the database server version, and test the connection during deployment.
- 2026-12-10: Owner reports phpMyAdmin 5.2.3 (admin UI) and confirms `SELECT VERSION()` returns `10.11.19-MariaDB-log`. The server version is now verified; application database connectivity still needs to be tested during deployment.
- 2026-12-10: Created `compare.md` as a read-only feature inventory and comparison request for the owner's separate Claude-built HRMS. The owner will return that agent's evidence-based gap list before additional feature priorities are selected.
- 2026-12-10: Started local Laravel (`127.0.0.1:8000`) and Vite (`127.0.0.1:5173`). `/up` and `/login` respond, Vite CSS/JS are served, and the full test suite passes: 71 tests / 598 assertions.
- 2026-12-10: Owner requested continued feature development and a running local server. Started Laravel on `127.0.0.1:8000` and Vite on `127.0.0.1:5173`; `/up` and `/login` return/render successfully and Laravel loads Vite CSS/JS. Full suite passed: 71 tests, 598 assertions. Next: owner to prioritize the next new feature; policy-dependent leave balance and automated payroll calculations remain blocked on confirmed business rules.

## Completed work

- 2026-12-08: Read and interpreted `implement.md`.
- 2026-12-08: Confirmed the workspace initially contains no application files beyond `implement.md`.
- 2026-12-08: Created `plan.md` with exactly 10 major implementation phases.
- 2026-12-08: Created this progress log and recorded the Step 1 baseline.
- 2026-12-08: Performed local tool discovery.
- 2026-12-08: Checked for Homebrew, Docker and common PHP/runtime managers. None is currently available.
- 2026-12-08: Owner requested help installing the local environment; StackCP account capabilities remain to be verified.
- 2026-12-08: Owner identified StackCP by Shadow Hoster as the hosting target and explicitly deferred ZKTeco K50 integration.
- 2026-12-08: Replaced biometric-first attendance scope with manual staff entry, supervisor review and auditable correction history.
- 2026-12-08: Kept the original 10-phase roadmap; Phase 5 is marked Deferred and excluded from current implementation.
- 2026-12-08: Confirmed macOS 26.5.2 on Apple Silicon and Apple Command Line Tools are installed. Homebrew is not installed.
- 2026-12-08: Updated `implement.md` and `plan.md` for manual attendance checking and deferred all ZKTeco/device work; documented StackCP as reported but not yet verified.
- 2026-12-08: Downloaded the official Homebrew Apple Silicon installer package; Apple signature and notarization checks passed.
- 2026-12-08: Homebrew installation was attempted using the secure admin prompt but the prompt was cancelled; the package was not installed. Owner chose to install Homebrew themselves.
- 2026-12-09: Implemented Phase 6 branch-scoped leave requests/types, holiday records, advance approvals/disbursement and explicit repayments with retained events. No leave balances, accruals, advance caps or inferred payroll deductions are calculated.
- 2026-12-09: Implemented Phase 8 recruitment pipeline, private CV storage, interview history, employee conversion, budget/expense approvals and versioned letters. Added server-generated PDF letter downloads with salary-view/print permission checks.
- 2026-12-09: Added Phase 7 manual payroll ledger with encrypted salary/reviewed-attendance snapshots, manually entered earning/deduction components, separate review/approval/finalization, payment recording, immutable finalized totals, separate adjustments and salary-slip PDFs. No unconfirmed payroll formula is enabled.
- 2026-12-09: Added role/branch-scoped database dashboard summaries for employee distribution, entered attendance, leave/advance queues, candidate pipeline, hiring budgets and payroll statuses. Unmarked attendance is not inferred as absence.
- 2026-12-09: Added pagination for payroll periods and payroll items; employee lookup uses branch-scoped employee code rather than loading the full employee directory into the payroll page.
- 2026-12-09: Qualified `Employee::visibleTo()` branch filters so joins cannot make `branch_id` ambiguous; dashboard department aggregates now reuse the shared scope.
- 2026-12-09: Removed an employee-directory N+1 by eager-loading each visible department's branch label.
- 2026-12-09: Added a synthetic 10,000-employee query-plan test; SQLite selects the existing branch/status/archive composite index for a branch-scoped active-employee count.
- 2026-12-09: Extended the synthetic directory test to verify branch-scoped page 2 results; added and tested an authenticated-layout skip link that is keyboard-focusable.
- 2026-12-09: Added web response security headers and private no-store caching; session cookies default to Secure under production environment configuration. Set `.env.example` to `APP_DEBUG=false` by default.
- 2026-12-09: Owner confirmed that manually entered payroll component amounts may be finalized without an explicit policy record. Automated payroll calculations remain disabled until policy rules are supplied.
- 2026-12-09: Applied all ten pending additive migrations to the local MySQL development schema; the previously missing manual-attendance tables now exist.
- 2026-12-08: Owner installed Homebrew 7.0.20 at `/opt/homebrew/bin/brew`.
- 2026-12-08: Installed PHP 8.6.0, Composer 2.11.3, Node.js 26.14.0 and npm 11.21.3 with Homebrew.
- 2026-12-08: Verified the toolchain after loading `brew shellenv`; PHP reports `pdo_mysql`.
- 2026-12-08: Owner added Homebrew shell environment to `/Users/mac/.zprofile`; `brew --version` now succeeds in interactive zsh.
- 2026-12-08: Installed local MySQL 8.4.13 LTS. Homebrew initializes its local root account without a password; application connections must use a separate database-scoped account.
- 2026-12-08: Confirmed StackCP plan details are unknown for PHP/database versions, SSH/Composer, cron and document-root control; these remain deployment blockers.
- 2026-12-08: Composer resolved Laravel 13.45.0 and Laravel skeleton v13.11.0 for local PHP 8.6; the framework's package constraints include PHP ^8.3.
- 2026-12-08: Successfully scaffolded Laravel 13.11.0 in a temporary staging directory. Composer dependencies installed, app key generated, default SQLite migrations ran, and Composer reported no security vulnerability advisories.
- 2026-12-08: Integrated the Laravel scaffold into the project root without overwriting `implement.md`, `plan.md` or `progress.md`; omitted generated vendor files and generic Boost agent instruction files.
- 2026-12-08: Changed project package identity to `hazri/hrms`, set application name to Hazri and default application timezone to configurable `Asia/Karachi`.
- 2026-12-08: Project Composer validation passed, locked dependencies installed, local APP_KEY generated, baseline tests passed (2/2), npm audit found 0 vulnerabilities, and Vite production build succeeded.
- 2026-12-08: Completed the Step 1 audit with local architecture documented and StackCP uncertainties explicitly gated; began Phase 2 locally.
- 2026-12-08: Evaluated authentication/permission package compatibility. Current Laravel Fortify requires Illuminate 12 and is incompatible with Laravel 13; do not install it. Spatie Permission 8.6.0 is MIT-licensed and supports PHP ^8.3 with Illuminate 12/13.
- 2026-12-08: Installed `spatie/laravel-permission` 8.6.0 and ran `composer audit`; no known security advisories were reported.
- 2026-12-08: Implemented login/logout, normalized email login, five-attempt per-email/IP throttling, inactive-user denial, server-side role checks, initial roles/permissions and an honest empty-state dashboard.
- 2026-12-08: Added the requested `read-only-attendance-updater` role: read access across modules plus attendance create/update only; no employee edits, payroll approvals or role administration.
- 2026-12-08: Added `is_active` to user records and made the default application timezone configurable with `Asia/Karachi`.
- 2026-12-08: Foundation checks passed after formatting: 8 tests / 36 assertions, Pint, and Vite production build. Composer audit reported no known advisories; npm audit reported 0 vulnerabilities.
- 2026-12-08: Added the interactive `hazri:admin` CLI command to create the first super administrator with validated identity, confirmed 12+ character password, hashed storage and duplicate-admin protection; no public registration is exposed.
- 2026-12-08: Expanded foundation tests to cover secure first-admin creation and duplicate prevention. Current suite passes 10 tests / 40 assertions; Pint and Composer validation pass; Composer audit reports no advisories.
- 2026-12-08: Started the local app for browser verification and confirmed the login page renders with accessible labels and usable controls; stopped the test server afterward.
- 2026-12-08: Reinitialized the generated local SQLite database so it matches the updated user schema. The first role seed exposed a stale permission-cache issue; added cache invalidation between permission and role creation, and `php artisan db:seed` now succeeds with all migrations applied.
- 2026-12-08: Implemented password reset request and token-confirmed password update using Laravel's password broker, 12-character minimum, inactive-account suppression, request throttling and the same response for known/unknown emails.
- 2026-12-08: Password reset tests pass, including token reset and email-enumeration behavior. Current feature suite passes 13 tests / 53 assertions; Pint, Vite build and Composer audit pass.
- 2026-12-08: Added permission-gated user listing/search, account creation with random unusable initial password and password-setup email, multi-role assignment, activation/deactivation and audit events for account changes. Self-deactivation/role changes are blocked, and the last active super administrator cannot be removed or deactivated.
- 2026-12-08: Deactivation invalidates password-reset tokens; a previously issued token cannot reset an inactive account. Applied the audit-log migration and re-seeded roles in the local SQLite database.
- 2026-12-08: Full suite passes 20 tests / 88 assertions; Pint, Vite production build, Composer audit and user-management route checks pass.
- 2026-12-08: Started the local MySQL 8.4 service; created a dedicated `hazri_hrms_local` database and an app account limited to that database. Updated the ignored local `.env` with a generated credential and restricted its file permissions.
- 2026-12-08: Applied all migrations and seeded roles/permissions on MySQL. The full suite passes against both SQLite in-memory and the isolated MySQL database: 20 tests / 88 assertions in each environment.
- 2026-12-08: The requested administrator email was already present as an active super administrator, so no duplicate account or password change was made. Restarted the local Laravel server on `127.0.0.1:8000`; `/login` returned HTTP 200 and the shared browser restored the authenticated dashboard.
- 2026-12-08: Marked Phase 2 complete after authentication, permissions, responsive shell, account lifecycle, password recovery, test coverage and SQLite/MySQL verification.
- 2026-12-08: Began Phase 3. Added branch, department, designation, user-branch scope and employee tables/relationships with indexes, foreign keys, uniqueness constraints and audit events.
- 2026-12-08: Added organization setup screens, server-side employee search/filter/pagination, employee create/profile/edit/status/archive workflows and audit logging. Employee scope is enforced on list, profile, edit, update and archive requests; branch-scoped users must be assigned branch IDs during account creation/role changes.
- 2026-12-08: Added independent `employees.sensitive.view` protection for contact fields. Employee personal and emergency contact values are Laravel-encrypted at rest; sensitive profile views are audited. HR Admin has explicit sensitive-view permission; other roles do not receive it by default.
- 2026-12-08: Added validation and tests for duplicate employee codes, branch/dept mismatches, manager branch/status and reporting-cycle checks, archive history, branch isolation, sensitive data boundaries, encrypted storage and organization authorization.
- 2026-12-08: Employee list/profile/edit queries now select only permitted columns for users without sensitive-field access. Employee contact encryption migration encrypts any existing values when applied and decrypts them safely when rolled back.
- 2026-12-08: Added `hazri:user` for secure CLI provisioning of additional accounts with an existing role, hidden password confirmation, branch assignment for employee-access roles and an audit event. Its focused command tests pass.
- 2026-12-08: A MySQL-backed feature-test run targeted the local application database and reset its user records. Re-seeded local roles; confirmed the database currently has 7 web roles and no user records. The requested account was not partially created.
- 2026-12-08: Pinned `phpunit.xml` database environment variables and added `tests/bootstrap.php` to force tests to in-memory SQLite. A regression test verifies the override even when the shell sets `DB_CONNECTION=mysql`.
- 2026-12-08: The owner must recreate the first Super Admin in Terminal using `php artisan hazri:admin --name="Taha Faisal" --email="tahafaisal@gmail.com"` and enter a new password at the hidden prompt. Roles are seeded in the configured local database.
- 2026-12-08: After the test-isolation fix, the complete SQLite suite passes: 36 tests / 165 assertions, including the isolation regression. Pint passes; prior Vite build and Composer audit remain clear.
- 2026-12-08: Added private employee-document storage with PDF/JPG/PNG MIME and extension validation, a 10 MiB size cap, generated UUID storage names, metadata, branch-scoped download authorization, separate view/manage/archive permissions, download/upload/archive audit events and retained archive history.
- 2026-12-08: Added a permission-gated employee-profile upload/list/download/archive UI and documented the private disk/backup boundary. Focused employee document tests pass, including mismatched extension, unsupported MIME, oversized upload, denied permissions and branch-scope cases.
- 2026-12-08: Verified the complete suite after this work: 40 tests / 207 assertions on isolated in-memory SQLite. Pint passes for changed PHP files, and `npm run build` succeeds; the only output is the existing optional Fontaine notice.
- 2026-12-08: Added audited editing and activation/deactivation for branches, departments and designations. Updates validate unique identifiers/names; deactivation retains employee references and blocks new employee records from using inactive settings.
- 2026-12-08: Full suite now passes: 42 tests / 243 assertions on isolated in-memory SQLite. Organization-focused feature tests and Pint pass.
- 2026-12-08: Added private employee photo upload/view, an encrypted employment-event history, deliberate offboarding/rehire, optional user-account linkage and inactive-account middleware. HR permissions are granular; employee account credentials remain disabled on rehire pending separate review.
- 2026-12-08: Added employee CSV exports with branch scope, formula-cell neutralization, streamed row batching and audit records. Sensitive email/phone export requires both sensitive-view and sensitive-export permissions.
- 2026-12-08: Added authorized printable employee profiles; personal/emergency fields are omitted unless the user has both sensitive-view and sensitive-print permissions. Sensitive print events are audited.
- 2026-12-08: Added encrypted, owner-bound CSV import previews with a 2 MiB/250-row bound, branch/reference checks, duplicate detection, valid-row-only commit, one-time transaction processing and a row error report that omits imported data. Optional PII columns are explicitly ignored on import.
- 2026-12-08: Focused employee CSV import/export/print tests pass: 4 tests / 45 assertions. Pint passes for the touched PHP files. Full-suite verification is still pending after the lifecycle/import additions.
- 2026-12-08: Added effective-dated employee compensation and bank-detail history with separate view/manage/print permissions. Allowance collections and bank identifiers are encrypted at rest; sensitive views/prints are audited without logging values. Salary currency is explicitly supplied; no currency assumption is seeded.
- 2026-12-08: Implemented branch-scoped shift configuration and dated assignments, including explicit schedule weekdays, overnight flag, optional grace/break values, assignment closure/cancellation on employee offboarding, and branch-configured attendance status labels with no defaults.
- 2026-12-08: Implemented manual attendance with roster-only “No manual entry” display on configured shift days, entered/submitted/reviewed/returned states, duplicate prevention, encrypted notes and version snapshots, correction/review reasons, reopen actions, branch isolation, monthly reports, CSV export and print views. No automatic absence/late/overtime/holiday calculations run.
- 2026-12-08: Final verification after financial-record changes passed: full suite 57 tests / 446 assertions; Pint; Laravel route registration; and Vite production build. Build only emitted the existing optional `fontaine` notice.

## Files/modules created

- `implement.md`: source implementation specification.
- `plan.md`: 10-phase implementation roadmap and acceptance criteria.
- `progress.md`: current status, audit, blockers and next task.
- Laravel application scaffold: application directories, Composer manifests/lockfile, routes, config, Blade/CSS/JS assets, tests and `.env.example`.
- Authentication and permissions: session login/logout, `LoginRequest`, rate limiter, inactive-account check, dashboard access gate, permission seeder and responsive login/dashboard views.
- First-admin provisioning: interactive `hazri:admin` command; no default username/password is seeded.
- Additional account provisioning: `hazri:user` command with hidden password prompt, role assignment, optional branch scope and audit record.
- Password recovery: rate-limited reset request with non-enumerating response, inactive-account suppression and token-validated reset UI.
- User administration: permission-gated list/search, invitations, role assignment, activation/deactivation and database audit records.
- Organization setup: branch, department and designation creation with audit events.
- Employee foundation: branch-scoped directory, searchable/filterable paginated profiles, create/update/archive, reporting manager references, encrypted contact fields, private photos/documents, employment history, audited offboarding/rehire, import/export and print workflows.
- Employee query hardening: qualified `Employee::visibleTo()` branch scope, eager-loaded department branch labels and `EmployeeQueryPlanTest` covering index use and pagination with 10,000 synthetic rows.
- Accessibility baseline: authenticated pages expose a focus-visible “Skip to main content” link and focusable main landmark.
- Web hardening: anti-framing/content-sniffing/referrer/privacy headers, `private`/`no-store` responses and production-default Secure session cookie.
- Leave/holiday/advance workflows: `PeopleOperationsController`, `LeaveAdvanceWorkflowTest`, leave/advance models and `2026_12_08_110000_create_leave_holiday_advance_tables.php`.
- Hiring/letters: `HiringController`, `HrLetterController`, candidate/budget/letter models, private recruitment-document handling, `HiringAndLettersWorkflowTest` and `2026_12_08_120000_create_hiring_budget_letter_tables.php`.
- PDF output: `barryvdh/laravel-dompdf` pinned through Composer manifest/lock; letter and payslip generation explicitly disable remote resources, embedded PHP and JavaScript.
- Payroll: `PayrollController`, payroll models and `2026_12_08_130000_create_payroll_ledger_tables.php`; manual components only, encrypted snapshots and audited workflow state.
- Analytics: `DashboardController`, role-aware dashboard view and `DashboardAnalyticsTest`; dashboard counts are constrained to the user's assigned branches and permissions.

## Environment and architecture findings

- Homebrew: 7.0.20 installed at `/opt/homebrew/bin/brew`.
- Local PHP: 8.6.0 (Homebrew); `pdo_mysql` extension present.
- Composer: 2.11.3 (Homebrew).
- Node.js: 26.14.0; npm: 11.21.3 (Homebrew).
- Local MySQL server: 8.4.13 installed and running as a Homebrew service, bound to localhost for development.
- Interactive zsh PATH now includes Homebrew after applying `brew shellenv zsh`.
- Docker and common PHP runtime managers: unavailable.
- Git: available (`git version 2.50.1`).
- Hosting target: StackCP by Shadow Hoster; the account is Web Hosting Basic on shared Linux. Web PHP 8.4 is confirmed. See the Phase 10 preflight above for confirmed features and remaining CLI, database-version, Composer, mail, isolation and backup blockers.
- ZKTeco K50 integration: explicitly deferred by owner; no device implementation is in the current scope.
- PHP/Composer/Node tooling is available in zsh. Laravel 13.11.0 is integrated in the project root; local `.env` and APP_KEY exist and are git-ignored.
- StackCP web PHP 8.4 and CLI PHP 8.3.37 satisfy the app's PHP 8.3+ constraint. CLI extensions and Composer 2.11.3 are confirmed; MariaDB `10.11.19` is confirmed. Web-SAPI extension parity, Composer platform checks on the release, and application connectivity remain to be verified.
- `.env.example` defaults to SQLite for new local setups. This checkout's ignored `.env` uses a generated-credential account scoped to the `hazri_hrms_local` database; no database secret is committed.
- Authentication decision: use Laravel's built-in authentication/session/password broker primitives with a custom Blade UI and no public registration; use Spatie Permission for roles/permissions, subject to normal dependency audit.
- Login, logout, active-account check, per-email/IP throttle, server-side permissions, password reset and administrator account management are implemented.
- Organization and employee foundation is implemented. Employee records support profile, contact, compensation, bank details, employment, manager, shift assignment, archive and offboarding data. Sensitive fields are permission-gated, encrypted where appropriate, and audited.
- `README.md` documents setup, account management, scope, private document storage, mail configuration and hosting caveat; SQLite database files are git-ignored.
- The repository should be confirmed as Git or initialized only after the actual project structure is reviewed.

## Tests run

- Local environment discovery command: executed.
- Toolchain verification after loading Homebrew shell environment: passed (`PHP 8.6.0`, `Composer 2.11.3`, `Node 26.14.0`, `npm 11.21.3`, `pdo_mysql` enabled).
- Homebrew MySQL 8.4.13 installation and local database connection: passed.
- Local SQLite migrations and role seed: passed after permission-cache fix; local seed contains roles/permissions only, no demo employee/user data.
- Local MySQL 8.4 migrations and role seed: passed with a dedicated database-scoped application account.
- Laravel baseline automated tests: passed, 2 tests / 2 assertions.
- Current feature tests: full suite passes on isolated in-memory SQLite, 69 tests / 594 assertions.
- Pint: passed on application, database, route and test PHP files.
- Latest Pint check: passed for the modified PHP files.
- Composer validation: passed; Composer audit found no known dependency advisories.
- Vite production build: passed. Vite emitted a non-fatal notice that optional `fontaine` is absent.
- Latest Vite production build: passed; the same optional `fontaine` optimization notice remains.
- Composer audit: no known dependency advisories.
- npm audit: 0 vulnerabilities.
- Latest Laravel route registration: passed; 103 application routes listed.
- Latest full verification after security-header changes: 69 tests / 594 assertions; Pint and Vite production build passed.
- Local application database migrations: all 17 migrations now report `Ran`; the latest ten additive migrations completed successfully.
- After the shared employee-scope hardening and employee-directory eager-loading change, all 68 tests / 578 assertions passed. The focused employee-management suite also passed 18 tests / 131 assertions; Pint passed for the touched PHP files.
- Laravel skeleton bootstrap checks: passed in staging (Composer install, key generation, default SQLite migrations; Composer reported no security advisories).

## Known issues, risks and decisions

- **Unverified:** StackCP web-SAPI extension parity, SMTP delivery, Composer platform/install checks for this release, database connectivity from the app, HTTPS redirect scoped to the HR subdomain, and off-account backup restoration.
- StackCP web PHP 8.4, CLI PHP 8.3.37, Composer 2.11.3, MariaDB `10.11.19`, private application/document-root directories, and the dedicated database are confirmed. The directories are empty; no application is deployed.
- **Deferred:** ZKTeco K50 model, firmware and network mode are not needed unless the owner reactivates integration.
- Official Homebrew `.pkg` signature/notarization passed. Owner installed Homebrew manually; installer downloads were cleaned up.
- **Unconfirmed:** payroll period, rounding, statutory/tax assumptions, leave, advance, overtime and approval rules.
- Payroll is a manual ledger: earnings and deductions are user-entered; the app only sums them and prevents deductions from exceeding entered earnings. The owner approved finalizing these manually entered totals. No pay frequency, absence, leave, advances, overtime, tax or statutory deduction formula is inferred.
- Phase 6 leave balance/accrual computation and advance eligibility limits remain unimplemented pending policy.
- Phase 9 now has a synthetic 10,000-row SQLite query-plan/pagination check, a keyboard skip link, response security headers and production-default secure cookies. Production-scale performance measurements, backup restoration and formal accessibility/security reviews remain unverified. Local dependency audits and automated feature tests are not substitutes for those operational checks.
- The inspected account is a StackCP Web Hosting Basic shared Linux package. It reports unlimited web space/bandwidth and database count, but a 1 GB per-database quota. No deployment was attempted.
- **Unconfirmed:** production branch list, devices, employee volumes and future attendance policy. Current branch-scoped users are assigned one or more branches in User management; HR Admin and Super Admin have organization-wide access.
- Local MySQL application data includes existing users; do not assume a blank database or run destructive reset/seed operations against it. PHPUnit remains isolated to in-memory SQLite.
- No assumptions have been made for payroll or attendance rules.
- No real employee or device data should be introduced into source control or tests.

## 2026-12-12 — Desktop parity: attendance-based payroll

- Compared this app with the desktop Hazri 4.9.3 list in `Hazri-Comparison.xlsx`. The sheet's five "Not verified" rows (login/roles/audit, documents/photos, letter versions, payroll approval steps, owner view-only) are implemented here; see the comparison table in `plan.md`.
- Owner confirmed rules: salary covers 30 days including 4 allowed off days a month (Sundays); off days beyond that (no entry, absent/off status, leave, weekly off) are deducted at basic ÷ 30; every 3 lates = 1 day when late deduction is on; manual adjustments allowed; ZKTeco stays deferred.
- Second migration `2026_12_12_110000_switch_payroll_policy_to_monthly_off_allowance` renames the policy columns to `allowed_off_days_per_month` and `off_status_codes`.
- Added `branch_payroll_policies` migration, `BranchPayrollPolicy` model, `AttendancePayrollCalculator` service, Calculate actions (per employee and whole period), a rules form on the Payroll page, a calculation summary on each payroll item, the `payroll.policy.manage` permission and `PayrollCalculationTest` (9 tests).
- Fixed: adding an employee with reviewed attendance to payroll selected `attendance_status_options.name`, which does not exist (column is `label`).
- **Not yet run on PHP 8.4:** the build environment only had PHP 8.3, which cannot load the locked Symfony 8 packages. Files were syntax-checked; run the full suite locally before relying on it.
- After pulling these files locally run: `php artisan migrate` then `php artisan db:seed --class=RolePermissionSeeder` (adds the new permission; note it re-syncs the built-in roles' permissions) then `php artisan test`.
- **Deployment risk found:** `composer.lock` needs PHP 8.4.1+ (Symfony 8.2), but StackCP CLI PHP is 8.3.37. Composer install and artisan commands on the host will fail until CLI PHP 8.4 is available or the lock is resolved for 8.3.

## 2026-12-12 — Frontend redesign and remaining payroll/attendance features

- New layout: grouped sidebar (Time, People, Money, Settings) with icons, mobile slide-out menu, sticky header with today's date, consistent Hazri palette (`resources/css/app.css` tokens), visible borders on every form control, auto-fading success messages, `data-confirm` prompts (used on payroll Finalize and Mark all present).
- Dashboard: greeting, permission-based shortcuts (Mark attendance, Add employee, Leave requests, Run payroll, Issue a letter) and a "Waiting for you" strip for pending approvals.
- Attendance: **Mark all present** on the daily screen creates entered records for every unmarked scheduled employee on the page, using each branch's status with code `present`; existing, unassigned or other-branch rows are skipped. Route `attendance.present.store`; test in `ManualAttendanceWorkflowTest`.
- Payroll: **advance deductions**. Draft payroll items list each disbursed advance with the amount still owed; staff choose how much to deduct. The deduction is stored as a component with source `advance:{id}` (no schema change) and turned into an advance repayment record (reference `Payroll run #id`, dated the period end) when the payroll is finalized; the advance is marked repaid when nothing is owed. Outstanding amounts subtract deductions already sitting in unfinalized payrolls, so the same money cannot be deducted twice. Test in `PayrollCalculationTest`.
- Third-party design skills downloaded into `.claude/skills` (204 active) and `.claude/skill-library` (git-ignored).
- **Tests still not run on PHP 8.4.** Run `php artisan test` locally.

## 2026-12-12 — StackCP review for deployment

- Panel re-checked (no panel settings changed): web PHP 8.4; full-path PHP 8.4 must be used for CLI/Composer (plain `php` is StackCP's 8.3 system build); PHP upload/time limits are sufficient; `hr.tahafaisal.me` → `hazri/public`; SSH `unimore.pk@ssh.gb.stackcp.com`; StackCDN in front with dynamic cache that skips cookie responses.
- Code: trusted CDN proxy headers (fixes shared login rate limit and HTTPS detection behind StackCDN) and added an app-only HTTPS redirect behind `FORCE_HTTPS` (default off). Test: `tests/Feature/HttpsRedirectTest.php`.
- `deployment.md` now has step-by-step StackCP deployment instructions.

## 2026-12-12 — Full suite green

- Fixed date-range filters (payroll calculator, monthly attendance report, payroll attendance snapshot) that skipped the last day of the month on SQLite.
- Owner ran `php artisan test` on PHP 8.4: **85 passed (703 assertions)**.
- Added `scripts/deploy-stackcp.sh`: builds a release from the last commit (no-dev Composer, Vite build), uploads with rsync while keeping the server's `.env` and `storage`, runs migrations and `optimize` with the full-path PHP 8.4, and has `--first-install` and `--find-php` modes.

## 2026-12-14 — Off-day and late counts on the monthly attendance report

- Monthly attendance report (`attendance.reports.monthly`) has a new "Off days and late arrivals" table, 25 employees per page (`employees_page`). For each employee: worked days, off days against the allowance (with a breakdown on hover), off days beyond the allowance, late count and minutes, and late days deducted (or "Off" when the branch has late deduction turned off), plus notes for days before joining, paid holidays, uncounted days with no entry and records not yet reviewed.
- Figures come from `AttendancePayrollCalculator::attendanceOutcome()` with each branch's `BranchPayrollPolicy`, so they match payroll Calculate. Covered employees: active, joined by month end, in the viewer's branch scope and filters, plus anyone with a record in the month. The shift filter does not apply to this table.
- The print view includes the same table above the record list. CSV export is unchanged.
- Test: `test_monthly_attendance_report_shows_off_day_and_late_counts` in `PayrollCalculationTest` (also checks branch isolation and the late toggle). Full suite: 86 passed, 713 assertions, on PHP 8.6 locally. Pint now passes (formatted `PayrollController.php`).

## 2026-12-14 — Full app test on demo data, fixes and three time-saving features

Tested every page and the main workflows (mark all present, leave and advance approvals, payroll create/add/calculate/approval steps, dashboard) in a browser against a separate SQLite demo database; the local MySQL data was not touched.

Bugs fixed:
- **Payroll deducted days that had not happened yet.** Calculating a period before it ended counted every remaining day with no entry as an off day (a mid-December demo calculation deducted 15 days). Future days without an entry are now `future_days`, never off days; payroll and the monthly report say how many days are still to come. Existing payroll tests now run on 2027-01-05 so they no longer depend on the real date.
- Payroll step buttons: the creator of a run saw "Submit for review" and got a bare 403 (the four-eyes rule). The page now explains who must take the next step and only shows the button to an eligible user; the button reads "Mark as reviewed".
- Creating a payroll draft now opens the new run instead of returning to the list.
- Departments and shifts with the same name in different branches were indistinguishable in attendance filters and on the dashboard; they now show "Branch · Name". Today's attendance on the dashboard groups by status name instead of listing "Present" once per branch.
- On the daily attendance form each employee's status now defaults to the branch's `present` status instead of the first alphabetical option ("Absent").
- People operations copy said holidays, leave and advances do not affect payroll; it now describes how they feed payroll Calculate.

New features:
- **Add all branch employees** to a draft payroll (`payroll.items.store-all`): adds active employees who joined by the period end and have a salary record, uses the salary record's currency, skips people already in the run and names anyone skipped for lacking a salary record. Audit event `payroll.employees_bulk_added`.
- **Bulk attendance workflow** on the daily screen (`attendance.bulk` submit/review): "Submit all N entered" and "Mark all N submitted as reviewed" for the date and filters shown. Each record gets its own version entry and audit event, as when done singly.
- **Dashboard time-off card:** approved leave in the next 7 days (marked "Today" when current) and paid holidays in the next 30 days, scoped to the viewer's branches.
- `database/seeders/DemoDataSeeder.php`: fictional demo data for local testing (2 branches, 12 employees, this month's attendance, pending leave/advances, candidates). Refuses to run in production or on a database that already has employees.

Tests: 90 passed (747 assertions); Pint passes.

## Current work

- Phase 3 organization and employee workflows are complete, including effective-dated salary/bank history, private photos/documents, employment/offboarding history, branch-scoped CSV import/export and permission-aware print views.
- Phase 4 manual attendance workflow is implemented. Branch status categories and shift workdays are explicit administrator configuration; grace/break values are stored but not used to derive attendance. Holidays, late/early thresholds, overtime and missing-attendance treatment remain owner-confirmation items; no such outcomes are inferred.
- Phase 5 biometric device integration remains deferred and must not be implemented without explicit owner reactivation and exact device/network/hosting details.
- Phase 6 request and ledger workflows are implemented, but calculated leave balances/accruals and policy-based advance eligibility are blocked on owner-confirmed rules.
- Phase 7 manual payroll lifecycle and PDFs are implemented. Automated salary/attendance/leave/advance/tax/overtime calculations remain disabled until policy is provided.
- Phase 8 hiring, budgets and letters are complete; the full test suite verifies letter PDF generation and salary-letter authorization.
- Phase 9 role-aware dashboard is implemented and scoped; realistic data/performance, accessibility, backup restoration and formal security-review evidence remain outstanding.
- Local environment provisioning: PHP/Composer/Node and MySQL 8.4 are installed. The local Laravel and Vite development servers are currently running on loopback ports 8000 and 5173.
- StackCP's control-panel features have been reviewed. Do not deploy until remaining runtime/mail/HTTPS/backup checks and Phase 9 evidence are completed; keep shared-package isolation and UK data-residency risks explicit.

## Setup/deployment commands discovered

Local runtime commands verified:

```bash
php -v
composer --version
php -m
node --version
npm --version
```

The commands work in interactive zsh after adding Homebrew's shell environment. MySQL 8.4.13 is running locally with a database-scoped Hazri development account; the separate StackCP database is MariaDB `10.11.19` and has not yet been connected to the application.

## Next precise action

1. Run `php artisan migrate`, the role seeder and the full test suite locally; then check a real month of attendance with the new Calculate button.
2. Optional: set a default advance instalment rule (deductions are currently chosen per payroll).
3. Obtain owner-approved leave-balance/accrual, advance eligibility, overtime and tax/statutory policy before implementing any corresponding calculations.
4. Complete Phase 9 with realistic-scale query/performance checks, accessibility review and an actual backup restore test; do not claim those checks without evidence.
5. Keep ZKTeco/device integration deferred unless the owner reactivates Phase 5 with device/network details. Production deployment remains gated by the host-specific checks in `deployment.md`.

## 2026-12-14 — Fixed test login

- `TestAdminSeeder` creates one fixed super-admin for testing (`admin@hazri.test` / `Hazri@12345`) and runs with `php artisan migrate --seed` outside production. `DemoDataSeeder` uses the same login.
- Fixed `php artisan db:seed`: three permissions were listed twice in `RolePermissionSeeder`, which made the default seed fail with a unique-constraint error.

## 2026-12-14 — Production-readiness review and ten improvements

- Added: My account password change; Audit log screen; Approvals inbox; leave and holiday calendar; System status page and `hazri:preflight`; `hazri:backup` (SQL dump plus private files, pruning) with a scheduler (daily backup, reset-link clean-up, cron heartbeat).
- Backup restore is tested into SQLite; a MySQL dump was produced read-only from the local database; a MariaDB restore is still to be tested on the host.
