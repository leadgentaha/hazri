<?php

namespace App\Http\Controllers;

use App\Models\AttendanceStatusOption;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchPayrollPolicy;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAdvanceRepayment;
use App\Models\EmployeeCompensationRecord;
use App\Models\PayrollAdjustment;
use App\Models\PayrollComponent;
use App\Models\PayrollEvent;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Services\Payroll\AttendancePayrollCalculator;
use App\Support\Toast;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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

    public function show(Request $request, PayrollRun $run): View
    {
        abort_unless($request->user()->can('payroll.view') && $request->user()->can('employees.salary.view'), 403);
        $run = $this->visibleRun($request, $run)->load('branch:id,name')->loadCount('items');

        $items = $run->items()->with([
            'employee:id,employee_code,full_name',
            'components',
            'adjustments',
        ])->orderBy('id')->paginate(self::ITEMS_PER_PAGE);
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

        return view('payroll.show', [
            'run' => $run,
            'policy' => BranchPayrollPolicy::forBranch((int) $run->branch_id),
            'items' => $items,
            'openAdvances' => $openAdvances,
        ]);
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
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);

        [$added, $skipped] = DB::transaction(function () use ($request, $run): array {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            abort_unless($run->status === 'draft', 409);
            $employees = Employee::query()->visibleTo($request->user())
                ->where('employees.branch_id', $run->branch_id)
                ->where('employees.status', 'active')
                ->whereNull('employees.archived_at')
                ->where(fn ($query) => $query->whereNull('employees.joining_date')
                    ->orWhereDate('employees.joining_date', '<=', $run->period_ends_on->toDateString()))
                ->whereNotIn('employees.id', $run->items()->select('employee_id'))
                ->orderBy('employees.employee_code')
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
            return back()->with('toast', Toast::info('No employees added', 'Everyone eligible in this branch is already in this period.'));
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
