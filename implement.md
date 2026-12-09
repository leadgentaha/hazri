# HAZRI — Implementation & Production Readiness Specification

> **Purpose:** This document is the primary implementation brief for the coding agent. Build Hazri as a secure, maintainable, production-ready, web-based Human Resource Management System (HRMS). Do not treat this as a demo or a collection of disconnected CRUD screens.
>
> **Mandatory project documentation:** Before writing application features, create `plan.md` and `progress.md` in the project root. Keep both continuously updated throughout development and deployment.

---

## 1. Product vision

**Application name:** Hazri  
**Product type:** Web-based Human Resource Management System  
**Primary users:** HR administrators, management, branch managers, payroll staff, attendance operators and authorized employees (if an employee portal is implemented).

Hazri will centralize employee records, branches, departments, attendance, shifts, payroll, advances, leaves, holidays, recruitment, HR documents, biometric devices, settings and access control.

The application must:
- Be accessible through a modern web browser on desktop, tablet and mobile.
- Use Laravel/PHP for backend logic, authentication, authorization, database access, file handling and APIs.
- Use MySQL/MariaDB as the persistent relational database.
- Use HTML, CSS and JavaScript for the frontend, with Laravel Blade and Vite as the recommended integration approach.
- Store business data in the database, not in JSON files, browser storage or local files as the primary database.
- Be designed for multiple branches, departments, designations, devices and a large employee/attendance history.
- Be deployable on the target cPanel hosting environment, subject to verified PHP, database, SSH/Composer, cron and process-worker capabilities.

## 2. Mandatory workflow for the coding agent

### 2.1 Start with a 10-step implementation plan

Before implementing features:
1. Inspect the existing repository, hosting assumptions and any supplied requirements. Do not overwrite existing work without understanding it.
2. Create `plan.md` containing exactly 10 major implementation phases. For each phase include its objective, scope, dependencies, expected deliverables, test strategy and definition of done.
3. Create `progress.md` with the current project state, completed work, files/modules created, tests run and passed, known issues, decisions, blockers and the next exact task.
4. Present the 10-step plan to the project owner in the agent's working notes/output, then begin Step 1. Do not stop after writing the plan unless a genuine blocker or required decision prevents safe progress.
5. Complete the phases sequentially. A phase is not complete merely because its screens exist; its backend, validation, authorization, data integrity and tests must also work.

### 2.2 The documentation rule is permanent

After every meaningful task, update `progress.md` before moving to another task. This is a non-negotiable project rule.

`progress.md` must always contain:
- Current overall status and current phase/step.
- What is completed (with dates or clear sequence markers).
- What was changed, including important files, migrations, routes and modules.
- Tests executed and their actual results. Never claim tests passed if they were not run.
- What is currently in progress.
- Known bugs, limitations, risks and unresolved decisions.
- The next precise action, including the relevant file/module where possible.
- Any setup/deployment commands or environment requirements discovered.

Update `plan.md` when scope, dependencies, architecture or phase acceptance criteria materially change. Mark phases as Not started / In progress / Blocked / Complete. Keep the original 10-phase structure; explain any necessary change rather than silently rewriting history.

### 2.3 Handover rule for every future coding agent

A new coding agent must be able to understand the current project by reading `implement.md`, `plan.md` and `progress.md`, without having to analyze the entire application first. Therefore:
- Read these three files before making changes.
- Trust `progress.md` for the latest documented status, but verify critical claims against code/tests before relying on them.
- Continue from the documented next task; do not restart completed phases.
- Update the documentation after work.
- Do not remove, rename or replace project documentation without explicit authorization.

## 3. Recommended technical stack

### Backend
- PHP version compatible with the chosen Laravel release and the actual cPanel host.
- Laravel: choose the newest stable release supported by the hosting PHP version and all required packages. Laravel 13 requires PHP 8.3+; if the host cannot provide a supported PHP version, select a compatible maintained Laravel release rather than forcing an incompatible install.
- MySQL 8 or a supported MariaDB version, confirmed against the host.
- Laravel Blade for server-rendered pages.
- Laravel Form Requests for validation.
- Laravel Policies/Gates for authorization.
- Laravel Sanctum if token-authenticated APIs or integrations require it.
- Laravel Filesystem for private file storage.
- Laravel Queues and Scheduler for background and scheduled work, configured to match cPanel capabilities.

### Frontend
Use a cohesive, accessible component system. Do not mix several competing UI frameworks.
- Tailwind CSS: primary styling system.
- Preline UI: recommended Tailwind component library for navigation, dialogs, forms, dropdowns and common UI patterns.
- Alpine.js: lightweight interactions and component state.
- Vite: asset bundling and production builds.
- Lucide icons: consistent icon set.
- Tabulator: advanced data tables with sorting, filtering, pagination and large datasets. Use server-side pagination/filtering for large records.
- Chart.js: dashboard analytics and report charts.
- Flatpickr: date and date-range selection where suitable.
- Tom Select: searchable/selectable branch, department, employee and designation fields.
- Use native HTML semantics and accessible labels, focus states and keyboard navigation.

Alternative UI libraries may be proposed only if the agent explains the concrete advantage and avoids unnecessary framework duplication. Do not add a library merely because it is popular.

### Laravel packages to evaluate and use where appropriate
- `spatie/laravel-permission`: role and permission management.
- `spatie/laravel-activitylog`: auditable activity history.
- `maatwebsite/excel`: Excel import/export for employee and report workflows.
- `barryvdh/laravel-dompdf`: PDF salary slips, letters and printable documents; verify layout and language/font requirements.
- `intervention/image`: safe image resizing/processing for employee photos and uploaded images.
- `spatie/laravel-backup`: scheduled database and file backups, with a separately configured off-site destination.
- `laravel/telescope`: development-only debugging; never expose it publicly in production.
- Laravel's built-in validation, encryption, hashing, filesystem, queues, scheduler, logging and authorization should be preferred over redundant packages.

For every dependency, verify maintenance status, Laravel/PHP compatibility, license, security advisories and actual need before installation. Pin compatible versions in Composer/npm lockfiles. Do not install abandoned packages or use unreviewed packages for payroll/security-critical logic.

## 4. Hosting and architecture requirements

### 4.1 cPanel deployment constraints

The target is cPanel hosting. During Step 1, inspect the actual hosting plan and record:
- PHP version and available PHP extensions.
- MySQL/MariaDB version and database limits.
- SSH/Terminal and Composer availability.
- Ability to set the domain document root to Laravel's `/public` directory.
- Cron job support and correct PHP CLI binary.
- Whether persistent queue workers / Supervisor are available.
- Storage capacity, upload limits, memory limits and execution time.
- SSL certificate availability and backup options.

Keep the Laravel application source, `.env`, storage and private uploads outside the public web root wherever the hosting layout permits. Only Laravel's `public` directory should be web-accessible. If cPanel cannot point the domain document root to `/public`, use a secure deployment arrangement that does not expose `.env`, vendor files, source code or private storage. Never solve this by leaving secrets or private files inside a publicly accessible directory.

Use HTTPS only. Production configuration must have `APP_ENV=production`, `APP_DEBUG=false`, secure cookies and correctly configured trusted proxies/HTTPS where required.

### 4.2 Background work

Use queued jobs for imports, exports, bulk document generation and other heavy work. Prefer a persistent supervised queue worker on a VPS/host that supports it. If shared cPanel hosting does not support persistent workers, use a carefully configured cron-driven worker with bounded execution and monitoring. Do not assume Supervisor is available.

Configure Laravel Scheduler using cPanel Cron Jobs if supported. Record exact commands and paths in deployment documentation. Ensure scheduled jobs cannot overlap or duplicate processing.

### 4.3 Data architecture

Use normalized relational tables, migrations, Eloquent relationships, foreign keys and database constraints. Use transactions for payroll generation, advance approvals, leave approvals and other multi-table financial/state changes.

Design for large data volumes:
- Add indexes based on real query patterns, especially employee ID, branch, department, status, dates, device ID and employee/date attendance lookups.
- Use server-side pagination, filtering and sorting. Never load the entire employee or punch history into the browser.
- Avoid N+1 queries; eager-load relationships and inspect query performance.
- Use chunking/cursors for bulk imports and exports.
- Keep raw biometric punches immutable; derive daily attendance summaries separately and make recalculation traceable.
- Add unique constraints/idempotency keys to prevent duplicate device punches and duplicate payroll runs.
- Define retention and archival policies with the owner before deleting old records. Never silently delete payroll or audit history.
- Use decimal database types for money, not floating-point values.
- Store timestamps consistently and display/interpret attendance in `Asia/Karachi` unless a branch timezone is explicitly configured.

### 4.4 File and document handling

All uploads must be validated by MIME type and extension, have size limits, use generated safe filenames, and be stored privately by default. Do not trust the original filename or browser-supplied MIME type. Prevent executable uploads. Serve private files through authenticated, authorized download routes or short-lived signed URLs where supported.

Keep file metadata in the database: owner/employee, category, path, original display name, MIME type, size, uploader and timestamps. Validate authorization on every download. Back up files as well as the database.

## 5. Application design and user experience

Create a clean, modern, professional HRMS interface suitable for daily business use. Aim for the quality of a mature commercial business application, not a generic admin template.

Design principles:
- Consistent sidebar navigation, top bar, page titles, breadcrumbs and action placement.
- Clear typography, spacing, restrained colors and consistent iconography.
- Responsive layouts for desktop, tablet and mobile.
- Reusable components for tables, filters, forms, modals, status badges, empty states, confirmation dialogs and notifications.
- Clear loading, success, validation, error and empty states.
- Confirm destructive or financial actions.
- Use accessible contrast, labels, focus states and keyboard navigation.
- Use real data-driven dashboard components, not hardcoded demo metrics.
- Avoid excessive gradients, decorative cards, oversized headings and unnecessary animation.
- Provide print-friendly views for employee records, bank details (only for authorized users), salary slips and HR letters.

Create a coherent visual design system and document colors, typography, spacing, buttons, form controls, table styles and status meanings. Avoid duplicating UI logic across pages.

## 6. Functional modules and detailed requirements

### 6.1 Dashboard / Analytics
Provide role-aware dashboard widgets, such as:
- Total active employees, former employees and new hires.
- Employee distribution by branch, department and designation.
- Today's present, absent, late, on-leave and not-yet-marked counts.
- Attendance trends and monthly attendance summaries.
- Payroll summary and upcoming payroll period status, restricted to authorized roles.
- Pending leave, advance salary and hiring approvals.
- Device connection/synchronization status and last successful sync (future scope only; omit while device integration is deferred).
- Recent important activity, subject to permissions.

Dashboard numbers must be calculated from database records and respect the viewer's branch/permission scope.

### 6.2 Employees
Build complete employee record management:
- Create, view, edit, deactivate and archive employees with permission checks.
- Unique employee ID, full name, photo, contact information, address and emergency contact.
- Joining date, employment status/type, branch, department, designation, reporting manager and assigned shift.
- Salary structure: basic salary, allowances and effective dates.
- Bank details and other sensitive information, protected by field-level authorization and encryption where appropriate.
- Employee documents and employment history.
- Search, filter, sort and group by branch, department, designation and status.
- Employee profile with organized tabs/sections for personal data, job details, salary, attendance, leave, advances, documents and history.
- Print employee ID/profile and authorized bank/salary details. Mask sensitive fields by default and log sensitive views/exports.
- Import/export with validation, duplicate detection, preview and error report.

Do not store unnecessary sensitive identity data. Collect only fields approved by the organization.

### 6.3 Staff Directory
Provide a quick searchable directory and overview of active employees, with branch/department filters, employee counts and contact visibility based on role. This is a directory view, not a second independent employee database.

### 6.4 Former Employees
Support employee exit/offboarding:
- Record resignation/termination/retirement reason and effective last working day.
- Record exit status and clearance checklist if required.
- Preserve historical salary, attendance, leave, documents and audit records.
- Revoke or expire system access as part of offboarding.
- Allow authorized search and reports for former employees.
- Rehire must preserve history and follow a deliberate workflow; do not create accidental duplicate employee identities.

### 6.5 Attendance
Provide:
- Daily attendance view with branch, department, shift, date and employee filters.
- Manual daily attendance checking: an authorized operator records each employee's attendance status for the selected work date and shift, with optional check-in/check-out times and a reason or note for exceptions.
- A review workflow that clearly distinguishes unmarked, entered, submitted and reviewed records; authorized supervisors can return a record for correction or approve it.
- Manual corrections with reason, author, timestamp and an audit trail that preserves the previous value.
- Employee monthly attendance report.
- Branch-wise and department-wise monthly reports.
- Late arrival, early departure, absence and missed-attendance reporting only after the organization confirms the relevant attendance rules.
- Export and print reports.
- Prevent duplicate attendance records for the same employee, work date and applicable shift; use server-side pagination and filters for history.
- Allow an authorized reviewer to reopen and recheck a day or period without erasing its review/correction history.

Attendance statuses, workdays, weekly offs, holidays, shifts, grace periods, late/early rules, breaks, overtime and missing-attendance handling must be configurable after the owner confirms the policy. Do not infer attendance solely from missing manual entries, and do not hardcode assumptions that may differ by branch.

**Manual-first scope:** Attendance is entered and checked by authorized staff; no biometric punches, device synchronization or automatic attendance inference are required in the current scope. Keep every manual change and review action auditable. If device integration is approved later, add it as a separate phase and preserve device events independently from manually reviewed attendance.

### 6.6 Biometric device integration — deferred
ZKTeco K50 and all other biometric device integration are explicitly deferred from the current implementation. Attendance will use the manual checking workflow in section 6.5.

Do not install device packages, create device connectivity endpoints, open device ports, or claim device compatibility in the current scope. Revisit this phase only when the owner requests it and supplies the exact device model/firmware, network topology and hosting constraints. Any future integration must be separately designed and security-reviewed; never expose a device communication port publicly.

### 6.7 Shifts
Manage shifts with:
- Shift name/code, start/end time, grace period and applicable break duration.
- Overnight shift support.
- Weekly schedule and branch/department applicability.
- Employee shift assignment with effective dates and assignment history.
- Shift changes and exceptions with authorization and audit trail.
- Clear interaction with holidays, leaves and attendance calculation.

### 6.8 Administration and access
Implement role-based access with granular permissions. Suggested initial roles (owner may rename/change):
- Super Admin: full system configuration and access.
- HR Admin: employee, leave, hiring and HR document administration.
- Branch Manager: restricted to assigned branch and permitted functions.
- Payroll Officer: payroll, salary slips and approved financial data.
- Attendance Operator: attendance viewing and explicitly permitted corrections only.
- Read-only Auditor/Management: view-only access to specifically permitted reports and records.

Support custom roles and permission assignment. Permissions must be enforced on the server, not merely by hiding buttons. Scope data by branch where applicable. Separate view, create, update, approve, export, print and delete permissions. Restrict sensitive bank/salary data independently from general employee access.

The requested “all access non edit + attendance updater” role must be configurable as a read-only role for all authorized modules plus narrowly scoped attendance update permission. It must not inherit general edit/delete/payroll approval rights.

### 6.9 Payroll
Build attendance-based payroll generation with a transparent, auditable calculation engine:
- Payroll periods and branch/employee filters.
- Basic salary and allowances with effective dates.
- Configurable earnings, deductions, overtime, unpaid leave and absence rules.
- Attendance summary as an input to payroll, with preview before finalization.
- Payroll calculation breakdown per employee.
- Draft, reviewed, approved, finalized and paid states (adjust to business workflow).
- Prevent duplicate payroll for the same employee and period unless an authorized reversal/revision workflow is used.
- Lock finalized payroll records; corrections must create an auditable adjustment/reversal rather than silently overwrite paid history.
- Generate individual and bulk PDF salary slips.
- Print/export payroll summaries with strict permission checks.
- Store money as fixed-precision decimal values and use transactions.
- Keep a snapshot of the salary structure and attendance inputs used for each finalized payroll run.

Payroll rules require owner confirmation. Do not invent legal/tax deductions or statutory compliance rules. Make configurable and document assumptions.

### 6.10 Advance Salary
- Employee advance request and approval workflow.
- Maximum advance: 50% of the configured eligible salary basis, as confirmed by the owner.
- Validate outstanding advances and repayment balance before allowing another advance.
- Record requested, approved, disbursed, outstanding and repaid amounts.
- Configure repayment deductions/installments and effective payroll periods.
- Log approvals, rejections and adjustments.
- Prevent unauthorized changes and duplicate deductions.

Clarify whether the 50% limit is based on basic salary, gross salary or another agreed calculation before finalizing the rule.

### 6.11 Leaves and holidays
- Configurable leave types and policies.
- Leave balance/accrual rules if required.
- Employee leave requests, approval/rejection and cancellation.
- Multi-level approval where configured.
- Branch-specific holidays, public holidays and weekly offs.
- Leave calendar and employee/branch reports.
- Leave overlap and balance validation.
- Approved leave must integrate correctly with attendance and payroll.
- Preserve leave transaction history; do not silently edit balances.

### 6.12 Hiring section
Maintain candidate records:
- Candidate name and contact information.
- Applied role/designation, department and branch.
- Application date, source, experience and expected salary (if collected).
- Resume/CV and relevant documents stored privately.
- Interview stages, interview notes, ratings and status.
- Offer status and hiring outcome.
- Search/filter and recruitment pipeline overview.
- Convert a hired candidate into an employee without losing recruitment history.

Access to candidate personal data and CVs must be permission-controlled.

### 6.13 Hiring Budget
Provide configurable recruitment budget tracking:
- Budget by branch, department, role or period.
- Approved budget, committed amount and actual spend.
- Expense category and notes.
- Budget utilization and variance reports.
- Approval permissions and audit history.

Confirm the organization's budget workflow before implementing financial approval logic.

### 6.14 HR Letters
Generate editable, template-based documents:
- Experience letter.
- Salary letter.
- Employment/certificate letter.
- Appointment letter.

Templates should support approved placeholders such as employee name, employee ID, designation, department, branch, joining date, salary fields and issue date. Include configurable organization details, authorized signatory and document numbering if required.

Generate print-ready PDFs. Only authorized roles may create, issue, download or revoke letters. Log issued documents and retain a copy/version for audit purposes. Do not allow arbitrary users to generate official letters.

### 6.15 System / Devices — deferred
Device registration, connection settings, diagnostics, synchronization history, mapping and status are not part of the current scope. Do not expose device configuration UI while integration is deferred. If reactivated, keep device configuration separate from employee attendance screens and never return saved secrets to the browser.

### 6.16 Settings
Provide permission-protected settings for:
- Organization name, logo, address and contact details.
- Branch creation/editing/activation.
- Departments.
- Designations.
- Employment statuses/types.
- Attendance rules, grace periods and overtime rules.
- Shift configuration.
- Leave types and policies.
- Payroll components and deductions.
- Advance salary rules.
- HR letter templates and numbering.
- Security and session settings.
- Device configuration.

Use deactivation/archiving rather than deleting settings already referenced by historical records.

## 7. Security, privacy and audit requirements

Security is a core acceptance requirement, not a final polish task.

- Use Laravel's secure password hashing; never store plaintext passwords.
- Enforce authorization and branch scope server-side on every request, export, print and download.
- Use CSRF protection for state-changing browser requests.
- Validate and normalize all input server-side; use parameterized ORM/query builder patterns.
- Prevent mass assignment vulnerabilities with explicit fillable/guarded fields and validated DTO/request data.
- Rate-limit login, password reset, sensitive endpoints and device ingestion endpoints.
- Use secure session settings, session regeneration on login and logout invalidation.
- Apply least-privilege database credentials and separate production credentials from development.
- Encrypt sensitive values at rest where appropriate, including bank details and device secrets. Manage `APP_KEY` safely; losing it may make encrypted data unrecoverable.
- Mask sensitive data by default and reveal only with explicit permission. Log sensitive data access without logging the sensitive value itself.
- Keep audit logs for employee edits, salary changes, payroll actions, attendance corrections, leave/advance approvals, role changes, exports and document issuance.
- Protect audit logs from ordinary users editing/deleting them.
- Do not log passwords, session tokens, API secrets, bank account numbers or biometric templates.
- Do not store fingerprint/face templates unless there is a clearly approved, necessary requirement. Attendance punches and device user mapping should be sufficient in most cases.
- Configure backups, off-site copies and periodic restore tests. A backup that has never been restored is not proven.
- Keep production error pages generic; log details privately.
- Add security headers and HTTPS configuration appropriate to the deployment.
- Review dependencies for known vulnerabilities before release and periodically thereafter.

## 8. Testing and quality standards

Use automated tests appropriate to the application, including Laravel feature/unit tests and frontend checks. At minimum test:
- Authentication, session handling and authorization boundaries.
- Branch-level data isolation.
- Employee creation, updates, archiving and imports.
- Duplicate employee IDs and invalid references.
- Attendance ingestion idempotency, duplicate punches, manual corrections and monthly reports.
- Shift boundaries, overnight shifts, holidays, missed punches and timezone handling.
- Payroll calculations, rounding, deductions, advance repayment and duplicate payroll prevention.
- Leave balances, overlaps, approvals and payroll integration.
- Private file upload/download authorization and invalid file rejection.
- PDF generation and print layouts.
- Role changes and audit log creation.
- Large dataset pagination, exports and query performance.
- Device connectivity failure, retry behavior and unknown device IDs.

Use factories/seeders for test data. Do not put real employee data in source control or test fixtures. Never use production employee/bank data in development.

Before declaring a phase complete, run relevant tests, lint/static analysis where configured, inspect logs, and record the actual results in `progress.md`.

## 9. Ten-step implementation roadmap

The agent must create `plan.md` with these 10 phases, refining each with dependencies, tasks and acceptance criteria. Work sequentially.

### Step 1 — Repository, hosting and architecture audit
- Inspect the repository and existing work.
- Verify cPanel/PHP/database/Composer/cron/SSH constraints.
- Record StackCP by Shadow Hoster as the reported host and verify the actual account capabilities; do not infer them from the provider name.
- Confirm Laravel version and package compatibility.
- Record ZKTeco integration as deferred; verify device model/protocol only if the owner reactivates that phase.
- Define database architecture, module boundaries, security model and deployment strategy.
- Create `plan.md` and `progress.md`.
- **Done when:** architecture decisions, risks, environment requirements and the detailed 10-step plan are documented and approved/clearly flagged for owner confirmation.

### Step 2 — Foundation, design system and authentication
- Set up Laravel, database, Vite, Tailwind, Preline, Alpine and shared layout/components.
- Implement authentication, secure sessions, user management and initial roles/permissions.
- Build responsive navigation, dashboard shell, notifications, form/table/modal patterns and error states.
- Set up code formatting, testing and environment configuration.
- **Done when:** secure login works, shared UI is consistent and responsive, permissions are enforced server-side, and foundation tests pass.

### Step 3 — Organization structure and employee management
- Implement organization, branches, departments, designations and employee records.
- Build staff directory, employee profiles, former employees and offboarding.
- Implement private employee documents, import/export and print views.
- Add audit trails and branch-level access rules.
- **Done when:** employee lifecycle workflows work end-to-end with validated data, secure documents, permissions and tests.

### Step 4 — Shifts, manual attendance checking and reports
- Implement shift schedules, assignments and configurable attendance policy.
- Build staff-entered daily attendance with unmarked, entered, submitted and reviewed states.
- Implement supervisor review, correction reasons and retained change history.
- Add filters and employee/branch/monthly reports, exports and print views.
- Test duplicate prevention, branch isolation, review permissions and owner-confirmed attendance rules.
- **Done when:** manual entries and review/correction actions are auditable and role/branch scoped; payroll uses only reviewed records under confirmed rules.

### Step 5 — ZKTeco K50 integration
- **Status:** Deferred by owner; excluded from the current implementation scope.
- Do not install device packages or build device registry, bridge, receiver, synchronization or connectivity features during the current scope.
- Continue using staff-entered and supervisor-reviewed attendance as specified in section 6.5.
- Reopen this phase only after explicit owner approval and confirmation of device model/firmware, hosting/network capabilities and integration requirements.
- **Done when reactivated:** integration is verified against the actual hardware and network, or a clearly documented blocker is escalated. Do not represent deferred work as complete.

### Step 6 — Leave, holidays and advances
- Implement leave types/policies, balances if applicable, requests, approvals and calendars.
- Implement branch holidays and weekly offs.
- Implement advance salary requests, 50% eligibility cap after owner confirmation, approval, repayment and payroll deduction ledger.
- **Done when:** workflows, validations, permissions, balances and audit trails pass tests.

### Step 7 — Payroll and salary slips
- Implement salary structures, allowances, deductions and effective dates.
- Implement attendance-based payroll preview, calculation snapshots, approvals, finalization and payment status.
- Implement advance repayments, adjustments and PDF salary slips.
- Add reconciliation reports and duplicate-run protections.
- **Done when:** payroll calculations are reproducible, tested, auditable and locked after finalization with a controlled correction path.

### Step 8 — Hiring, hiring budget and HR letters
- Implement candidate pipeline and private CV/document handling.
- Implement recruitment budgets and utilization reports.
- Implement HR letter templates, placeholders, approval/issue history and PDF output.
- **Done when:** hiring and document workflows work with permissions, version/history controls and tests.

### Step 9 — Analytics, hardening and performance
- Complete role-aware dashboard analytics and operational reports.
- Review indexes, query plans, N+1 queries, pagination, queue handling and bulk processing.
- Conduct security review, dependency audit, validation review, backup/restore test and accessibility/responsive checks.
- Fix defects and document remaining risks.
- **Done when:** acceptance tests pass, performance is measured against a documented realistic dataset, security findings are addressed or explicitly risk-accepted, and backups are restore-tested.

### Step 10 — Production deployment and handover
- Prepare production environment and cPanel deployment guide.
- Configure domain document root, HTTPS, environment variables, database, private storage, cron, queues, backups, logging and monitoring.
- Run migrations safely, seed only required reference data, create the first super admin securely and verify permissions.
- Run smoke tests on production and verify backup/restore procedure.
- Deliver administrator guide, user guide, deployment/rollback guide and known limitations; provide a device setup guide only if integration is reactivated.
- **Done when:** the production deployment is usable, secure, backed up, tested, documented and handed over. Do not call it production-ready while critical security, payroll, data-loss or attendance-integrity defects remain.

## 10. Owner confirmations required

Do not invent business rules. Record unanswered questions in `progress.md` and use safe configurable defaults only where implementation can proceed without risking data or money.

Confirm at the appropriate phase:
1. ZKTeco K50 model/firmware and bridge availability (only if device integration is reactivated).
2. Number of branches and approximate employee volume. Device count and punch volume are needed only if device integration is reactivated.
3. Attendance policy: workdays, weekly offs, grace period, late/early rules, overtime, breaks, overnight shifts and missed-punch handling.
4. Payroll period, salary calculation rules, rounding, deductions, unpaid leave and approval flow.
5. Advance salary 50% calculation basis and repayment rules.
6. Leave categories, accrual/balance rules and approval flow.
7. User roles, branch access and exact permissions for the “all access non edit + attendance updater” role.
8. Required employee fields, bank fields, ID-card format and HR letter wording/signatories.
9. Hiring budget approval and expense categories.
10. cPanel hosting plan details and availability of SSH, cron, PHP extensions, queue workers and off-site backup storage.

## 11. Production acceptance checklist

Hazri is not complete until all applicable items are verified:
- [ ] All 10 phases in `plan.md` are complete or any remaining exception is explicitly documented and accepted.
- [ ] `progress.md` accurately reflects final status and handover information.
- [ ] No critical/high unresolved security vulnerabilities.
- [ ] Role and branch restrictions are enforced server-side.
- [ ] Payroll and advance calculations have automated tests and auditable history.
- [ ] Manual attendance entries, reviews and corrections are audited; duplicate employee/date/shift records are prevented.
- [ ] K50 integration remains explicitly deferred unless the owner reactivates that phase; if reactivated, it must be tested on actual hardware or its blocker transparently documented.
- [ ] Employee files are private and authorized downloads are enforced.
- [ ] Database constraints, indexes, pagination and bulk processing are in place.
- [ ] HTTPS is enabled; debug mode is off; secrets are not committed.
- [ ] Scheduled tasks and queue processing are operational and monitored.
- [ ] Database and file backups are configured, off-site where possible, and restore-tested.
- [ ] Responsive, accessible UI and print/PDF layouts are verified.
- [ ] Production smoke tests pass.
- [ ] Deployment, rollback, admin and user documentation is delivered; device documentation is required only if integration is reactivated.

## 12. Final instructions to the coding agent

Build the real application, not just mockups. Every visible action must work or be clearly marked as not yet implemented. Do not use fake dashboard numbers, placeholder success messages, hardcoded employee records or frontend-only permissions. Do not silently skip failed tests. Do not claim production readiness based on appearance alone.

Prioritize correctness and data safety over rushing. Keep modules maintainable, use service classes for complex business rules, keep controllers thin, use database transactions for financial workflows, and document important architectural decisions. Avoid unnecessary abstraction, duplicated logic and oversized controllers.

**Start now:** inspect the repository and hosting assumptions, create `plan.md` and `progress.md`, define the 10-step plan, then begin Step 1. Update `progress.md` after every meaningful task so the next coding agent can continue immediately.
