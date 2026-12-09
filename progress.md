# Hazri Progress Log

## Current overall status

- **Status:** In progress
- **Current phase:** Phases 6–9 — feature completion and hardening (Phase 5 remains deferred)
- **Project state:** Phases 1–4 and 8 are complete. Phase 6 leave-balance policy and Phase 7 automated payroll rules remain pending owner confirmation. Phase 9 has database-backed dashboards and local checks; performance-scale, accessibility, backup-restore and formal security reviews are still outstanding. Deployment is not being performed.
- **Sequence date:** 2026-12-09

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
- Hosting target reported by owner: StackCP by Shadow Hoster. Specific plan, PHP version/extensions, database version, SSH/Composer, cron, workers, storage and document-root configuration are unverified.
- ZKTeco K50 integration: explicitly deferred by owner; no device implementation is in the current scope.
- PHP/Composer/Node tooling is available in zsh. Laravel 13.11.0 is integrated in the project root; local `.env` and APP_KEY exist and are git-ignored.
- StackCP PHP version and database version remain unknown, so local runtime compatibility with production is not confirmed.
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

- **Unverified:** StackCP PHP version/extensions and cPanel PHP selector availability.
- **Unverified:** StackCP MySQL/MariaDB version, SSH/Composer, cron and worker support.
- **Unverified:** domain document-root configuration and off-site backup destination.
- The hosting facts were requested; owner confirmed each is currently unknown. Do not claim StackCP deployment compatibility until verified.
- **Deferred:** ZKTeco K50 model, firmware and network mode are not needed unless the owner reactivates integration.
- Official Homebrew `.pkg` signature/notarization passed. Owner installed Homebrew manually; installer downloads were cleaned up.
- **Unconfirmed:** payroll period, rounding, statutory/tax assumptions, leave, advance, overtime and approval rules.
- Payroll is a manual ledger: earnings and deductions are user-entered; the app only sums them and prevents deductions from exceeding entered earnings. The owner approved finalizing these manually entered totals. No pay frequency, absence, leave, advances, overtime, tax or statutory deduction formula is inferred.
- Phase 6 leave balance/accrual computation and advance eligibility limits remain unimplemented pending policy.
- Phase 9 now has a synthetic 10,000-row SQLite query-plan/pagination check, a keyboard skip link, response security headers and production-default secure cookies. Production-scale performance measurements, backup restoration and formal accessibility/security reviews remain unverified. Local dependency audits and automated feature tests are not substitutes for those operational checks.
- Shadow Hoster public marketing pages describe cPanel hosting, conflicting with the user's report of StackCP. The exact product/plan and account features remain unverified; no deployment was attempted.
- **Unconfirmed:** production branch list, devices, employee volumes and future attendance policy. Current branch-scoped users are assigned one or more branches in User management; HR Admin and Super Admin have organization-wide access.
- Local MySQL application data includes existing users; do not assume a blank database or run destructive reset/seed operations against it. PHPUnit remains isolated to in-memory SQLite.
- No assumptions have been made for payroll or attendance rules.
- No real employee or device data should be introduced into source control or tests.

## Current work

- Phase 3 organization and employee workflows are complete, including effective-dated salary/bank history, private photos/documents, employment/offboarding history, branch-scoped CSV import/export and permission-aware print views.
- Phase 4 manual attendance workflow is implemented. Branch status categories and shift workdays are explicit administrator configuration; grace/break values are stored but not used to derive attendance. Holidays, late/early thresholds, overtime and missing-attendance treatment remain owner-confirmation items; no such outcomes are inferred.
- Phase 5 biometric device integration remains deferred and must not be implemented without explicit owner reactivation and exact device/network/hosting details.
- Phase 6 request and ledger workflows are implemented, but calculated leave balances/accruals and policy-based advance eligibility are blocked on owner-confirmed rules.
- Phase 7 manual payroll lifecycle and PDFs are implemented. Automated salary/attendance/leave/advance/tax/overtime calculations remain disabled until policy is provided.
- Phase 8 hiring, budgets and letters are complete; the full test suite verifies letter PDF generation and salary-letter authorization.
- Phase 9 role-aware dashboard is implemented and scoped; realistic data/performance, accessibility, backup restoration and formal security-review evidence remain outstanding.
- Local environment provisioning: PHP/Composer/Node and MySQL 8.4 are installed. Host-specific PHP/database support still must be confirmed before deployment.
- StackCP remains the target but its capability baseline must be verified before fixing Laravel/runtime deployment requirements.

## Setup/deployment commands discovered

Local runtime commands verified:

```bash
php -v
composer --version
php -m
node --version
npm --version
```

The commands work in interactive zsh after adding Homebrew's shell environment. MySQL 8.4.13 is running locally with a database-scoped Hazri development account; the StackCP database remains unverified.

## Next precise action

1. Obtain owner-approved payroll, leave-balance/accrual, advance eligibility, overtime, tax/statutory and attendance policy before implementing any corresponding calculations.
2. Complete Phase 9 with realistic-scale query/performance checks, accessibility review and an actual backup restore test; do not claim those checks without evidence.
3. Keep ZKTeco/device integration deferred unless the owner reactivates Phase 5 with device/network details.
4. Do not deploy until the account's exact StackCP/cPanel product and PHP/database/Composer/cron/document-root capabilities are verified.
