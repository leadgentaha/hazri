# Payroll section redesign: implementation plan

Goal: make Payroll fast to scan, easy to operate in bulk, and quiet when nothing is wrong. Every sentence on screen comes from real data (branch rules, run state, permissions), never a fixed paragraph.

Scope: `PayrollController`, `resources/views/payroll/*`, `AttendancePayrollCalculator` (read-only use), and new import/export classes. Payroll rules and calculation logic do not change. Nothing in this plan adds, removes or reinterprets a pay, leave, tax or overtime policy.

---

## 1. What is wrong today

| Problem | Where | Effect |
|---|---|---|
| Fixed amber paragraph explaining payroll | `payroll/index.blade.php:11-16`, `show.blade.php:17-22` | Same wall of text on every visit. It says "basic ÷ 30" even when a branch's `daily_rate_divisor` is different, so it can be **wrong**. |
| Rules form sits above the run list | `index.blade.php:44-79` | The main job (open or create a period) is pushed below configuration. |
| Raw policy inputs (`absent,off,leave`, "basic ÷") | rules form | Users must know internal status codes. |
| Runs shown as stacked cards with only an "Open" link | `index.blade.php:81-91` | No totals, no filter, no search, no way to tell which period needs action. |
| Employees added one at a time by typing a code | `show.blade.php:69-79` | Slow and error-prone. |
| Each employee is a full card with inline forms | `show.blade.php:88-174` | 50 employees means a very long page with 50+ forms. No table, sort, search or selection. |
| No bulk actions | — | Recalculate, remove or add an adjustment is done per person. |
| `payroll.export` permission exists but nothing uses it | `RolePermissionSeeder.php:70` | No CSV or Excel export of a run. |
| No import | — | Bonuses and deductions from a spreadsheet must be typed by hand. |
| Flash messages are plain boxes; several are lecture-style ("Totals only sum explicitly entered components.") | controller `with('status', ...)` | Messages are long and do not say what to do next. Batch failures come back as a bullet list with no link to the employee. |

---

## 2. Target layout

### 2.1 Payroll index (`/payroll`): "Periods"

```
┌ Payroll ───────────────────────────── [Import ▾] [Export ▾] [+ New period] ┐
│ Search period or branch…   Branch ▾   Status ▾   Year ▾        (Clear)     │
├──────────────────────────────────────────────────────────────────────────────┤
│ ☐ │ Branch          │ Period          │ People │ Net pay     │ Status │ Next │
│ ☐ │ Garden Town     │ 1–31 Dec 2026   │ 42     │ PKR 2.1M    │ DRAFT  │ Calculate │
│ ☐ │ DHA             │ 1–30 Nov 2026   │ 38     │ PKR 1.9M    │ PAID   │ —    │
└──────────────────────────────────────────────────────────────────────────────┘
  2 selected · [Export selected] [Clear]                       ‹ 1 2 3 ›
```

- **New period** opens a side drawer: branch, month picker (fills the start and end dates), and optional custom dates. The month picker only fills the dates; it does not change any rule.
- The **Next** column shows the one action this user can take now, using the same permission and separation-of-duties checks as `show.blade.php:30-58`.
- **Rules** move to their own tab, `/payroll/rules`, gated by `payroll.policy.manage`. Read-only users see a one-line summary per branch.
- An empty state with no periods shows one sentence and the **New period** button. It does not show an explanation paragraph.

### 2.2 Payroll period (`/payroll/runs/{run}`)

```
Garden Town · 1–31 Dec 2026                         [DRAFT]
●──────○──────○──────○──────○   Draft → Reviewed → Approved → Finalized → Paid
Earnings PKR 2,340,000 · Deductions PKR 210,500 · Net PKR 2,129,500 · 42 people
⚠ 3 people use attendance not yet reviewed · 1 has no salary record  (View)

[Add employees ▾] [Calculate all] [Import adjustments] [Export ▾]   [Mark as reviewed]

Search name or code…  Status ▾ (Calculated / Not calculated / Has warnings)  Dept ▾
┌────┬──────────────┬────────┬──────┬──────┬──────────┬──────────┬─────────┬───┐
│ ☐  │ Employee     │ Worked │ Off  │ Late │ Earnings │ Deduct.  │ Net     │ ⋯ │
│ ☐  │ E-014 Ali R. │ 26     │ 4/4  │ 2    │ 60,000   │ 0        │ 60,000  │ ▸ │
│ ☐  │ E-022 Sara K │ 22  ⚠  │ 8/4  │ 5    │ 55,000   │ 9,166    │ 45,834  │ ▸ │
└────┴──────────────┴────────┴──────┴──────┴──────────┴──────────┴─────────┴───┘
 3 selected · [Recalculate] [Add adjustment] [Remove from period] [Export]
```

- **Stepper**: built from `$run->status` and the existing timestamps. The person who did each step (created, reviewed, approved) shows on hover from `PayrollEvent`.
- **Totals strip**: summed in SQL from `payroll_items`. No new stored totals.
- **Warnings line**: built from each item's `calculation_snapshot` (`unreviewed_records`, `future_days`, `unmarked_days`). It is hidden when the count is 0. This replaces the amber paragraph: users see only what applies to this run.
- **Rows** open a right-side drawer with the day breakdown, component lines, a manual adjustment form, advance deductions and the payslip link. This replaces the inline card forms, keeps the table short, and keeps one form open at a time.
- **Add employees ▾**: "All eligible in branch" (existing `items.store-all`), "Pick employees…" (searchable multi-select of eligible employees not already in the run), or "By code".
- Edit controls are hidden, not disabled, when the run is not a draft or the user lacks `payroll.create` and `employees.salary.view`, as today.

### 2.3 Rules tab (`/payroll/rules`)

One row per branch, edited in a drawer:

- Off status codes become a **checkbox list of real attendance statuses** (from `statusOption` labels), stored as the same comma-separated codes. No free-text codes.
- Labels use plain words, for example "Daily rate: basic salary divided by [30] days". The number shown is always the saved value.
- A **live preview line**, generated from the form values: "Every 3 late arrivals deduct 1 day · 4 off days allowed per month · day rate = basic ÷ 30". This is the only place the rules are explained, and it is built from data.
- Unsaved default rules show a small `DEFAULT` stamp instead of "(default rules, not yet saved)".

---

## 3. Notifications and errors

Build one toast and inline-error system and use it across Payroll (and later the whole app).

1. **`<x-toast>` component** in `layouts/app.blade.php`. It reads session keys `toast.success|info|warning|error`, each `{title, body?, action?: {label, url}}`.
   - It stacks in the top-right, using `role="status"` for success and info and `role="alert"` for warning and error.
   - Success auto-dismisses after 5 s and pauses on hover. Errors stay until closed.
   - Motion respects `prefers-reduced-motion`. Tones use the stamp palette from `DESIGN.md`.
2. **`Toast` helper** (`app/Support/Toast.php`): `return back()->with(Toast::success('Period created', action: ['Open', $url]));`. Existing `with('status', ...)` calls still render as info toasts, so nothing breaks during the migration.
3. **Short, action-first copy**. Every payroll message is rewritten to "what happened + what next", for example:
   - "Draft created · Add employees to continue" (action: Add employees)
   - "42 calculated · 2 need attention" (action: Show them, which filters the table to the failures)
   - "Not saved: amount must be greater than 0" (field-level)
4. **Field errors** appear under the input (`@error` with `aria-describedby`), and the field is focused on reload. There is no page-top bullet list for single-form errors.
5. **Batch results** (calculate all, bulk actions, import) return a structured summary: done count, skipped count, and failed rows with employee name, reason and a link that opens that row's drawer. They are no longer joined into one string (`calculateRun` at `PayrollController.php:347`).
6. **Confirmations** use one modal component instead of the native `data-confirm` dialog. It names the target and the consequence, for example "Finalize Garden Town · Dec 2026? 42 payslips are locked." The modal reads the real count.
7. **HTTP 409/403** from payroll routes (wrong status, separation of duties) are caught and returned as an error toast with the reason, not a raw error page.

---

## 4. Search, filter and bulk selection

All filtering happens on the server through query strings, so results are shareable, survive refresh, and work with pagination.

| Screen | Search | Filters | Sort |
|---|---|---|---|
| Periods | branch name, period label | branch, status, year | period start (default desc), net |
| Period items | employee code or name | department, designation, calculation state (calculated / not calculated / has warnings / has manual lines / has advance) | name, net, deductions, off days |

- Filter chips show active filters, with one **Clear**.
- Search is debounced at 300 ms and submits a GET form (small vanilla JS, no framework).
- **Selection**: a header checkbox selects the page, and "Select all N matching" selects every row matching the filter. Selected IDs post as `ids[]`, or as `all_matching=1` plus the filter query; the server rebuilds the query and checks branch visibility again.
- A **sticky bulk bar** appears when one or more rows are selected. Actions are permission-filtered:
  - Draft: Recalculate · Add adjustment (same earning or deduction, reason and amount for each selected person) · Remove from period · Export selected
  - Any status: Export selected · Download payslips (zip, only when finalized or paid and the user has `payroll.print` and `employees.salary.print`)
- Bulk actions run in one transaction per action. Each item reuses the single-item code path, so the rules match exactly. They use `throttle:heavy` and are limited to 500 rows per request, with a clear message if exceeded.
- Every bulk action writes one `PayrollEvent` with the item IDs and the counts.

---

## 5. Import and export (CSV and XLSX)

### 5.1 Dependency

Add **`openspout/openspout`** (streams XLSX and CSV with low memory and no extensions beyond `zip`, which is already required). CSV continues to use `fputcsv` as in `EmployeeImportController`. This is the only new package.

### 5.2 Export

Gated by `payroll.export`, `employees.salary.view`, and branch visibility. Uses `throttle:heavy`.

| Export | Columns |
|---|---|
| Period summary (one run) | code, name, department, worked, off, allowed off, late, late-deducted days, each earning component as its own column, each deduction component as its own column, earnings, deductions, net, currency |
| Periods list | branch, start, end, status, people, earnings, deductions, net, paid on |
| Selected rows | same as period summary, limited to the selection |

- Format menu: **CSV** or **Excel (.xlsx)**. The filename is `payroll-{branch-code}-{YYYY-MM}.{ext}`.
- Cells beginning with `= + - @ \t \r` are prefixed with `'` (formula-injection guard), the same rule as the employee export.
- Amounts are written as numbers in XLSX and as fixed 2-decimal strings in CSV.
- The export is recorded in the audit log.

### 5.3 Import: manual adjustments into a draft

Draft runs only, with `payroll.create` and `employees.salary.view`. It follows the existing **preview → confirm** pattern of `EmployeeImportController`, so nothing is written before the user confirms.

1. **Guide panel** (collapsible, shown the first time and reachable by an "How import works" button). It has three numbered steps and two buttons: **Download template (.xlsx)** and **Download template (.csv)**. The template is prefilled with this run's employee codes and names, with empty `type, reason, amount, note` columns.
2. **Upload** CSV or XLSX, up to 2 MB and 1,000 rows.
3. **Preview** screen with three counters (*Ready · Warnings · Errors*) and a table of rows with per-cell error highlights. Validation:
   - Employee code must be in this run.
   - `type` must be `earning` or `deduction`.
   - `amount` must be greater than 0 with at most 2 decimals.
   - `reason` must be 1 to 100 characters.
   - A duplicate of an existing manual line (same reason and amount) shows as a warning.
4. **Download errors as CSV**, then **Confirm import (N rows)**. Rows are inserted as `source = manual` components through the same code as `storeComponent`, and the totals are recomputed.
5. The batch is stored in a new `payroll_import_batches` table (mirroring `employee_import_batches`, owned by the user, valid for 24 h). The run's status and `updated_at` are checked again on confirm, and the import is refused if the run left draft.

Out of scope: importing salaries, attendance or rule values. Those belong to their own modules.

---

## 6. Visual and interaction rules

These follow `DESIGN.md` (Lahore tilework register):

- Use `<x-stamp>` for every status. Money in tables is right-aligned and uses tabular figures.
- One primary button per screen, which is the **next workflow step**. Everything else is quiet or ghost.
- Drawers and modals trap focus, close with Esc, and return focus to the trigger.
- Mobile: the table collapses to rows of *name · net · stamp*. Tapping a row opens the drawer full-screen, and the bulk bar docks to the bottom.
- Loading: submit buttons show a busy state and disable to prevent double posts, which matters for calculate and finalize.
- No explanatory paragraphs. Help is a small `?` popover next to the control it explains, and its text comes from the saved branch values.

---

## 7. Build order

Each phase ships on its own, passes `php artisan test` and Pint, and keeps existing routes working.

1. **Foundation**: `<x-toast>`, `Toast` helper, confirm modal, inline field errors; remove both amber paragraphs; fix the "÷ 30" text so it uses the saved divisor.
   **Done.** Payroll pages use toasts. Other pages keep their own `session('status')` boxes until they are moved over, so no message shows twice.
2. **Periods index**: table with search, filters and sort; New-period drawer with month picker; rules moved to `/payroll/rules` with status checkboxes and a live preview line.
   **Done.** Net pay shows the currency code, and says "Mixed currencies" when a period's lines use more than one, instead of adding them together. Rule codes saved on a branch that no attendance status uses any more stay visible as "not in use", so saving the rules never drops them silently.
3. **Period page**: stepper, totals strip, warnings line, items table with filters; row drawer replacing the inline cards; "Pick employees" multi-select.
   **Done.** Employee snapshots are encrypted, so search, state filters and sorting run on an in-memory index of the period's lines (one decrypt pass, chunked), not in SQL. Each row opens a side panel that keeps its `#item-N` link, so errors and redirects reopen the same employee. Toasts sit in a popover so they stay above an open panel.
4. **Bulk**: selection model, sticky bar, bulk recalculate, adjust, remove and export endpoints; structured batch results.
5. **Export**: openspout, CSV and XLSX for a run, the periods list and a selection; formula-injection guard; audit entry.
6. **Import**: templates, upload, preview with per-cell errors, error CSV, confirm; `payroll_import_batches` migration.
7. **Polish**: mobile pass, keyboard pass, reduced motion, empty and error states, `impeccable` audit.

## 8. Tests to add

- Feature tests for each new route:
  - permission denied
  - another branch's run is hidden
  - non-draft run is rejected
  - separation-of-duties still enforced
- Bulk actions:
  - `all_matching` respects filters and branch visibility
  - the 500-row cap
  - one event recorded per action
- Export:
  - correct columns
  - formula-injection guard
  - XLSX opens with openspout reader
  - requires `payroll.export`
- Import:
  - template contains only the run's employees
  - each validation rule
  - confirm is idempotent (409 on second commit)
  - refused after run leaves draft
  - totals recomputed
- Rules page: preview line shows saved divisor, not 30.
- Regression: existing `PayrollCalculationTest` and `PayrollWorkflowTest` pass unchanged.

## 9. Decisions needed

1. Add `openspout/openspout` for Excel support. Alternative: CSV only, with no new dependency.
2. Should the import cover only manual adjustments (this plan) or also advance deduction amounts?
