# HRMS Feature Comparison Request

This document is for the coding agent working on the other HR management system built with Claude on another computer.

## Hazri feature inventory

Compare these features against the actual code in your project. Do not assume a feature is complete just because it is listed here.

### Implemented workflows

- **Authentication and access control:** Login/logout, password reset, administrator-managed accounts, roles and granular permissions, branch-scoped access, account deactivation and audit logging.
- **Organization:** Branches, departments and designations with activation/deactivation.
- **Employee management:** Employee profiles and directory, branch/department/designation assignments, reporting manager, archive, employment history, offboarding and rehire using the same employee identity.
- **Employee records:** Private document and photo uploads/downloads, effective-dated compensation and bank records, encrypted sensitive fields, permission checks, CSV import preview/validation, scoped exports and authorized print views.
- **Manual attendance and shifts:** Branch-specific shift definitions and dated assignments; configured status options; manual attendance entry, submission, review, return/reopen and correction history; monthly reports, exports and print views. Missing attendance is not inferred as absence.
- **Leave, holidays and advances:** Branch-specific leave types and requests, overlap checks, approval/rejection/cancellation history, branch holiday/weekly-off entries, advance requests and approvals, disbursements, and explicit repayment records.
- **Payroll:** Manual payroll runs with explicitly entered earning/deduction components, review/approval/finalization/payment steps, retained snapshots, locked finalized totals, separate adjustments and permission-controlled salary-slip PDFs.
- **Hiring:** Candidate pipeline, interview history, private candidate documents, conversion to an employee, hiring budgets and expense approvals.
- **HR letters:** Versioned templates, supported placeholders, issuance/revocation, print views and permission-controlled PDF downloads.
- **Dashboard:** Role- and branch-scoped operational summaries.

### Partial, policy-dependent, or not currently evident

- Leave balances/accrual, advance eligibility caps, payroll calculations, and attendance-derived lateness/absence/overtime are **not implemented**; they require organization-approved rules.
- Leave and holiday records exist, but a dedicated visual leave/holiday calendar is **not currently evident**.
- Employee offboarding and rehire exist, but onboarding/offboarding checklists are **not currently evident**.
- Automated payroll calculations and salary-frequency rules are **not implemented**.
- Employee self-service portal, in-app notifications/approval inbox, performance management, training, benefits, asset management and general expense management are **not currently evident**.
- ZKTeco K50 and all other biometric device integrations are **explicitly deferred**.
- Production deployment is not complete.

## Request to the comparison agent

Inspect the other HRMS project in its current state, then compare it with Hazri's inventory above. **Do not edit either project or implement features.**

Return a concise list of features that the other system has which Hazri is missing or handles less completely. For each item:

1. Name the feature and briefly describe its user value.
2. Classify Hazri as **missing**, **partial**, **policy-dependent**, or **equivalent**.
3. Give evidence from your project (file, route, screen, model, or test) that the other system implements it.
4. Note any business decisions or dependencies needed before adding it to Hazri.

Do not report features that are only planned or mocked as implemented. Separate ordinary HRMS features from integrations or policies that require owner approval. Prioritize the most useful gaps first and keep the result simple enough to share with the Hazri owner.
