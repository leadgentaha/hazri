<?php

namespace App\Http\Controllers;

use App\Models\AttendanceStatusOption;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchPayrollPolicy;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAdvanceRepayment;
use App\Models\EmployeeCompensationRecord;
use App\Models\PayrollAdjustment;
use App\Models\PayrollComponent;
use App\Models\PayrollEvent;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Payroll\AttendancePayrollCalculator;
use App\Support\Toast;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PayrollController extends Controller
{
    /** Employees shown per page on a payroll period. */
    public const ITEMS_PER_PAGE = 25;

    /** Plain wording for the amount and text checks shared by payroll forms. */
    private const MESSAGES = [
        'amount.required' => 'Enter an amount.',
        'amount.numeric' => 'Enter the amount as a number, e.g. 2500 or 2500.50.',
        'amount.gt' => 'Enter an amount greater than 0.',
        'amount.decimal' => 'Use at most 2 decimal places.',
        'amount.max' => 'This amount is too large.',
        'name.required' => 'Enter a reason, e.g. Bonus.',
        'reason.required' => 'Enter a reason for this adjustment.',
        'period_ends_on.after_or_equal' => 'The end date must be on or after the start date.',
        'period_month.required' => 'Choose the month this payroll covers.',
        'period_starts_on.required' => 'Choose the first day of the period.',
        'period_ends_on.required' => 'Choose the last day of the period.',
    ];

    /** Statuses a payroll period moves through, in order. */
    public const STATUSES = ['draft', 'reviewed', 'approved', 'finalized', 'paid'];

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('payroll.view'), 403);
        $branchIds = $request->user()->visibleBranchIds();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'net'])],
        ]);
        $canSeeSalary = $request->user()->can('employees.salary.view');
        $sort = ($filters['sort'] ?? 'newest') === 'net' && ! $canSeeSalary ? 'newest' : ($filters['sort'] ?? 'newest');

        $branches = Branch::query()->whereIn('id', $branchIds)->orderBy('name')->get(['id', 'name', 'code']);
        $runs = PayrollRun::query()->whereIn('payroll_runs.branch_id', $branchIds)
            ->with('branch:id,name,code')
            ->withCount(['items', 'items as uncalculated_count' => fn ($query) => $query->whereNull('calculation_snapshot')])
            ->when($canSeeSalary, fn ($query) => $query->withSum('items', 'net_total')
                ->withMin('items', 'currency_code')->withMax('items', 'currency_code'))
            ->when($filters['branch_id'] ?? null, fn ($query, $branchId) => $query->where('payroll_runs.branch_id', $branchId))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['year'] ?? null, fn ($query, $year) => $query->whereYear('period_starts_on', $year))
            ->when(trim((string) ($filters['search'] ?? '')), function ($query, string $search): void {
                $query->whereHas('branch', fn ($branch) => $branch->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            });
        match ($sort) {
            'oldest' => $runs->orderBy('period_starts_on')->orderBy('id'),
            'net' => $runs->orderByDesc('items_sum_net_total')->orderByDesc('period_starts_on'),
            default => $runs->orderByDesc('period_starts_on')->orderByDesc('id'),
        };

        return view('payroll.index', [
            'branches' => $branches,
            'runs' => $runs->paginate(20)->withQueryString(),
            'filters' => [...$filters, 'sort' => $sort],
            'years' => PayrollRun::query()->whereIn('branch_id', $branchIds)
                ->pluck('period_starts_on')->map(fn ($date) => $date->year)->unique()->sortDesc()->values(),
            'canSeeSalary' => $canSeeSalary,
            'suggestedMonth' => now()->format('Y-m'),
        ]);
    }

    public function rules(Request $request): View
    {
        abort_unless($request->user()->can('payroll.view'), 403);
        $branches = Branch::query()->whereIn('id', $request->user()->visibleBranchIds())->orderBy('name')->get();

        return view('payroll.rules', [
            'branches' => $branches,
            'policies' => $branches->mapWithKeys(fn (Branch $branch) => [
                $branch->id => BranchPayrollPolicy::forBranch($branch->id),
            ]),
            'statusOptions' => AttendanceStatusOption::query()
                ->whereIn('branch_id', $branches->pluck('id'))
                ->where('is_active', true)
                ->orderBy('label')
                ->get(['id', 'branch_id', 'code', 'label'])
                ->groupBy('branch_id'),
        ]);
    }

    /** Filters for the employee lines of one period. */
    public const ITEM_STATES = [
        'uncalculated' => 'Not calculated',
        'calculated' => 'Calculated',
        'warnings' => 'Has warnings',
        'manual' => 'Has manual lines',
        'advance' => 'Has advance deduction',
        'no_salary' => 'No salary record',
    ];

    public const ITEM_SORTS = [
        'added' => 'Order added',
        'name' => 'Name',
        'net' => 'Net pay, highest first',
        'deductions' => 'Deductions, highest first',
        'off_days' => 'Off days, most first',
    ];

    public function show(Request $request, PayrollRun $run): View
    {
        abort_unless($request->user()->can('payroll.view') && $request->user()->can('employees.salary.view'), 403);
        $run = $this->visibleRun($request, $run)->load('branch:id,name')->loadCount('items');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer'],
            'state' => ['nullable', Rule::in(array_keys(self::ITEM_STATES))],
            'sort' => ['nullable', Rule::in(array_keys(self::ITEM_SORTS))],
        ]);
        $filters['sort'] ??= 'added';

        // Snapshots are encrypted, so filtering and sorting happen on a small
        // in-memory index of the period's lines rather than in SQL.
        $index = $this->itemIndex($run);
        $ids = $this->filterItemIds($index, $filters, $run);
        $page = max(1, (int) $request->query('page', 1));
        $pageIds = $ids->forPage($page, self::ITEMS_PER_PAGE)->values();
        $pageItems = PayrollItem::query()->whereIn('id', $pageIds)->with([
            'employee:id,employee_code,full_name,department_id',
            'employee.department:id,name',
            'components',
            'adjustments',
        ])->get()->sortBy(fn (PayrollItem $item) => $pageIds->search($item->id))->values();
        $items = new LengthAwarePaginator($pageItems, $ids->count(), self::ITEMS_PER_PAGE, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        $openAdvances = $run->status === 'draft'
            ? EmployeeAdvance::query()
                ->whereIn('employee_id', $items->getCollection()->pluck('employee_id'))
                ->where('status', 'disbursed')
                ->with('repayments:id,advance_id,amount')
                ->orderBy('disbursed_on')
                ->get()
                ->map(function (EmployeeAdvance $advance) {
                    $advance->setAttribute('outstanding_minor', $this->advanceOutstanding($advance));

                    return $advance;
                })
                ->filter(fn (EmployeeAdvance $advance) => $advance->outstanding_minor > 0)
                ->groupBy('employee_id')
            : collect();

        $totals = $run->items()->toBase()
            ->selectRaw('COALESCE(SUM(earnings_total), 0) as earnings, COALESCE(SUM(deductions_total), 0) as deductions, COALESCE(SUM(net_total), 0) as net')
            ->selectRaw('MIN(currency_code) as min_currency, MAX(currency_code) as max_currency')
            ->first();

        return view('payroll.show', [
            'run' => $run,
            'policy' => BranchPayrollPolicy::forBranch((int) $run->branch_id),
            'items' => $items,
            'openAdvances' => $openAdvances,
            'filters' => $filters,
            'totals' => $totals,
            'checks' => $this->runChecks($index),
            'steps' => $this->workflowSteps($run),
            'departments' => Department::query()->where('branch_id', $run->branch_id)->orderBy('name')->get(['id', 'name']),
            'eligible' => $run->status === 'draft' && $request->user()->can('payroll.create')
                ? $this->eligibleEmployeesWithSalaryFlag($request, $run)
                : collect(),
        ]);
    }

    /**
     * One decrypted summary per employee line of the period.
     *
     * @return Collection<int, array{id: int, name: string, code: string, current_name: string, current_code: string, department_id: ?int, net: float, deductions: float, off_days: float, calculated: bool, warning: bool, unreviewed: bool, unmarked: bool, future: bool, no_salary: bool}>
     */
    private function itemIndex(PayrollRun $run): Collection
    {
        $index = collect();
        $run->items()->with('employee:id,employee_code,full_name,department_id')
            ->select(['id', 'payroll_run_id', 'employee_id', 'employee_snapshot', 'calculation_snapshot', 'salary_snapshot', 'net_total', 'deductions_total'])
            ->chunkById(500, function ($items) use ($index): void {
                foreach ($items as $item) {
                    $summary = $item->calculation_snapshot;
                    $row = [
                        'id' => $item->id,
                        'name' => (string) ($item->employee_snapshot['full_name'] ?? $item->employee?->full_name ?? ''),
                        'code' => (string) ($item->employee_snapshot['employee_code'] ?? $item->employee?->employee_code ?? ''),
                        'current_name' => (string) ($item->employee?->full_name ?? ''),
                        'current_code' => (string) ($item->employee?->employee_code ?? ''),
                        'department_id' => $item->employee?->department_id,
                        'net' => (float) $item->net_total,
                        'deductions' => (float) $item->deductions_total,
                        'off_days' => (float) ($summary['off_days'] ?? -1),
                        'calculated' => (bool) $summary,
                        'unreviewed' => ($summary['unreviewed_records'] ?? 0) > 0,
                        'unmarked' => ($summary['unmarked_days'] ?? 0) > 0,
                        'future' => ($summary['future_days'] ?? 0) > 0,
                        'no_salary' => $item->salary_snapshot === null,
                    ];
                    $row['warning'] = $row['unreviewed'] || $row['unmarked'] || $row['future'];
                    $index->put($item->id, $row);
                }
            });

        return $index;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $index
     * @param  array<string, mixed>  $filters
     * @return Collection<int, int> item ids in display order
     */
    private function filterItemIds(Collection $index, array $filters, PayrollRun $run): Collection
    {
        $rows = $index->values();
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        if ($search !== '') {
            $rows = $rows->filter(fn (array $row) => collect([$row['name'], $row['code'], $row['current_name'], $row['current_code']])
                ->contains(fn (string $value) => str_contains(mb_strtolower($value), $search)));
        }
        if (! empty($filters['department_id'])) {
            $rows = $rows->where('department_id', (int) $filters['department_id']);
        }
        $state = $filters['state'] ?? null;
        if (in_array($state, ['manual', 'advance'], true)) {
            $withLines = PayrollComponent::query()
                ->whereIn('payroll_item_id', $run->items()->select('id'))
                ->when($state === 'manual', fn ($query) => $query->where('source', 'manual'))
                ->when($state === 'advance', fn ($query) => $query->where('source', 'like', 'advance:%'))
                ->distinct()->pluck('payroll_item_id')->flip();
            $rows = $rows->filter(fn (array $row) => $withLines->has($row['id']));
        }
        $rows = match ($state) {
            'uncalculated' => $rows->where('calculated', false),
            'calculated' => $rows->where('calculated', true),
            'warnings' => $rows->where('warning', true),
            'no_salary' => $rows->where('no_salary', true),
            default => $rows,
        };
        $rows = match ($filters['sort'] ?? 'added') {
            'name' => $rows->sortBy([fn ($a, $b) => strnatcasecmp($a['name'], $b['name']), ['id', 'asc']]),
            'net' => $rows->sortBy([['net', 'desc'], ['id', 'asc']]),
            'deductions' => $rows->sortBy([['deductions', 'desc'], ['id', 'asc']]),
            'off_days' => $rows->sortBy([['off_days', 'desc'], ['id', 'asc']]),
            default => $rows->sortBy('id'),
        };

        return $rows->pluck('id')->values();
    }

    /**
     * Problems across the whole period worth fixing before review, as counts of people.
     *
     * @param  Collection<int, array<string, mixed>>  $index
     * @return array<string, int>
     */
    private function runChecks(Collection $index): array
    {
        return [
            'uncalculated' => $index->where('calculated', false)->count(),
            'unreviewed' => $index->where('unreviewed', true)->count(),
            'future' => $index->where('future', true)->count(),
            'unmarked' => $index->where('unmarked', true)->count(),
            'no_salary' => $index->where('no_salary', true)->count(),
        ];
    }

    /**
     * The five workflow steps with who completed each and when.
     *
     * @return list<array{key: string, label: string, done: bool, current: bool, by: ?string, at: ?CarbonInterface}>
     */
    private function workflowSteps(PayrollRun $run): array
    {
        $names = User::query()->whereIn('id', array_filter([$run->created_by, $run->reviewed_by, $run->approved_by, $run->finalized_by]))
            ->pluck('name', 'id');
        $paidEvent = $run->status === 'paid'
            ? $run->events()->where('event', 'paid')->latest('created_at')->first(['actor_id', 'created_at'])
            : null;
        $position = array_search($run->status, self::STATUSES, true);
        $steps = [
            ['key' => 'draft', 'label' => 'Draft', 'by' => $run->created_by, 'at' => $run->created_at],
            ['key' => 'reviewed', 'label' => 'Reviewed', 'by' => $run->reviewed_by, 'at' => $run->reviewed_at],
            ['key' => 'approved', 'label' => 'Approved', 'by' => $run->approved_by, 'at' => $run->approved_at],
            ['key' => 'finalized', 'label' => 'Finalized', 'by' => $run->finalized_by, 'at' => $run->finalized_at],
            ['key' => 'paid', 'label' => 'Paid', 'by' => $paidEvent?->actor_id, 'at' => $run->paid_on],
        ];
        if ($paidEvent && ! $names->has($paidEvent->actor_id)) {
            $names[$paidEvent->actor_id] = User::query()->whereKey($paidEvent->actor_id)->value('name');
        }

        return array_map(fn (array $step, int $index) => [
            ...$step,
            'by' => $index <= $position && $step['by'] ? ($names[$step['by']] ?? null) : null,
            'at' => $index <= $position ? $step['at'] : null,
            'done' => $index < $position || ($index === $position && $run->status === 'paid'),
            'current' => $index === $position && $run->status !== 'paid',
        ], $steps, array_keys($steps));
    }

    /**
     * Active employees of the run's branch who joined by the period end and
     * are not in the run yet.
     *
     * @return Builder<Employee>
     */
    private function eligibleEmployees(Request $request, PayrollRun $run)
    {
        return Employee::query()->visibleTo($request->user())
            ->where('employees.branch_id', $run->branch_id)
            ->where('employees.status', 'active')
            ->whereNull('employees.archived_at')
            ->where(fn ($query) => $query->whereNull('employees.joining_date')
                ->orWhereDate('employees.joining_date', '<=', $run->period_ends_on->toDateString()))
            ->whereNotIn('employees.id', $run->items()->select('employee_id'))
            ->orderBy('employees.employee_code');
    }

    /**
     * @return Collection<int, Employee>
     */
    private function eligibleEmployeesWithSalaryFlag(Request $request, PayrollRun $run)
    {
        $employees = $this->eligibleEmployees($request, $run)
            ->with('department:id,name')
            ->limit(1000)
            ->get(['employees.id', 'employees.employee_code', 'employees.full_name', 'employees.department_id']);
        $withSalary = EmployeeCompensationRecord::query()
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereDate('effective_from', '<=', $run->period_ends_on)
            ->where(fn ($query) => $query->whereNull('effective_until')
                ->orWhereDate('effective_until', '>=', $run->period_ends_on))
            ->distinct()->pluck('employee_id')->flip();

        return $employees->each(fn (Employee $employee) => $employee->setAttribute('has_salary', $withSalary->has($employee->id)));
    }

    public function storeRun(Request $request): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $wholeMonth = $request->input('range', 'custom') === 'month';
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'range' => ['nullable', Rule::in(['month', 'custom'])],
            'period_month' => [Rule::requiredIf($wholeMonth), 'nullable', 'date_format:Y-m'],
            'period_starts_on' => [Rule::requiredIf(! $wholeMonth), 'nullable', 'date_format:Y-m-d'],
            'period_ends_on' => [Rule::requiredIf(! $wholeMonth), 'nullable', 'date_format:Y-m-d', 'after_or_equal:period_starts_on'],
        ], self::MESSAGES);
        if ($wholeMonth) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $data['period_month']);
            $data['period_starts_on'] = $month->startOfMonth()->toDateString();
            $data['period_ends_on'] = $month->endOfMonth()->toDateString();
        }
        $data = Arr::only($data, ['branch_id', 'period_starts_on', 'period_ends_on']);
        $this->authorizeBranch($request, (int) $data['branch_id']);
        $run = DB::transaction(function () use ($data, $request): PayrollRun {
            Branch::query()->lockForUpdate()->findOrFail($data['branch_id']);
            if (PayrollRun::query()->where('branch_id', $data['branch_id'])
                ->whereDate('period_starts_on', $data['period_starts_on'])
                ->whereDate('period_ends_on', $data['period_ends_on'])->exists()) {
                throw ValidationException::withMessages([
                    $request->input('range') === 'month' ? 'period_month' : 'period_starts_on' => 'A payroll period with these dates already exists for this branch.',
                ]);
            }
            $run = PayrollRun::query()->create([
                ...$data,
                'created_by' => $request->user()->id,
            ]);
            $this->recordEvent($request, $run, 'created');

            return $run;
        });

        return redirect()->route('payroll.runs.show', $run)
            ->with('toast', Toast::success('Draft period created', 'Add employees to continue.'));
    }

    public function storeItem(Request $request, PayrollRun $run): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);
        $data = $request->validate([
            'employee_code' => ['required', 'string', 'max:64'],
            'currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        [$employee, $compensation] = DB::transaction(function () use ($data, $request, $run): array {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            abort_unless($run->status === 'draft', 409);
            $employee = Employee::query()->visibleTo($request->user())
                ->where('employee_code', trim($data['employee_code']))
                ->where('branch_id', $run->branch_id)->first();
            if (! $employee) {
                throw ValidationException::withMessages([
                    'employee_code' => 'No employee with code "'.trim($data['employee_code']).'" in '.$run->branch()->value('name').'.',
                ]);
            }
            if ($run->items()->where('employee_id', $employee->id)->exists()) {
                throw ValidationException::withMessages([
                    'employee_code' => $employee->full_name.' is already in this period.',
                ]);
            }
            $compensation = $this->compensationFor($employee, $run);
            if ($compensation && strtoupper($data['currency_code']) !== $compensation->currency_code) {
                throw ValidationException::withMessages([
                    'currency_code' => 'Use '.$compensation->currency_code.', the currency of this employee\'s salary record.',
                ]);
            }
            $this->createItem($run, $employee, $compensation, strtoupper($data['currency_code']));
            $this->recordEvent($request, $run, 'employee_added', 'employee_id='.$employee->id);

            return [$employee, $compensation];
        });

        return back()->with('toast', Toast::success(
            "{$employee->full_name} added",
            $compensation ? 'Calculate to fill the salary lines.' : 'No salary record for this period. Enter lines manually or add a salary record first.',
        ));
    }

    /**
     * Adds every employee of the run's branch who is active, has joined by
     * the period end, has a salary record and is not yet in the run. Employees
     * without a salary record are skipped and named in the message.
     */
    public function storeAllItems(Request $request, PayrollRun $run): RedirectResponse
    {
        return $this->addEligible($request, $run, null);
    }

    /** Adds the employees ticked in the picker, with the same rules as adding everyone. */
    public function storeSelectedItems(Request $request, PayrollRun $run): RedirectResponse
    {
        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1', 'max:1000'],
            'employee_ids.*' => ['integer'],
        ], ['employee_ids.required' => 'Tick at least one employee to add.']);

        return $this->addEligible($request, $run, array_map('intval', $data['employee_ids']));
    }

    /** @param  list<int>|null  $onlyIds */
    private function addEligible(Request $request, PayrollRun $run, ?array $onlyIds): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);

        [$added, $skipped] = DB::transaction(function () use ($request, $run, $onlyIds): array {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            abort_unless($run->status === 'draft', 409);
            $employees = $this->eligibleEmployees($request, $run)
                ->when($onlyIds !== null, fn ($query) => $query->whereIn('employees.id', $onlyIds))
                ->get();
            $added = 0;
            $skipped = [];
            foreach ($employees as $employee) {
                $compensation = $this->compensationFor($employee, $run);
                if (! $compensation) {
                    $skipped[] = $employee->employee_code;

                    continue;
                }
                $this->createItem($run, $employee, $compensation, $compensation->currency_code);
                $added++;
            }
            if ($added > 0) {
                $this->recordEvent($request, $run, 'employees_bulk_added', 'count='.$added);
            }

            return [$added, $skipped];
        });

        $addedText = $added === 1 ? '1 employee added' : "{$added} employees added";
        if ($skipped !== []) {
            return back()->with('toast', Toast::warning(
                $added === 0 ? 'No employees added' : $addedText.' · '.count($skipped).' skipped',
                'No salary record for this period: '.implode(', ', $skipped).'.',
            ));
        }
        if ($added === 0) {
            return back()->with('toast', Toast::info('No employees added', $onlyIds === null
                ? 'Everyone eligible in this branch is already in this period.'
                : 'The ticked employees are already in this period or are no longer eligible.'));
        }

        return back()->with('toast', Toast::success($addedText, 'Calculate to fill their salary lines.'));
    }

    private function compensationFor(Employee $employee, PayrollRun $run): ?EmployeeCompensationRecord
    {
        return EmployeeCompensationRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('effective_from', '<=', $run->period_ends_on)
            ->where(fn ($query) => $query->whereNull('effective_until')
                ->orWhereDate('effective_until', '>=', $run->period_ends_on))
            ->orderByDesc('effective_from')->first();
    }

    private function createItem(PayrollRun $run, Employee $employee, ?EmployeeCompensationRecord $compensation, string $currency): PayrollItem
    {
        $attendance = $employee->attendanceRecords()
            ->with('statusOption:id,code,label')
            ->whereDate('work_date', '>=', $run->period_starts_on->toDateString())
            ->whereDate('work_date', '<=', $run->period_ends_on->toDateString())
            ->where('workflow_state', 'reviewed')
            ->orderBy('work_date')->get()
            ->map(fn ($record) => [
                'work_date' => $record->work_date->toDateString(),
                'status' => $record->statusOption?->code,
                'check_in' => $record->check_in,
                'check_out' => $record->check_out,
                'reviewed_at' => $record->reviewed_at?->toIso8601String(),
            ])->all();

        return PayrollItem::query()->create([
            'payroll_run_id' => $run->id,
            'employee_id' => $employee->id,
            'currency_code' => $currency,
            'employee_snapshot' => [
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
                'branch_name' => $run->branch()->value('name'),
            ],
            'salary_snapshot' => $compensation ? [
                'basic_salary' => $compensation->basic_salary,
                'currency_code' => $compensation->currency_code,
                'allowances' => $compensation->allowances,
                'effective_from' => $compensation->effective_from->toDateString(),
                'effective_until' => $compensation->effective_until?->toDateString(),
            ] : null,
            'attendance_snapshot' => $attendance,
        ]);
    }

    public function storeComponent(Request $request, PayrollRun $run, PayrollItem $item): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);
        abort_unless($run->status === 'draft' && (int) $item->payroll_run_id === (int) $run->id, 404);
        $bag = self::itemBag($item);
        $data = $this->inBag($bag, $item, fn () => $request->validate([
            'component_type' => ['required', Rule::in(['earning', 'deduction'])],
            'name' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], self::MESSAGES));

        $this->inBag($bag, $item, fn () => DB::transaction(function () use ($data, $item, $request, $run): void {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            abort_unless($run->status === 'draft', 409);
            $item = PayrollItem::query()->lockForUpdate()->findOrFail($item->id);
            PayrollComponent::query()->create([
                ...$data,
                'payroll_item_id' => $item->id,
                'created_by' => $request->user()->id,
            ]);
            [$earnings, $deductions] = $this->componentTotals($item);
            if ($deductions > $earnings) {
                throw ValidationException::withMessages([
                    'amount' => 'Deductions would be more than earnings for this employee. Lower the amount or add an earning first.',
                ]);
            }
            $item->update([
                'earnings_total' => $this->formatMinorUnits($earnings),
                'deductions_total' => $this->formatMinorUnits($deductions),
                'net_total' => $this->formatMinorUnits($earnings - $deductions),
            ]);
            $this->recordEvent($request, $run, 'component_added', 'payroll_item_id='.$item->id);
        }));

        return $this->backToItem($item)->with('toast', Toast::success(
            ucfirst($data['component_type']).' added',
            $data['name'].' · '.$item->currency_code.' '.number_format((float) $data['amount'], 2).' for '.self::itemName($item).'.',
        ));
    }

    public function calculateItem(Request $request, PayrollRun $run, PayrollItem $item, AttendancePayrollCalculator $calculator): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);
        abort_unless($run->status === 'draft' && (int) $item->payroll_run_id === (int) $run->id, 404);

        $this->inBag(self::itemBag($item), $item, fn () => DB::transaction(function () use ($calculator, $item, $request, $run): void {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            abort_unless($run->status === 'draft', 409);
            $item = PayrollItem::query()->lockForUpdate()->findOrFail($item->id);
            $result = $calculator->calculate(
                $item->employee()->firstOrFail(),
                $run->period_starts_on,
                $run->period_ends_on,
                BranchPayrollPolicy::forBranch((int) $run->branch_id),
            );
            if ($result['summary']['currency_code'] !== $item->currency_code) {
                throw ValidationException::withMessages([
                    'calculation' => 'The salary record currency differs from this payroll line\'s currency.',
                ]);
            }

            // Recalculating replaces only earlier calculated lines; manual lines stay.
            $item->components()->where('source', 'calculated')->delete();
            foreach (['earning' => $result['earnings'], 'deduction' => $result['deductions']] as $type => $lines) {
                foreach ($lines as $line) {
                    if ($line['amount'] <= 0) {
                        continue;
                    }
                    PayrollComponent::query()->create([
                        'payroll_item_id' => $item->id,
                        'component_type' => $type,
                        'source' => 'calculated',
                        'name' => $line['name'],
                        'amount' => $this->formatMinorUnits($line['amount']),
                        'notes' => $line['notes'],
                        'created_by' => $request->user()->id,
                    ]);
                }
            }
            [$earnings, $deductions] = $this->componentTotals($item);
            if ($deductions > $earnings) {
                throw ValidationException::withMessages([
                    'calculation' => 'Deductions are more than earnings. Check this employee\'s attendance, leave and manual lines.',
                ]);
            }
            $item->update([
                'earnings_total' => $this->formatMinorUnits($earnings),
                'deductions_total' => $this->formatMinorUnits($deductions),
                'net_total' => $this->formatMinorUnits($earnings - $deductions),
                'calculation_snapshot' => $result['summary'],
            ]);
            $this->recordEvent($request, $run, 'calculated', 'payroll_item_id='.$item->id);
        }));
        $item->refresh();

        return $this->backToItem($item)->with('toast', Toast::success(
            self::itemName($item).' calculated',
            'Net '.$item->currency_code.' '.number_format((float) $item->net_total, 2).'. Manual lines were kept.',
        ));
    }

    public function calculateRun(Request $request, PayrollRun $run, AttendancePayrollCalculator $calculator): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);
        abort_unless($run->status === 'draft', 409);
        $failed = [];
        $calculated = 0;
        foreach ($run->items()->with('employee:id,employee_code,full_name')->orderBy('id')->get()->values() as $position => $item) {
            try {
                $this->calculateItem($request, $run, $item, $calculator);
                $calculated++;
            } catch (ValidationException $exception) {
                $failed[] = [
                    'item' => $item,
                    'message' => (string) collect($exception->errors())->flatten()->first(),
                    'page' => intdiv($position, self::ITEMS_PER_PAGE) + 1,
                ];
            }
        }
        if ($failed !== []) {
            $redirect = back();
            foreach ($failed as $failure) {
                $redirect = $redirect->withErrors(['calculation' => $failure['message']], self::itemBag($failure['item']));
            }

            return $redirect->with('toast', Toast::warning(
                ($calculated === 1 ? '1 calculated' : "{$calculated} calculated").' · '.count($failed).' need attention',
                'Fix these employees, then calculate again.',
                array_map(fn (array $failure): array => [
                    'label' => self::itemName($failure['item']),
                    'text' => $failure['message'],
                    'url' => route('payroll.runs.show', ['run' => $run, 'page' => $failure['page']]).'#item-'.$failure['item']->id,
                ], $failed),
            ));
        }

        return back()->with('toast', Toast::success(
            $calculated === 1 ? '1 employee calculated' : "{$calculated} employees calculated",
            'Salary, off-day and late lines come from attendance. Manual lines were kept.',
        ));
    }

    /**
     * Deduct part or all of a disbursed advance in a draft payroll. The
     * repayment record is created when the payroll is finalized.
     */
    public function storeAdvanceDeduction(Request $request, PayrollRun $run, PayrollItem $item): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);
        abort_unless($run->status === 'draft' && (int) $item->payroll_run_id === (int) $run->id, 404);
        $bag = 'advance'.(int) $request->input('advance_id');
        $data = $this->inBag($bag, $item, fn () => $request->validate([
            'advance_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
        ], self::MESSAGES));

        $this->inBag($bag, $item, fn () => DB::transaction(function () use ($data, $item, $request, $run): void {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            abort_unless($run->status === 'draft', 409);
            $item = PayrollItem::query()->lockForUpdate()->findOrFail($item->id);
            $advance = EmployeeAdvance::query()->lockForUpdate()
                ->where('employee_id', $item->employee_id)
                ->findOrFail($data['advance_id']);
            if ($advance->status !== 'disbursed') {
                throw ValidationException::withMessages(['advance_id' => 'Only a disbursed advance can be deducted.']);
            }
            if ($advance->currency_code !== $item->currency_code) {
                throw ValidationException::withMessages(['advance_id' => 'The advance currency must match the payroll currency.']);
            }
            $source = 'advance:'.$advance->id;
            $item->components()->where('source', $source)->delete();
            $outstanding = $this->advanceOutstanding($advance);
            if ($this->minorUnits($data['amount']) > $outstanding) {
                throw ValidationException::withMessages([
                    'amount' => 'Only '.$this->formatMinorUnits($outstanding).' is still owed on this advance, counting other unfinalized payrolls.',
                ]);
            }
            PayrollComponent::query()->create([
                'payroll_item_id' => $item->id,
                'component_type' => 'deduction',
                'source' => $source,
                'name' => 'Advance repayment (advance #'.$advance->id.')',
                'amount' => $this->formatMinorUnits($this->minorUnits($data['amount'])),
                'notes' => 'Recorded as an advance repayment when this payroll is finalized.',
                'created_by' => $request->user()->id,
            ]);
            [$earnings, $deductions] = $this->componentTotals($item);
            if ($deductions > $earnings) {
                throw ValidationException::withMessages(['amount' => 'Deductions would exceed earnings for this employee.']);
            }
            $item->update([
                'earnings_total' => $this->formatMinorUnits($earnings),
                'deductions_total' => $this->formatMinorUnits($deductions),
                'net_total' => $this->formatMinorUnits($earnings - $deductions),
            ]);
            $this->recordEvent($request, $run, 'advance_deduction_added', 'payroll_item_id='.$item->id.';advance_id='.$advance->id);
        }));

        return $this->backToItem($item)->with('toast', Toast::success(
            'Advance deduction added',
            'The repayment is recorded when this payroll is finalized.',
        ));
    }

    public function updatePolicy(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($request->user()->can('payroll.policy.manage'), 403);
        $this->authorizeBranch($request, (int) $branch->id);
        // The rules page sends status codes as checkboxes; older clients send one comma-separated string.
        if (is_array($request->input('off_status_codes'))) {
            $request->merge(['off_status_codes' => implode(',', array_filter(array_map('strval', $request->input('off_status_codes'))))]);
        }
        $data = $request->validateWithBag('policy'.$branch->id, [
            'off_status_codes' => ['nullable', 'string', 'max:120', 'regex:/^\s*[A-Za-z0-9_-]+(\s*,\s*[A-Za-z0-9_-]+)*\s*$/'],
            'lates_per_deducted_day' => ['required', 'integer', 'min:1', 'max:31'],
            'allowed_off_days_per_month' => ['required', 'numeric', 'min:0', 'max:31', 'decimal:0,2'],
            'daily_rate_divisor' => ['required', 'integer', 'min:1', 'max:31'],
        ]);
        $policy = BranchPayrollPolicy::forBranch((int) $branch->id);
        $before = $policy->exists ? $policy->only(array_keys(BranchPayrollPolicy::DEFAULTS)) : null;
        $policy->fill([
            ...$data,
            'off_status_codes' => preg_replace('/\s+/', '', strtolower((string) ($data['off_status_codes'] ?? ''))),
            'auto_absent_enabled' => $request->boolean('auto_absent_enabled'),
            'late_deduction_enabled' => $request->boolean('late_deduction_enabled'),
            'updated_by' => $request->user()->id,
        ])->save();
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => 'payroll.policy_updated',
            'subject_type' => BranchPayrollPolicy::class,
            'subject_id' => $policy->id,
            'properties' => [
                'branch_id' => $branch->id,
                'before' => $before,
                'after' => $policy->only(array_keys(BranchPayrollPolicy::DEFAULTS)),
            ],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return back()->with('toast', Toast::success(
            "Rules saved for {$branch->name}",
            'They apply the next time a draft is calculated.',
        ));
    }

    public function deleteComponent(Request $request, PayrollRun $run, PayrollItem $item, PayrollComponent $component): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);
        abort_unless($run->status === 'draft' && (int) $item->payroll_run_id === (int) $run->id
            && (int) $component->payroll_item_id === (int) $item->id, 404);

        $this->inBag(self::itemBag($item), $item, fn () => DB::transaction(function () use ($component, $item, $request, $run): void {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            abort_unless($run->status === 'draft', 409);
            $component->delete();
            [$earnings, $deductions] = $this->componentTotals($item);
            if ($deductions > $earnings) {
                throw ValidationException::withMessages([
                    'component' => 'This earning can\'t be removed: deductions would be more than the remaining earnings.',
                ]);
            }
            $item->update([
                'earnings_total' => $this->formatMinorUnits($earnings),
                'deductions_total' => $this->formatMinorUnits($deductions),
                'net_total' => $this->formatMinorUnits($earnings - $deductions),
            ]);
            $this->recordEvent($request, $run, 'component_removed', 'payroll_item_id='.$item->id);
        }));

        return $this->backToItem($item)->with('toast', Toast::success(
            'Line removed',
            $component->name.' was removed from '.self::itemName($item).'. Totals updated.',
        ));
    }

    public function transition(Request $request, PayrollRun $run, string $action): RedirectResponse
    {
        $permission = [
            'review' => 'payroll.review',
            'approve' => 'payroll.approve',
            'finalize' => 'payroll.finalize',
            'paid' => 'payroll.mark-paid',
        ][$action] ?? null;
        abort_unless(
            $permission && $request->user()->can($permission) && $request->user()->can('employees.salary.view'),
            403
        );
        $run = $this->visibleRun($request, $run);

        DB::transaction(function () use ($action, $request, $run): void {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            if ($action === 'review') {
                abort_unless($run->status === 'draft' && $run->items()->exists(), 409);
                abort_unless((int) $run->created_by !== (int) $request->user()->id, 403, 'The person who created this payroll cannot review it.');
                $run->update(['status' => 'reviewed', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
            } elseif ($action === 'approve') {
                abort_unless($run->status === 'reviewed', 409);
                abort_unless((int) $run->created_by !== (int) $request->user()->id
                    && (int) $run->reviewed_by !== (int) $request->user()->id, 403, 'Approval must come from a user who did not create or review this payroll.');
                $run->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
            } elseif ($action === 'finalize') {
                abort_unless($run->status === 'approved', 409);
                abort_unless((int) $run->approved_by !== (int) $request->user()->id, 403, 'The approver cannot also finalize this payroll.');
                $this->recordAdvanceRepayments($request, $run);
                $run->update(['status' => 'finalized', 'finalized_by' => $request->user()->id, 'finalized_at' => now()]);
            } else {
                abort_unless($run->status === 'finalized', 409);
                $data = $request->validate(['paid_on' => ['required', 'date_format:Y-m-d']]);
                $run->update(['status' => 'paid', 'paid_on' => $data['paid_on']]);
            }
            $this->recordEvent($request, $run, $action);
        });

        $run->refresh();

        return back()->with('toast', match ($action) {
            'review' => Toast::success('Marked as reviewed', 'Next: approval by a user who did not create or review it.'),
            'approve' => Toast::success('Payroll approved', 'Next: finalization by a user other than the approver.'),
            'finalize' => Toast::success('Payroll finalized', 'Totals are locked. Corrections are recorded as separate adjustments.'),
            default => Toast::success('Marked as paid', 'Paid on '.$run->paid_on?->format('j M Y').'.'),
        });
    }

    public function storeAdjustment(Request $request, PayrollRun $run, PayrollItem $item): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);
        abort_unless(in_array($run->status, ['finalized', 'paid'], true)
            && (int) $item->payroll_run_id === (int) $run->id, 404);
        $data = $this->inBag('adjust'.$item->id, $item, fn () => $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'reason' => ['required', 'string', 'max:1000'],
        ], self::MESSAGES));
        PayrollAdjustment::query()->create([
            ...$data,
            'payroll_item_id' => $item->id,
            'currency_code' => $item->currency_code,
            'created_by' => $request->user()->id,
            'created_at' => now(),
        ]);
        $this->recordEvent($request, $run, 'adjustment_recorded', 'payroll_item_id='.$item->id);

        return $this->backToItem($item)->with('toast', Toast::success(
            'Adjustment recorded',
            'Kept separately. The finalized payroll is unchanged.',
        ));
    }

    public function printRun(Request $request, PayrollRun $run): View
    {
        abort_unless($request->user()->can('payroll.view') && $request->user()->can('payroll.print') && $request->user()->can('employees.salary.view'), 403);
        $run = $this->visibleRun($request, $run)->load('branch:id,name');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer'],
            'state' => ['nullable', Rule::in(array_keys(self::ITEM_STATES))],
            'sort' => ['nullable', Rule::in(array_keys(self::ITEM_SORTS))],
            'item_ids' => ['nullable', 'array', 'max:500'],
            'item_ids.*' => ['integer'],
        ]);
        $filters['sort'] ??= 'added';

        $index = $this->itemIndex($run);
        $ids = $this->filterItemIds($index, $filters, $run);
        $selectedItemIds = array_values(array_unique(array_map('intval', $filters['item_ids'] ?? [])));
        if ($selectedItemIds !== []) {
            $ids = $ids->intersect($selectedItemIds)->values();
        }

        $items = PayrollItem::query()->whereIn('id', $ids->take(500))->with([
            'employee:id,employee_code,full_name,department_id',
            'employee.department:id,name',
            'components',
            'adjustments',
        ])->get()->sortBy(fn (PayrollItem $item) => $ids->search($item->id))->values();

        return view('payroll.print-run', [
            'run' => $run,
            'items' => $items,
            'truncated' => $ids->count() > 500,
            'totalMatching' => $ids->count(),
            'appliedFilters' => array_filter([
                'Branch' => $run->branch->name,
                'Period' => $run->period_starts_on->format('j M Y').' – '.$run->period_ends_on->format('j M Y'),
                'Status' => ucfirst($run->status),
                'Department' => ! empty($filters['department_id']) ? Department::find($filters['department_id'])?->name : null,
                'State' => $filters['state'] ?? null,
                'Search' => $filters['search'] ?? null,
                'Selected' => $selectedItemIds !== [] ? count($selectedItemIds).' employee(s)' : null,
            ]),
            'backUrl' => route('payroll.runs.show', $run),
        ]);
    }

    public function printSlips(Request $request, PayrollRun $run): View
    {
        abort_unless($request->user()->can('payroll.print')
            && $request->user()->can('employees.salary.view')
            && $request->user()->can('employees.salary.print'), 403);
        $run = $this->visibleRun($request, $run)->load('branch:id,name');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer'],
            'item_ids' => ['nullable', 'array', 'max:200'],
            'item_ids.*' => ['integer'],
        ]);

        $index = $this->itemIndex($run);
        $ids = $this->filterItemIds($index, $filters + ['sort' => 'added'], $run);
        $selectedItemIds = array_values(array_unique(array_map('intval', $filters['item_ids'] ?? [])));
        if ($selectedItemIds !== []) {
            $ids = $ids->intersect($selectedItemIds)->values();
        }

        $items = PayrollItem::query()->whereIn('id', $ids->take(200))->with([
            'employee.branch',
            'employee.department:id,name',
            'components',
            'adjustments',
        ])->get()->sortBy(fn (PayrollItem $item) => $ids->search($item->id))->values();

        return view('payroll.print-slips', [
            'run' => $run,
            'items' => $items,
            'backUrl' => route('payroll.runs.show', $run),
        ]);
    }

    public function slip(Request $request, PayrollRun $run, PayrollItem $item): Response
    {
        abort_unless($request->user()->can('payroll.print')
            && $request->user()->can('employees.salary.view')
            && $request->user()->can('employees.salary.print'), 403);
        $run = $this->visibleRun($request, $run);
        abort_unless((int) $item->payroll_run_id === (int) $run->id
            && in_array($run->status, ['finalized', 'paid'], true), 404);
        $item->load(['employee.branch', 'components', 'adjustments']);

        return Pdf::loadView('payroll.slip', compact('run', 'item'))
            ->setPaper('a4')
            ->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false])
            ->download('payslip-'.($item->employee_snapshot['employee_code'] ?? $item->employee->employee_code).'-'.$run->period_starts_on->format('Y-m-d').'.pdf');
    }

    /** Error bag for the forms of one employee line, so errors show beside that employee. */
    public static function itemBag(PayrollItem $item): string
    {
        return 'item'.$item->id;
    }

    private static function itemName(PayrollItem $item): string
    {
        return (string) ($item->employee_snapshot['full_name'] ?? $item->employee?->full_name ?? 'Employee #'.$item->employee_id);
    }

    /**
     * Runs $callback and files any validation error under $bag, returning
     * the user to that employee's line.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function inBag(string $bag, PayrollItem $item, callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            throw $exception->errorBag($bag)->redirectTo($this->itemUrl($item));
        }
    }

    /** Back to the page the user came from, scrolled to this employee's line. */
    private function backToItem(PayrollItem $item): RedirectResponse
    {
        return redirect()->to($this->itemUrl($item));
    }

    private function itemUrl(PayrollItem $item): string
    {
        return strtok(url()->previous(), '#').'#item-'.$item->id;
    }

    private function visibleRun(Request $request, PayrollRun $run): PayrollRun
    {
        $this->authorizeBranch($request, (int) $run->branch_id);

        return $run;
    }

    private function authorizePayrollManagement(Request $request): void
    {
        abort_unless($request->user()->can('payroll.create')
            && $request->user()->can('employees.salary.view'), 403);
    }

    private function authorizeBranch(Request $request, int $branchId): void
    {
        abort_unless(in_array($branchId, $request->user()->visibleBranchIds(), true), 404);
    }

    /**
     * Turn advance deductions in a payroll being finalized into repayment
     * records, so the advance balance and payroll always agree.
     */
    private function recordAdvanceRepayments(Request $request, PayrollRun $run): void
    {
        $components = PayrollComponent::query()
            ->whereIn('payroll_item_id', $run->items()->select('id'))
            ->where('source', 'like', 'advance:%')
            ->get();
        foreach ($components as $component) {
            $advance = EmployeeAdvance::query()->lockForUpdate()->find((int) substr($component->source, 8));
            $amount = $this->minorUnits($component->amount);
            if (! $advance || $advance->status !== 'disbursed' || $amount > $this->advanceOutstanding($advance, $run->id)) {
                throw ValidationException::withMessages([
                    'status' => 'An advance deduction in this payroll is more than the employee still owes (a repayment may have been recorded separately). Return the payroll to draft and correct it.',
                ]);
            }
            $advance->repayments()->create([
                'amount' => $this->formatMinorUnits($amount),
                'repaid_on' => $run->period_ends_on->toDateString(),
                'reference' => 'Payroll run #'.$run->id,
                'note' => 'Deducted in payroll for '.$run->period_starts_on->format('M Y').'.',
                'recorded_by' => $request->user()->id,
            ]);
            if ($this->advanceOutstanding($advance->refresh(), $run->id) === 0) {
                $advance->update(['status' => 'repaid']);
            }
            $advance->events()->create([
                'actor_id' => $request->user()->id,
                'event' => 'repayment_recorded',
                'note' => 'Payroll run #'.$run->id,
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Amount still owed on an advance in minor units: approved amount minus
     * recorded repayments and minus deductions waiting in unfinalized payrolls.
     */
    private function advanceOutstanding(EmployeeAdvance $advance, ?int $excludeRunId = null): int
    {
        $repaid = $advance->repayments()->get()
            ->sum(fn (EmployeeAdvanceRepayment $repayment): int => $this->minorUnits($repayment->amount));
        $pending = PayrollComponent::query()
            ->where('source', 'advance:'.$advance->id)
            ->whereHas('payrollItem.payrollRun', fn ($query) => $query->whereIn('status', ['draft', 'reviewed', 'approved'])
                ->when($excludeRunId, fn ($q) => $q->whereKeyNot($excludeRunId)))
            ->get()
            ->sum(fn (PayrollComponent $component): int => $this->minorUnits($component->amount));

        return max(0, $this->minorUnits($advance->approved_amount) - $repaid - $pending);
    }

    private function recordEvent(Request $request, PayrollRun $run, string $event, ?string $note = null): void
    {
        PayrollEvent::query()->create([
            'payroll_run_id' => $run->id,
            'actor_id' => $request->user()->id,
            'event' => $event,
            'note' => $note,
            'created_at' => now(),
        ]);
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => 'payroll.'.$event,
            'subject_type' => PayrollRun::class,
            'subject_id' => $run->id,
            'properties' => ['branch_id' => $run->branch_id],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    private function minorUnits(string|int|float|null $amount): int
    {
        $value = trim((string) $amount);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
            throw new \InvalidArgumentException('Amount must be a non-negative decimal with at most two places.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    /**
     * @return array{int, int}
     */
    private function componentTotals(PayrollItem $item): array
    {
        $earnings = 0;
        $deductions = 0;
        foreach ($item->components()->get(['component_type', 'amount']) as $component) {
            if ($component->component_type === 'earning') {
                $earnings += $this->minorUnits($component->amount);
            } else {
                $deductions += $this->minorUnits($component->amount);
            }
        }

        return [$earnings, $deductions];
    }

    private function formatMinorUnits(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
}
