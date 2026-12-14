# Hazri Implementation Plan

## Status legend
- **Not started**
- **In progress**
- **Blocked**
- **Deferred**
- **Complete**

This plan is the required implementation roadmap. It contains exactly 10 major phases. Phase 5 is retained in the original sequence but deferred by the owner; manual attendance checking is in scope instead.

## Owner-confirmed attendance and payroll rules (2026-12-12)

The owner compared this Laravel Hazri with the desktop Hazri 4.9.3 feature list (`Hazri-Comparison.xlsx`) and confirmed these rules so the desktop's automatic attendance and payroll features can be added. They are stored per branch (`branch_payroll_policies`) and can be changed by users with `payroll.policy.manage` (Super Admin by default):

- **Salary covers 30 days, including 4 allowed off days per month (normally the Sundays).** One day's pay = monthly basic salary ÷ 30.
- An **off day** is any day in the month that is not worked and is not a paid branch holiday: no attendance entry (switchable per branch), a status in the branch's off codes (default `absent,off,leave`), approved leave, or a `weekly_off` holiday entry. **Off days beyond the allowance are deducted** at the day rate. Paid branch holidays (`public`/`organization`) are not off days.
- Days before the joining date are unpaid and deducted at the day rate.
- **Late** = check-in later than shift start plus the shift's grace minutes. Late deduction can be turned **On/Off** per branch; when on, **every 3 late arrivals deduct 1 day**.
- **Manual adjustments** (extra pay or deductions with a reason) can be added to any employee in a draft period and are kept on recalculation; after finalization, corrections go through separate adjustments. Calculated lines are marked `calculated`; recalculation replaces only those. Finalized payroll stays locked.
- Rules were revised the same day: the first version treated only scheduled shift days as workdays and gave 4 free leave days on top; the owner replaced it with the 30-day / 4 off days model above.
- Still not decided, so still not calculated: advance-repayment deductions (instalment amount and timing), overtime, tax and statutory deductions.
- ZKTeco device integration stays deferred (owner decision 2026-12-12).

## Feature comparison with desktop Hazri 4.9.3 (2026-12-12)

| Area | This Laravel Hazri | Desktop Hazri 4.9.3 | Result |
| --- | --- | --- | --- |
| Login, password reset, roles, branch scope, audit log | Implemented (`AuthenticatedSessionController`, `RolePermissionSeeder`, `AuditLog`) | Owner view-only mode | Equivalent: the `read-only-auditor` role is view-only |
| Employee documents and photos | Implemented, private disk (`EmployeeDocumentController`, `EmployeePhotoController`) | Not listed | Laravel ahead |
| Letter templates with versions, issue, revoke, PDF | Implemented (`HrLetterController` issue/revoke, versioned templates) | Letters tab | Laravel ahead |
| Payroll review, approve, finalize, pay, locked snapshots | Implemented (`PayrollController::transition`) | Not listed | Laravel ahead |
| Automatic absent and late counting | **Added 2026-12-12** (`AttendancePayrollCalculator`) | Yes | Was missing, now built |
| Payroll deductions for off days and late | **Added 2026-12-12** (30-day salary, 4 allowed off days, late On/Off) | Yes, with late On/Off and 4 free leaves | Was missing, now built |
| Advance deductions in payroll | **Added 2026-12-12**: chosen per payroll, repayment recorded on finalize | Yes | Built |
| Quick "Mark present" | **Added 2026-12-12**: Mark all present on the daily screen | Yes | Built |
| ZKTeco device punches | Deferred | Yes | Deferred by owner |

## Phase 1 — Repository, Hosting and Architecture Audit

- **Status:** Complete
- **Objective:** Establish a verified implementation and deployment baseline.
- **Scope:** Inspect repository state, local and hosting-panel PHP/database/tooling capabilities, integration network architecture, and security/deployment assumptions.
- **Dependencies:** Existing repository (none in current workspace); owner-provided hosting details. The StackCP account was inspected read-only; specific CLI, database-version, Composer, SMTP, isolation and backup constraints remain.
- **Tasks:**
  - Inventory the workspace and application state.
  - Record PHP, Composer, database, SSH, cron, queue, extension and document-root capabilities.
  - Record ZKTeco as deferred; no model, firmware or network details are required for current delivery.
  - Choose a compatible maintained Laravel release and database engine.
  - Define module boundaries, branch scoping, audit, file storage and deployment architecture.
- **Expected deliverables:** Architecture decisions, hosting constraints, unresolved questions and this 10-phase plan.
- **Test strategy:** Verify the local runtime and scaffold; request host capabilities and record unknowns. Validate hosting-specific assumptions before deployment.
- **Definition of done:** Repository and architecture baseline, local requirements and unresolved hosting facts are documented. StackCP deployment compatibility remains explicitly gated until the remaining host requirements are verified.

## Phase 2 — Foundation, Design System and Authentication

- **Status:** Complete
- **Objective:** Create the secure application shell and identity foundation.
- **Scope:** Laravel setup, database environment, Vite/Tailwind/Alpine/Preline or justified alternatives, login/logout/password reset, sessions, users, roles, permissions, layout and testing.
- **Dependencies:** Phase 1 Laravel/PHP/database decisions.
- **Tasks:** Scaffold Laravel; configure environment and database; add permissions and policies; build shared layout; implement administrator account provisioning, role assignment and deactivation; set up formatting and test runners.
- **Expected deliverables:** Secure login, responsive shell, role-aware navigation, reusable UI patterns, initial roles, audited user administration and password-setup invitations.
- **Test strategy:** Authentication, session regeneration/logout, rate limiting, authorization boundaries, role isolation, user invitations, last-admin protection and audited account changes.
- **Definition of done:** Foundation tests pass and permissions are enforced in server-side routes/actions.

## Phase 3 — Organization Structure and Employee Management

- **Status:** Complete
- **Objective:** Implement the organization and employee lifecycle.
- **Scope:** Organization settings, branches, departments, designations, employees, profiles, directory, former employees, offboarding, private documents, imports/exports and printing.
- **Dependencies:** Phase 2 authentication and authorization.
- **Tasks:** Create normalized migrations and relationships; implement policies and Form Requests; build lifecycle, document, photo, import/export, print and audit workflows. Assign branch scopes to users and enforce them in employee queries and mutations. Support organization setting edits and non-destructive deactivation. Store employee files privately with validated uploads, permission-gated branch-scoped access and retained archive history.
- **Expected deliverables:** Working organization and employee modules with secure branch-scoped records. Implemented slices include organization setup/editing/deactivation, employee directory/profile CRUD, archive and employment history, offboarding/rehire, field-level encrypted contact data, effective-dated salary/bank records, private employee documents/photos, previewed CSV imports, scoped/sensitive-aware exports and authorized print views.
- **Test strategy:** Lifecycle, duplicate IDs, invalid references, branch isolation, private-file upload/download, import preview/duplicate/error handling, export/print permission boundaries and audit tests.
- **Definition of done:** End-to-end employee workflows pass validation, authorization, document and audit acceptance tests.

## Phase 4 — Shifts, Manual Attendance Checking and Reports

- **Status:** Complete
- **Objective:** Provide a reliable staff-entered and supervisor-reviewed attendance workflow with auditable history.
- **Scope:** Shifts, assignments, configurable attendance rules, daily manual attendance, review/correction history, exception handling and reports. Biometric punch ingestion is out of current scope.
- **Dependencies:** Phase 3 employees and organization records.
- **Tasks:** Implement branch-scoped shifts, effective-dated assignments and configurable branch attendance labels. Implement employee/date/shift manual records, unmarked roster visibility without absence inference, entered/submitted/reviewed/returned states, supervisor review/reopen, correction reasons and encrypted version history, duplicate prevention, monthly reports, exports and print views.
- **Expected deliverables:** Manual attendance workflow and role-scoped daily/monthly reports. Automatic off-day and late counting is now available for payroll using the owner-confirmed branch rules above; overtime is still not calculated.
- **Added 2026-12-12:** "Mark all present" for the daily roster.
- **Added 2026-12-14:** the monthly attendance report and its print view show, per employee, worked days, off days against the allowance, off days beyond it, late count/minutes and late days deducted, computed by the payroll calculator with each branch's rules so the report matches payroll Calculate.
- **Test strategy:** Duplicate prevention, branch isolation, review permissions, correction history, missing/unmarked records, date/shift edge cases and confirmed attendance rules.
- **Definition of done:** Manual entries and review/correction actions are auditable, role/branch scoped and covered by tests. Payroll only consumes reviewed attendance according to owner-confirmed rules; payroll consumption is not implemented.

## Phase 5 — ZKTeco K50 Integration (Deferred)

- **Status:** Deferred
- **Objective:** No device integration work is authorized in the current scope.
- **Scope:** Excluded until the owner explicitly reactivates this phase.
- **Dependencies:** Explicit owner approval; exact device model/firmware; verified StackCP/network constraints; completed attendance foundation.
- **Tasks:** None while deferred. Continue with manual attendance checking in Phase 4.
- **Expected deliverables:** None in current scope; if reactivated, a hardware-tested integration or a documented blocker.
- **Test strategy:** Not applicable while deferred; if reactivated, test actual hardware, idempotency, connectivity failures, retries, authorization and secret handling.
- **Definition of done:** Remains deferred until reactivated. Once authorized, complete only after real-device verification or explicit documented blocker.

## Phase 6 — Leave, Holidays and Advances

- **Status:** In progress
- **Objective:** Implement time-off and advance salary workflows.
- **Scope:** Leave types/policies/balances, requests and approvals, holidays, calendars, advances and repayment ledgers.
- **Dependencies:** Phases 3-4 employee, attendance and shift data; owner confirmations for leave and advance rules.
- **Tasks:** Implemented branch-scoped leave types/requests, overlap checks, approval history, holidays, advances and explicit repayment entries. Approved leave now feeds payroll as off days, which share the 4-per-month allowance with Sundays and absences. Annual leave balances/accrual and advance eligibility caps remain disabled pending owner policy.
- **Added 2026-12-12:** advance deductions are chosen per employee in a draft payroll and recorded as repayments when the payroll is finalized; pending deductions count against the balance so the same advance is never deducted twice. A default instalment rule is optional.
- **Expected deliverables:** Auditable leave and advance workflows.
- **Test strategy:** Accrual, overlap, approval, balance, repayment, duplicate deduction and branch-scope tests.
- **Definition of done:** Request and repayment workflow tests pass with no silently edited balances or duplicate advances/deductions. Balance/accrual features remain incomplete until policy is confirmed.

## Phase 7 — Payroll and Salary Slips

- **Status:** In progress (attendance-based calculation added 2026-12-12)
- **Objective:** Produce reproducible, locked and auditable payroll.
- **Scope:** Salary structures, effective dates, reviewed-attendance snapshots, manually entered earning/deduction components, drafts, separate review/approval/finalization, payment recording, separate adjustments and PDF slips. Automated salary, attendance, leave, advance, tax, statutory and overtime calculations are disabled pending owner rules.
- **Dependencies:** Phases 3, 4 and 6; owner-confirmed payroll and advance rules.
- **Tasks:** Implemented manual component ledger, encrypted compensation/attendance snapshots, transaction-locked state transitions, branch-scoped duplicate-run prevention, adjustments that do not mutate finalized records and permission-checked PDF slips. Owner confirmed that manually entered amounts may be finalized without an explicit policy record; all automated payroll calculations remain disabled.
- **Added 2026-12-12:** branch payroll rules screen (Payroll page), per-employee and whole-period **Calculate** on one-month draft periods, calculated earnings (basic salary, allowances) and deductions (off days beyond the 4 allowed, days before joining, late), manual adjustments kept on recalculation, an encrypted calculation summary per employee, audit events `payroll.calculated` and `payroll.policy_updated`, and tests in `tests/Feature/PayrollCalculationTest.php`. Also fixed the reviewed-attendance snapshot, which selected a non-existent `name` column on status options.
- **Expected deliverables:** Tested manual and attendance-calculated payroll workflow. Advance, overtime, tax and statutory calculations await owner-confirmed policy.
- **Test strategy:** Test exact-cent component totals, deductions not exceeding earnings, duplicate periods, branch scope, separate approvals, immutable finalized runs, adjustments and PDF authorization/rendering. Do not invent payroll formula tests.
- **Definition of done:** Payroll is reproducible and locked after finalization with controlled, auditable correction paths; calculated lines match the confirmed rules in tests and on a real month of data. Advance, overtime, tax and statutory calculations remain blocked until policy is approved.

## Phase 8 — Hiring, Hiring Budget and HR Letters

- **Status:** Complete
- **Objective:** Complete recruitment and HR document workflows.
- **Scope:** Candidate pipeline, private CVs, hiring budgets, approval/audit history, letter templates, placeholders, numbering, issuance and PDFs.
- **Dependencies:** Phases 2-3 for identity/organization; owner-confirmed recruitment and letter rules.
- **Tasks:** Implemented candidate lifecycle/conversion, private recruitment files, hiring budget and expense approval history, versioned letters and direct PDF downloads.
- **Expected deliverables:** Permission-controlled recruitment, budget and letter modules with private PDFs.
- **Test strategy:** Candidate conversion, CV authorization, budget variance/permissions, template placeholders and PDF/print tests.
- **Definition of done:** Hiring and official document workflows retain history and pass permission/version tests. Full automated suite and PDF rendering/permission tests pass.

## Phase 9 — Analytics, Hardening and Performance

- **Status:** In progress
- **Objective:** Deliver role-aware reporting and release-grade reliability.
- **Scope:** Dashboard, operational analytics, query optimization, pagination, queues, security review, accessibility, backups and performance.
- **Dependencies:** Phases 2-8 for real data surfaces.
- **Tasks:** Added permission/branch-scoped database dashboard summaries for employees, manually recorded attendance, leave/advance workflows, hiring and payroll statuses. Qualified the shared employee branch scope for joined queries and use it in the dashboard distribution. A synthetic 10,000-employee SQLite test confirms the branch/status/archive composite index is selected and directory pagination returns only the requested page. Added an authenticated-layout keyboard skip link, secure response headers, no-store web responses and production-default secure session cookies. Continue production-scale query checks; backup restore, full performance benchmarking and formal accessibility/security reviews are not yet verified.
- **Expected deliverables:** Dashboard summaries plus measured performance, security findings disposition and restored-backup evidence.
- **Test strategy:** Realistic dataset, authorization, exports, large pagination, backup restore, dependency audit and accessibility checks.
- **Definition of done:** Critical/high findings are resolved or explicitly risk-accepted, and operational acceptance tests pass. Do not claim completion based only on local feature tests.

## Phase 10 — Production Deployment and Handover

- **Status:** In progress (account preflight complete; production deployment remains blocked)
- **Objective:** Deploy and hand over a supported production system.
- **Scope:** cPanel configuration, HTTPS, environment, migrations, first super admin, private storage, cron, queue, backups, monitoring, smoke tests and guides.
- **Dependencies:** Phase 9; verified StackCP/cPanel capabilities. K50 capabilities are required only if the owner reactivates Phase 5.
- **Tasks:** Added a deployment runbook covering release gates, private document root, environment, migrations, initial administrator, upgrades/rollback, private-file backups and smoke tests. Added a test for Laravel's built-in liveness endpoint. StackCP inspection and owner-provided SSH output confirmed web PHP 8.4, CLI PHP 8.3.37, Composer 2.11.3, expected CLI extensions, SSH access, scheduled-task UI, editable document roots, parent-domain wildcard SSL, and manual downloadable backups retained for 12 hours. The owner selected the existing shared package. The owner-authorized `hr.tahafaisal.me` subdomain points to an empty private-root `hazri/public` directory, and a separate empty Hazri database is provisioned with its password stored privately. MariaDB `10.11.19` is confirmed; database connectivity from the app is not yet tested. HTTPS TLS validates, but the empty subdomain returns 403 over both HTTP and HTTPS and plain HTTP does not redirect. Web-SAPI extensions, SMTP, safe scoped HTTPS enforcement, backup restoration and Phase 9 operational evidence remain outstanding. No application-specific scheduled tasks or queued jobs exist. Production deployment remains blocked; the owner requested continued local feature development.
- **Expected deliverables:** Production deployment, smoke-test and restored-backup evidence, administrator/user/deployment guides and known limitations. Device integration remains deferred under Phase 5.
- **Test strategy:** Production smoke tests, permission checks, HTTPS/debug verification, backup restore and scheduled-work/queue checks.
- **Definition of done:** Deployment is usable and secure, host capabilities are verified, backup restoration and critical paths pass, and remaining exceptions are documented and accepted. The runbook alone does not complete this phase.
