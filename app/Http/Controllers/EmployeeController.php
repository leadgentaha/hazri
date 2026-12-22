<?php

namespace App\Http\Controllers;

use App\Http\Requests\OffboardEmployeeRequest;
use App\Http\Requests\RehireEmployeeRequest;
use App\Http\Requests\StoreEmployeeRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeCompensationRecord;
use App\Models\EmployeeEmploymentEvent;
use App\Models\EmployeeShiftAssignment;
use App\Models\PayrollItem;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'designation_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'employment_type' => ['nullable', 'string', 'max:64'],
            'include_archived' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['code_asc', 'code_desc', 'name_asc', 'name_desc', 'joining_desc', 'joining_asc'])],
        ]);
        $filters['sort'] = $filters['sort'] ?? 'code_asc';

        $user = $request->user();
        $countsRow = $this->visibleEmployees($user)
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw("SUM(CASE WHEN archived_at IS NULL AND status = 'active' THEN 1 ELSE 0 END) as active_count")
            ->selectRaw("SUM(CASE WHEN archived_at IS NULL AND status = 'inactive' THEN 1 ELSE 0 END) as inactive_count")
            ->selectRaw('SUM(CASE WHEN archived_at IS NOT NULL THEN 1 ELSE 0 END) as archived_count')
            ->first();

        $employees = $this->filteredEmployeesQuery($user, $filters, [
            'id', 'employee_code', 'full_name', 'branch_id', 'department_id',
            'designation_id', 'employment_type', 'joining_date', 'status', 'archived_at',
        ])
            ->with(['branch', 'department', 'designation'])
            ->paginate(20)
            ->withQueryString();

        $employmentTypes = $this->visibleEmployees($user)
            ->whereNotNull('employment_type')
            ->where('employment_type', '!=', '')
            ->distinct()
            ->orderBy('employment_type')
            ->pluck('employment_type')
            ->merge(['Full-time', 'Part-time', 'Contract', 'Intern'])
            ->unique()
            ->values();

        $canCreate = $user->can('employees.create');
        $canManageLinkedAccount = $canCreate && $user->can('employees.account.manage');

        return view('employees.index', [
            'employees' => $employees,
            'filters' => $filters,
            'counts' => [
                'active' => (int) ($countsRow->active_count ?? 0),
                'inactive' => (int) ($countsRow->inactive_count ?? 0),
                'archived' => (int) ($countsRow->archived_count ?? 0),
                'total' => (int) ($countsRow->total_count ?? 0),
            ],
            'branches' => $this->availableBranches($user),
            'departments' => $this->availableDepartments($user),
            'designations' => Designation::query()->where('is_active', true)->orderBy('name')->get(),
            'employmentTypes' => $employmentTypes,
            'canViewSensitive' => $user->can('employees.sensitive.view'),
            'canManageLinkedAccount' => $canManageLinkedAccount,
            'accounts' => $canManageLinkedAccount ? $this->linkableAccounts() : collect(),
            'managers' => $canCreate
                ? $this->visibleEmployees($user)
                    ->where('status', 'active')->whereNull('archived_at')
                    ->select(['id', 'full_name', 'branch_id', 'status', 'archived_at'])
                    ->with('branch')->orderBy('full_name')->get()
                : collect(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'designation_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'employment_type' => ['nullable', 'string', 'max:64'],
            'include_archived' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['code_asc', 'code_desc', 'name_asc', 'name_desc', 'joining_desc', 'joining_asc'])],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
        ]);
        $user = $request->user();
        $includeSensitive = $user->can('employees.sensitive.view')
            && $user->can('employees.sensitive.export');
        $query = $this->filteredEmployeesQuery($user, $filters, [
            'id', 'employee_code', 'full_name', 'branch_id', 'department_id',
            'designation_id', 'status', 'joining_date', 'employment_type', 'archived_at',
            ...($includeSensitive ? ['email', 'phone'] : []),
        ])
            ->with(['branch', 'department', 'designation'])
            ->when(! empty($filters['ids']), fn (Builder $builder) => $builder->whereIn('id', $filters['ids']));

        $fields = [
            'employee_code', 'full_name', 'branch_code', 'branch', 'department', 'designation',
            'status', 'joining_date', 'employment_type',
        ];
        if ($includeSensitive) {
            $fields = [...$fields, 'email', 'phone'];
        }

        $this->recordExportAudit(
            $request,
            'employee.exported',
            $query->count(),
            $fields,
            array_intersect_key($filters, array_flip(['branch_id', 'department_id', 'designation_id', 'status', 'employment_type', 'include_archived', 'ids'])),
        );
        if ($includeSensitive) {
            $this->recordExportAudit($request, 'employee.sensitive_exported', $query->count(), ['email', 'phone']);
        }

        return response()->streamDownload(function () use ($query, $fields, $includeSensitive): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Unable to open the employee export stream.');
            }

            if (fputcsv($output, $fields, ',', '"', '') === false) {
                throw new \RuntimeException('Unable to write the employee export header.');
            }

            $query->chunkById(500, function ($employees) use ($output, $includeSensitive): void {
                foreach ($employees as $employee) {
                    $row = [
                        $employee->employee_code,
                        $employee->full_name,
                        $employee->branch->code,
                        $employee->branch->name,
                        $employee->department?->name ?? '',
                        $employee->designation->name,
                        $employee->status,
                        $employee->joining_date->format('Y-m-d'),
                        $employee->employment_type,
                    ];
                    if ($includeSensitive) {
                        $row[] = $employee->email ?? '';
                        $row[] = $employee->phone ?? '';
                    }

                    $safeRow = array_map(fn (string $value): string => $this->safeCsvCell($value), $row);
                    if (fputcsv($output, $safeRow, ',', '"', '') === false) {
                        throw new \RuntimeException('Unable to write an employee export row.');
                    }
                }
            });

            fclose($output);
        }, 'employees.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function printDirectory(Request $request): View
    {
        abort_unless($request->user()->can('employees.print'), 403);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'designation_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'employment_type' => ['nullable', 'string', 'max:64'],
            'include_archived' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['code_asc', 'code_desc', 'name_asc', 'name_desc', 'joining_desc', 'joining_asc'])],
            'employee_ids' => ['nullable', 'array', 'max:500'],
            'employee_ids.*' => ['integer'],
            'mode' => ['nullable', Rule::in(['directory', 'pack'])],
        ]);
        $filters['sort'] = $filters['sort'] ?? 'code_asc';
        $employeeIds = array_values(array_unique(array_map('intval', $filters['employee_ids'] ?? [])));

        $user = $request->user();
        $canPrintSensitive = $user->can('employees.sensitive.view') && $user->can('employees.sensitive.print');
        $canPrintSalary = $user->can('employees.salary.view') && $user->can('employees.salary.print');

        $query = $this->filteredEmployeesQuery($user, $filters, [
            'id', 'employee_code', 'full_name', 'branch_id', 'department_id',
            'designation_id', 'employment_type', 'joining_date', 'status', 'archived_at', 'reporting_manager_id',
            ...($canPrintSensitive ? ['email', 'phone', 'address', 'emergency_contact_name', 'emergency_contact_phone'] : []),
        ])
            ->when($employeeIds !== [], fn (Builder $q) => $q->whereIn('id', $employeeIds))
            ->with(['branch:id,name', 'department:id,name', 'designation:id,name', 'reportingManager:id,full_name']);

        $totalMatching = (clone $query)->count();
        $employees = $query->limit(500)->get();
        $mode = $filters['mode'] ?? ($employeeIds !== [] && $employees->count() <= 8 ? 'pack' : 'directory');
        if ($canPrintSalary && $mode === 'pack') {
            $employees->load(['compensationRecords' => fn ($q) => $q->orderByDesc('effective_from')->limit(1)]);
        }

        AuditLog::query()->create([
            'actor_id' => $user->id,
            'event' => 'employee.directory_printed',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'properties' => [
                'count' => $employees->count(),
                'selected' => $employeeIds !== [],
            ],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return view('employees.print-directory', [
            'employees' => $employees,
            'mode' => $mode,
            'canPrintSensitive' => $canPrintSensitive,
            'canPrintSalary' => $canPrintSalary,
            'truncated' => $totalMatching > 500,
            'totalMatching' => $totalMatching,
            'appliedFilters' => array_filter([
                'Branch' => ! empty($filters['branch_id']) ? Branch::find($filters['branch_id'])?->name : null,
                'Department' => ! empty($filters['department_id']) ? Department::find($filters['department_id'])?->name : null,
                'Designation' => ! empty($filters['designation_id']) ? Designation::find($filters['designation_id'])?->name : null,
                'Status' => ! empty($filters['status']) ? ucfirst($filters['status']) : null,
                'Type' => $filters['employment_type'] ?? null,
                'Search' => $filters['search'] ?? null,
                'Selected' => $employeeIds !== [] ? count($employeeIds).' employee(s)' : null,
            ]),
            'backUrl' => route('employees.index', array_diff_key($filters, ['employee_ids' => 1, 'mode' => 1])),
        ]);
    }

    public function print(Request $request, Employee $employee): View
    {
        $canPrintSensitive = $request->user()->can('employees.sensitive.view')
            && $request->user()->can('employees.sensitive.print');
        $canPrintSalary = $request->user()->can('employees.salary.view')
            && $request->user()->can('employees.salary.print');
        $canPrintBank = $request->user()->can('employees.bank.view')
            && $request->user()->can('employees.bank.print');
        $employee = $this->findVisibleEmployee(
            $request->user(),
            $employee->id,
            $canPrintSensitive,
        )->load(['branch', 'department', 'designation', 'reportingManager:id,full_name']);

        $this->recordAudit($request, 'employee.printed', $employee);
        if ($canPrintSensitive) {
            $this->recordAudit($request, 'employee.sensitive_printed', $employee, [
                'fields' => ['email', 'phone', 'address', 'emergency_contact_name', 'emergency_contact_phone'],
            ]);
        }
        $compensationRecords = $canPrintSalary
            ? $employee->compensationRecords()->orderByDesc('effective_from')->get()
            : collect();
        $bankDetails = $canPrintBank
            ? $employee->bankDetails()->orderByDesc('effective_from')->get()
            : collect();
        if ($canPrintSalary) {
            $this->recordAudit($request, 'employee.salary_printed', $employee, ['record_count' => $compensationRecords->count()]);
        }
        if ($canPrintBank) {
            $this->recordAudit($request, 'employee.bank_printed', $employee, ['record_count' => $bankDetails->count()]);
        }

        return view('employees.print', [
            'employee' => $employee,
            'canPrintSensitive' => $canPrintSensitive,
            'canPrintSalary' => $canPrintSalary,
            'compensationRecords' => $compensationRecords,
            'canPrintBank' => $canPrintBank,
            'bankDetails' => $bankDetails,
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('employees.create');
        $canManageLinkedAccount = $request->user()->can('employees.account.manage');

        return view('employees.form', [
            'employee' => new Employee(['status' => 'active', 'joining_date' => today()]),
            'branches' => $this->availableBranches($request->user()),
            'departments' => $this->availableDepartments($request->user()),
            'designations' => Designation::query()->where('is_active', true)->orderBy('name')->get(),
            'managers' => $this->visibleEmployees($request->user())
                ->where('status', 'active')->whereNull('archived_at')
                ->select(['id', 'full_name', 'branch_id', 'status', 'archived_at'])
                ->with('branch')->orderBy('full_name')->get(),
            'isEditing' => false,
            'canViewSensitive' => $request->user()->can('employees.sensitive.view'),
            'canManageLinkedAccount' => $canManageLinkedAccount,
            'accounts' => $canManageLinkedAccount ? $this->linkableAccounts() : collect(),
        ]);
    }

    public function store(StoreEmployeeRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $basicSalary = $data['basic_salary'] ?? null;
        $currencyCode = $data['currency_code'] ?? null;
        $salaryEffectiveFrom = $data['salary_effective_from'] ?? null;
        unset($data['basic_salary'], $data['currency_code'], $data['salary_effective_from']);

        if ($basicSalary !== null && $basicSalary !== '') {
            abort_unless($request->user()->can('employees.salary.manage'), 403);
        }

        $this->authorizeBranch($request->user(), (int) $data['branch_id']);
        $this->validateManager($data['reporting_manager_id'] ?? null, (int) $data['branch_id'], null);
        $this->validateLinkedAccount($data['user_id'] ?? null);

        $employee = DB::transaction(function () use ($data, $request, $basicSalary, $currencyCode, $salaryEffectiveFrom): Employee {
            $employee = Employee::query()->create([
                ...$data,
                'status' => 'active',
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $this->recordEmploymentEvent($employee, 'hired', $employee->joining_date, [
                'employment' => $this->employmentSnapshot($employee),
            ], $request->user()->id);
            $this->recordAudit($request, 'employee.created', $employee, [
                'fields' => array_keys($data),
            ]);

            if ($basicSalary !== null && $basicSalary !== '') {
                $effectiveFrom = $salaryEffectiveFrom ?: $employee->joining_date->toDateString();
                $currency = strtoupper($currencyCode ?: 'PKR');
                EmployeeCompensationRecord::query()->create([
                    'employee_id' => $employee->id,
                    'basic_salary' => $basicSalary,
                    'currency_code' => $currency,
                    'allowances' => [],
                    'effective_from' => $effectiveFrom,
                    'created_by' => $request->user()->id,
                ]);
                $this->recordAudit($request, 'employee.compensation_created', $employee, [
                    'currency_code' => $currency,
                    'effective_from' => $effectiveFrom,
                    'source' => 'registration',
                ]);
            }

            return $employee;
        });

        return redirect()->route('employees.show', $employee)
            ->with('status', 'Employee record created.')
            ->with('toast', Toast::success('Employee added', $employee->full_name.' ('.$employee->employee_code.')'));
    }

    public function drawer(Request $request, Employee $employee): View
    {
        $user = $request->user();
        $canViewSensitive = $user->can('employees.sensitive.view');
        $canViewPhoto = $user->can('employees.photo.view');
        $canViewHistory = $user->can('employees.history.view');
        $canManageLinkedAccount = $user->can('employees.account.manage');

        $employee = $this->findVisibleEmployee(
            $user,
            $employee->id,
            $canViewSensitive,
            $canViewPhoto,
            $canManageLinkedAccount,
        )->load(['branch', 'department', 'designation', 'reportingManager:id,full_name']);

        if ($canManageLinkedAccount && $employee->user_id) {
            $employee->load('user:id,name,email,is_active');
        }

        if ($canViewSensitive) {
            $this->recordSensitiveView($request, $employee);
        }

        $canViewDocuments = $user->can('employees.documents.view');
        $canViewSalary = $user->can('employees.salary.view');
        $canViewBank = $user->can('employees.bank.view');

        $documents = $canViewDocuments
            ? $employee->documents()
                ->whereNull('archived_at')
                ->with('uploader:id,name')
                ->orderByDesc('created_at')
                ->limit(10)
                ->get()
            : collect();

        $compensationRecords = $canViewSalary
            ? $employee->compensationRecords()->orderByDesc('effective_from')->get()
            : collect();
        $bankDetails = $canViewBank
            ? $employee->bankDetails()->orderByDesc('effective_from')->get()
            : collect();

        if ($canViewSalary) {
            $this->recordAudit($request, 'employee.salary_viewed', $employee, ['record_count' => $compensationRecords->count()]);
        }
        if ($canViewBank) {
            $this->recordAudit($request, 'employee.bank_viewed', $employee, ['record_count' => $bankDetails->count()]);
        }

        $history = $canViewHistory
            ? $employee->employmentEvents()
                ->with('actor:id,name')
                ->orderByDesc('effective_date')
                ->orderByDesc('id')
                ->limit(8)
                ->get()
            : collect();

        $leaveSummary = [
            'count' => $employee->leaveRequests()->count(),
            'recent' => $employee->leaveRequests()->with('leaveType:id,name')->orderByDesc('starts_on')->limit(3)->get(['id', 'leave_type_id', 'starts_on', 'ends_on', 'status']),
        ];
        $advanceSummary = [
            'count' => $employee->advances()->count(),
            'recent' => $employee->advances()->orderByDesc('created_at')->limit(3)->get(['id', 'currency_code', 'requested_amount', 'created_at', 'status']),
        ];
        $letterSummary = [
            'count' => $employee->letters()->count(),
            'recent' => $employee->letters()->orderByDesc('issued_on')->limit(3)->get(['id', 'title', 'document_number', 'status', 'issued_on']),
        ];

        $hasDependentRecords = $this->hasDependentRecords($employee);

        return view('employees.partials.drawer', [
            'employee' => $employee,
            'canViewSensitive' => $canViewSensitive,
            'canViewPhoto' => $canViewPhoto,
            'canViewHistory' => $canViewHistory,
            'canManageLinkedAccount' => $canManageLinkedAccount,
            'canViewDocuments' => $canViewDocuments,
            'documents' => $documents,
            'canViewSalary' => $canViewSalary,
            'compensationRecords' => $compensationRecords,
            'canViewBank' => $canViewBank,
            'bankDetails' => $bankDetails,
            'history' => $history,
            'leaveSummary' => $leaveSummary,
            'advanceSummary' => $advanceSummary,
            'letterSummary' => $letterSummary,
            'canDeleteSafely' => $employee->archived_at !== null && ! $hasDependentRecords,
        ]);
    }

    public function show(Request $request, Employee $employee): View
    {
        $canViewSensitive = $request->user()->can('employees.sensitive.view');
        $canViewPhoto = $request->user()->can('employees.photo.view');
        $canViewHistory = $request->user()->can('employees.history.view');
        $employee = $this->findVisibleEmployee(
            $request->user(),
            $employee->id,
            $canViewSensitive,
            $canViewPhoto,
        )
            ->load(['branch', 'department', 'designation', 'reportingManager:id,full_name']);

        if ($canViewSensitive) {
            $this->recordSensitiveView($request, $employee);
        }

        $documents = $request->user()->can('employees.documents.view')
            ? $employee->documents()
                ->whereNull('archived_at')
                ->with('uploader:id,name')
                ->orderByDesc('created_at')
                ->paginate(10, ['*'], 'documents')
                ->withQueryString()
            : null;
        $history = $canViewHistory
            ? $employee->employmentEvents()
                ->with('actor:id,name')
                ->orderByDesc('effective_date')
                ->orderByDesc('id')
                ->paginate(10, ['*'], 'history')
                ->withQueryString()
            : null;
        $canViewSalary = $request->user()->can('employees.salary.view');
        $canViewBank = $request->user()->can('employees.bank.view');
        $compensationRecords = $canViewSalary
            ? $employee->compensationRecords()->orderByDesc('effective_from')->get()
            : collect();
        $bankDetails = $canViewBank
            ? $employee->bankDetails()->orderByDesc('effective_from')->get()
            : collect();
        if ($canViewSalary) {
            $this->recordAudit($request, 'employee.salary_viewed', $employee, ['record_count' => $compensationRecords->count()]);
        }
        if ($canViewBank) {
            $this->recordAudit($request, 'employee.bank_viewed', $employee, ['record_count' => $bankDetails->count()]);
        }
        $canRehire = $request->user()->can('employees.rehire')
            && $employee->status === 'inactive'
            && ! $employee->archived_at
            && $employee->employmentEvents()->where('event_type', 'offboarded')->exists();
        $lastWorkingDay = $canRehire
            ? $employee->employmentEvents()->where('event_type', 'offboarded')->max('effective_date')
            : null;

        return view('employees.show', [
            'employee' => $employee,
            'canViewSensitive' => $canViewSensitive,
            'canViewPhoto' => $canViewPhoto,
            'canManagePhoto' => $request->user()->can('employees.photo.manage'),
            'canOffboard' => $request->user()->can('employees.offboard'),
            'canRehire' => $canRehire,
            'lastWorkingDay' => $lastWorkingDay,
            'history' => $history,
            'rehireBranches' => $canRehire ? $this->availableBranches($request->user()) : collect(),
            'rehireDepartments' => $canRehire ? $this->availableDepartments($request->user()) : collect(),
            'rehireDesignations' => $canRehire
                ? Designation::query()->where('is_active', true)->orderBy('name')->get()
                : collect(),
            'rehireManagers' => $canRehire
                ? $this->visibleEmployees($request->user())
                    ->where('status', 'active')->whereNull('archived_at')->whereKeyNot($employee->id)
                    ->select(['id', 'full_name', 'branch_id', 'status', 'archived_at'])
                    ->with('branch')->orderBy('full_name')->get()
                : collect(),
            'documents' => $documents,
            'canViewSalary' => $canViewSalary,
            'canManageSalary' => $request->user()->can('employees.salary.manage'),
            'compensationRecords' => $compensationRecords,
            'canViewBank' => $canViewBank,
            'canManageBank' => $request->user()->can('employees.bank.manage'),
            'bankDetails' => $bankDetails,
        ]);
    }

    public function edit(Request $request, Employee $employee): View
    {
        Gate::authorize('employees.update');
        $canViewSensitive = $request->user()->can('employees.sensitive.view');
        $canManageLinkedAccount = $request->user()->can('employees.account.manage');
        $employee = $this->findVisibleEmployee(
            $request->user(),
            $employee->id,
            $canViewSensitive,
            false,
            $canManageLinkedAccount,
        );
        abort_if($employee->archived_at, 404);
        if ($canViewSensitive) {
            $this->recordSensitiveView($request, $employee);
        }

        return view('employees.form', [
            'employee' => $employee,
            'branches' => $this->availableBranches($request->user()),
            'departments' => $this->availableDepartments($request->user()),
            'designations' => Designation::query()->where('is_active', true)->orderBy('name')->get(),
            'managers' => $this->visibleEmployees($request->user())
                ->where('status', 'active')->whereNull('archived_at')->whereKeyNot($employee->id)
                ->select(['id', 'full_name', 'branch_id', 'status', 'archived_at'])
                ->with('branch')->orderBy('full_name')->get(),
            'isEditing' => true,
            'canViewSensitive' => $canViewSensitive,
            'canManageLinkedAccount' => $canManageLinkedAccount,
            'accounts' => $canManageLinkedAccount ? $this->linkableAccounts($employee->id) : collect(),
        ]);
    }

    public function update(StoreEmployeeRequest $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('employees.update');
        $canManageLinkedAccount = $request->user()->can('employees.account.manage');
        $employee = $this->findVisibleEmployee(
            $request->user(),
            $employee->id,
            $request->user()->can('employees.sensitive.view'),
            false,
            $canManageLinkedAccount,
        );
        abort_if($employee->archived_at, 404);

        $data = $request->validated();
        unset($data['status']);
        $this->authorizeBranch($request->user(), (int) $data['branch_id']);
        $this->validateManager($data['reporting_manager_id'] ?? null, (int) $data['branch_id'], $employee);
        $this->validateLinkedAccount($data['user_id'] ?? null);

        DB::transaction(function () use ($data, $request, $employee): void {
            $before = $this->employmentSnapshot($employee);
            $employee->fill($data);
            $employee->updated_by = $request->user()->id;
            $changedFields = array_keys($employee->getDirty());
            $employee->save();

            if ($changedFields !== []) {
                $this->recordAudit($request, 'employee.updated', $employee, ['fields' => $changedFields]);
            }

            $employmentFields = [
                'joining_date', 'employment_type', 'branch_id', 'department_id',
                'designation_id', 'reporting_manager_id',
            ];
            if (array_intersect($changedFields, $employmentFields) !== []) {
                $this->recordEmploymentEvent($employee, 'employment_changed', today(), [
                    'before' => $before,
                    'after' => $this->employmentSnapshot($employee),
                ], $request->user()->id);
            }
        });

        return redirect()->route('employees.show', $employee)
            ->with('status', 'Employee record updated.')
            ->with('toast', Toast::success('Employee updated', $employee->full_name));
    }

    public function offboard(OffboardEmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $employee = $this->findVisibleEmployee($request->user(), $employee->id, false, false, true);
        abort_if($employee->archived_at, 404);
        abort_unless($employee->status === 'active', 422, 'Only active employees can be offboarded.');

        $linkedUser = $employee->user;
        if ($linkedUser?->hasRole('super-admin')) {
            throw ValidationException::withMessages([
                'employee' => 'Unlink the super administrator account before offboarding this employee.',
            ]);
        }

        $data = $request->validated();

        DB::transaction(function () use ($request, $employee, $linkedUser, $data): void {
            $employee = $this->visibleEmployees($request->user())
                ->whereKey($employee->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_if($employee->archived_at, 404);
            abort_unless($employee->status === 'active', 409, 'Only active employees can be offboarded.');
            $linkedUser = $employee->user;
            if ($linkedUser?->hasRole('super-admin')) {
                throw ValidationException::withMessages([
                    'employee' => 'Unlink the super administrator account before offboarding this employee.',
                ]);
            }

            $employee->update([
                'status' => 'inactive',
                'updated_by' => $request->user()->id,
            ]);
            $this->recordEmploymentEvent($employee, 'offboarded', $data['last_working_day'], [
                'exit_type' => $data['exit_type'],
                'reason' => $data['reason'],
            ], $request->user()->id);

            $assignments = EmployeeShiftAssignment::query()
                ->where('employee_id', $employee->id)
                ->whereNull('cancelled_at')
                ->where(fn (Builder $query) => $query
                    ->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $data['last_working_day']))
                ->lockForUpdate()
                ->get();
            foreach ($assignments as $assignment) {
                if ($assignment->effective_from->format('Y-m-d') > $data['last_working_day']) {
                    $assignment->update(['cancelled_at' => now()]);
                    $this->recordAudit($request, 'shift.assignment_cancelled', $employee, [
                        'assignment_id' => $assignment->id,
                        'source' => 'employee_offboarded',
                    ]);

                    continue;
                }

                $assignment->update(['effective_until' => $data['last_working_day']]);
                $this->recordAudit($request, 'shift.assignment_ended', $employee, [
                    'assignment_id' => $assignment->id,
                    'effective_until' => $data['last_working_day'],
                    'source' => 'employee_offboarded',
                ]);
            }

            if ($linkedUser) {
                $branchIds = $linkedUser->branches()->pluck('branches.id')->all();
                $wasActive = $linkedUser->is_active;
                $linkedUser->update(['is_active' => false]);
                Password::broker()->deleteToken($linkedUser);
                $linkedUser->branches()->detach();

                if ($wasActive || $branchIds !== []) {
                    AuditLog::query()->create([
                        'actor_id' => $request->user()->id,
                        'event' => 'user.deactivated',
                        'subject_type' => User::class,
                        'subject_id' => $linkedUser->id,
                        'properties' => ['reason' => 'employee_offboarded', 'branch_ids_removed' => $branchIds],
                        'ip_address' => $request->ip(),
                        'created_at' => now(),
                    ]);
                }
            }

            $this->recordAudit($request, 'employee.offboarded', $employee, [
                'exit_type' => $data['exit_type'],
                'last_working_day' => $data['last_working_day'],
                'account_deactivated' => $linkedUser !== null,
            ]);
        });

        return redirect()->route('employees.show', $employee)
            ->with('status', 'Employee offboarded. Employment history is retained.');
    }

    public function rehire(RehireEmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $employee = $this->findVisibleEmployee($request->user(), $employee->id);
        abort_if($employee->archived_at, 404);
        abort_unless(
            $employee->status === 'inactive'
                && $employee->employmentEvents()->where('event_type', 'offboarded')->exists(),
            422,
            'Only a previously offboarded employee can be rehired.',
        );

        $data = $request->validated();
        $this->authorizeBranch($request->user(), (int) $data['branch_id']);
        $this->validateManager($data['reporting_manager_id'] ?? null, (int) $data['branch_id'], $employee);

        DB::transaction(function () use ($request, $employee, $data): void {
            $previousEmployment = $this->employmentSnapshot($employee);
            $employee->fill([
                ...$data,
                'status' => 'active',
                'updated_by' => $request->user()->id,
            ]);
            $employee->save();

            $this->recordEmploymentEvent($employee, 'rehired', $employee->joining_date, [
                'previous_employment' => $previousEmployment,
                'employment' => $this->employmentSnapshot($employee),
                'linked_account_remains_disabled' => $employee->user_id !== null,
            ], $request->user()->id);
            $this->recordAudit($request, 'employee.rehired', $employee, [
                'branch_id' => $employee->branch_id,
                'joining_date' => $employee->joining_date->format('Y-m-d'),
                'linked_account_remains_disabled' => $employee->user_id !== null,
            ]);
        });

        return redirect()->route('employees.show', $employee)
            ->with('status', 'Employee rehired using the existing employee identity. Review and reactivate any linked account separately.');
    }

    public function archive(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('employees.archive');
        $employee = $this->findVisibleEmployee($request->user(), $employee->id);
        abort_if($employee->archived_at, 404);

        DB::transaction(function () use ($request, $employee): void {
            $employee->update([
                'archived_at' => now(),
                'updated_by' => $request->user()->id,
            ]);
            $this->recordAudit($request, 'employee.archived', $employee);
        });

        return redirect()->route('employees.index')
            ->with('status', 'Employee record archived. Its history has been retained.')
            ->with('toast', Toast::success('Employee archived', $employee->full_name.' moved to archive.'));
    }

    public function restore(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('employees.archive');
        $employee = $this->findVisibleEmployee($request->user(), $employee->id);
        abort_unless($employee->archived_at !== null, 404);

        DB::transaction(function () use ($request, $employee): void {
            $employee->update([
                'archived_at' => null,
                'updated_by' => $request->user()->id,
            ]);
            $this->recordAudit($request, 'employee.restored', $employee);
        });

        return back()
            ->with('status', 'Employee record restored.')
            ->with('toast', Toast::success('Employee restored', $employee->full_name.' is active in the register again.'));
    }

    public function destroy(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('employees.archive');
        $employee = $this->findVisibleEmployee($request->user(), $employee->id);

        if ($employee->archived_at === null) {
            return back()->withErrors([
                'employee' => 'Archive the employee record before permanently deleting it.',
            ]);
        }

        if ($this->hasDependentRecords($employee)) {
            return back()->withErrors([
                'employee' => 'This employee has historical payroll, attendance, leave, advance, letter, or document records and cannot be permanently deleted.',
            ]);
        }

        $name = $employee->full_name;
        $code = $employee->employee_code;
        $employeeId = $employee->id;

        DB::transaction(function () use ($request, $employee, $employeeId, $name, $code): void {
            $employee->employmentEvents()->delete();
            $employee->delete();

            AuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'event' => 'employee.deleted',
                'subject_type' => Employee::class,
                'subject_id' => $employeeId,
                'properties' => ['employee_code' => $code, 'full_name' => $name],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('employees.index')
            ->with('status', 'Employee record permanently deleted.')
            ->with('toast', Toast::success('Employee deleted', $name.' ('.$code.') was permanently removed.'));
    }

    public function bulkAction(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'archive', 'restore'])],
            'employee_ids' => ['required', 'array', 'min:1', 'max:100'],
            'employee_ids.*' => ['integer'],
        ]);

        $user = $request->user();
        $action = $data['action'];
        if (in_array($action, ['activate', 'deactivate'], true)) {
            Gate::authorize('employees.update');
        } else {
            Gate::authorize('employees.archive');
        }

        $employees = $this->visibleEmployees($user)
            ->whereIn('id', array_values(array_unique(array_map('intval', $data['employee_ids']))))
            ->get();

        if ($employees->isEmpty()) {
            return back()->with('toast', Toast::warning('No matching employees', 'No visible employees were selected.'));
        }

        $updatedIds = [];
        DB::transaction(function () use ($request, $user, $employees, $action, &$updatedIds): void {
            foreach ($employees as $employee) {
                $changed = match ($action) {
                    'activate' => $employee->archived_at === null && $employee->status !== 'active',
                    'deactivate' => $employee->archived_at === null && $employee->status !== 'inactive',
                    'archive' => $employee->archived_at === null,
                    'restore' => $employee->archived_at !== null,
                };
                if (! $changed) {
                    continue;
                }

                if ($action === 'activate') {
                    $employee->update(['status' => 'active', 'updated_by' => $user->id]);
                    $this->recordAudit($request, 'employee.updated', $employee, ['fields' => ['status'], 'bulk' => true]);
                } elseif ($action === 'deactivate') {
                    $employee->update(['status' => 'inactive', 'updated_by' => $user->id]);
                    $this->recordAudit($request, 'employee.updated', $employee, ['fields' => ['status'], 'bulk' => true]);
                } elseif ($action === 'archive') {
                    $employee->update(['archived_at' => now(), 'updated_by' => $user->id]);
                    $this->recordAudit($request, 'employee.archived', $employee, ['bulk' => true]);
                } elseif ($action === 'restore') {
                    $employee->update(['archived_at' => null, 'updated_by' => $user->id]);
                    $this->recordAudit($request, 'employee.restored', $employee, ['bulk' => true]);
                }

                $updatedIds[] = $employee->id;
            }

            AuditLog::query()->create([
                'actor_id' => $user->id,
                'event' => 'employee.bulk_action',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'properties' => [
                    'action' => $action,
                    'requested_count' => $employees->count(),
                    'updated_count' => count($updatedIds),
                    'employee_ids' => $updatedIds,
                ],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        $count = count($updatedIds);
        if ($count === 0) {
            return back()->with('toast', Toast::info('No changes needed', 'Selected employees already match that state.'));
        }

        $label = match ($action) {
            'activate' => 'marked active',
            'deactivate' => 'marked inactive',
            'archive' => 'archived',
            'restore' => 'restored',
        };

        return back()
            ->with('status', "{$count} employee record(s) {$label}.")
            ->with('toast', Toast::success('Bulk update complete', "{$count} employee(s) {$label}."));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $columns
     */
    private function filteredEmployeesQuery(User $user, array $filters, array $columns): Builder
    {
        $sort = $filters['sort'] ?? 'code_asc';

        $query = $this->visibleEmployees($user)
            ->select($columns)
            ->when(empty($filters['include_archived']), fn (Builder $builder) => $builder->whereNull('archived_at'))
            ->when($filters['search'] ?? null, function (Builder $builder, string $search): void {
                $builder->where(function (Builder $builder) use ($search): void {
                    $builder->where('employee_code', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            })
            ->when($filters['branch_id'] ?? null, fn (Builder $builder, int $branchId) => $builder->where('branch_id', $branchId))
            ->when($filters['department_id'] ?? null, fn (Builder $builder, int $departmentId) => $builder->where('department_id', $departmentId))
            ->when($filters['designation_id'] ?? null, fn (Builder $builder, int $designationId) => $builder->where('designation_id', $designationId))
            ->when($filters['status'] ?? null, fn (Builder $builder, string $status) => $builder->where('status', $status))
            ->when($filters['employment_type'] ?? null, fn (Builder $builder, string $type) => $builder->where('employment_type', $type));

        return match ($sort) {
            'code_desc' => $query->orderByDesc('employee_code'),
            'name_asc' => $query->orderBy('full_name')->orderBy('employee_code'),
            'name_desc' => $query->orderByDesc('full_name')->orderBy('employee_code'),
            'joining_desc' => $query->orderByDesc('joining_date')->orderBy('employee_code'),
            'joining_asc' => $query->orderBy('joining_date')->orderBy('employee_code'),
            default => $query->orderBy('employee_code'),
        };
    }

    private function hasDependentRecords(Employee $employee): bool
    {
        return $employee->attendanceRecords()->exists()
            || $employee->leaveRequests()->exists()
            || $employee->advances()->exists()
            || $employee->letters()->exists()
            || $employee->compensationRecords()->exists()
            || $employee->bankDetails()->exists()
            || $employee->documents()->exists()
            || $employee->shiftAssignments()->exists()
            || PayrollItem::query()->where('employee_id', $employee->id)->exists();
    }

    private function visibleEmployees(User $user): Builder
    {
        return Employee::query()->visibleTo($user);
    }

    private function findVisibleEmployee(
        User $user,
        int $employeeId,
        bool $includeSensitive = false,
        bool $includePhoto = false,
        bool $includeLinkedAccount = false,
    ): Employee {
        $query = $this->visibleEmployees($user);

        if (! $includeSensitive) {
            $columns = [
                'id', 'employee_code', 'full_name', 'joining_date', 'employment_type',
                'status', 'branch_id', 'department_id', 'designation_id',
                'reporting_manager_id', 'created_by', 'updated_by', 'archived_at',
                'created_at', 'updated_at',
            ];
            if ($includePhoto) {
                $columns = [...$columns, 'photo_path', 'photo_mime_type'];
            }
            if ($includeLinkedAccount) {
                $columns[] = 'user_id';
            }
            $query->select($columns);
        }

        return $query->findOrFail($employeeId);
    }

    /**
     * @return list<int>
     */
    private function availableBranches(User $user)
    {
        return Branch::query()
            ->whereIn('id', $user->visibleBranchIds())
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    private function availableDepartments(User $user)
    {
        return Department::query()
            ->whereIn('branch_id', $user->visibleBranchIds())
            ->where('is_active', true)
            ->with('branch')
            ->orderBy('name')
            ->get();
    }

    private function authorizeBranch(User $user, int $branchId): void
    {
        abort_unless(in_array($branchId, $user->visibleBranchIds(), true), 404);
    }

    private function validateManager(mixed $managerId, int $branchId, ?Employee $employee): void
    {
        if ($managerId === null) {
            return;
        }

        $manager = Employee::query()
            ->whereKey($managerId)
            ->where('branch_id', $branchId)
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->first();

        if (! $manager || ($employee && $employee->wouldCreateReportingCycle((int) $managerId))) {
            throw ValidationException::withMessages([
                'reporting_manager_id' => 'Choose an active reporting manager in the same branch without creating a reporting cycle.',
            ]);
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function linkableAccounts(?int $employeeId = null)
    {
        $linkedUsers = Employee::query()
            ->whereNotNull('user_id')
            ->when($employeeId, fn (Builder $query) => $query->whereKeyNot($employeeId))
            ->select('user_id');

        return User::query()
            ->whereNotIn('id', $linkedUsers)
            ->whereDoesntHave('roles', fn (Builder $query) => $query
                ->where('name', 'super-admin')
                ->where('guard_name', 'web'))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'is_active']);
    }

    private function validateLinkedAccount(mixed $userId): void
    {
        if ($userId === null) {
            return;
        }

        if (User::query()->findOrFail($userId)->hasRole('super-admin')) {
            throw ValidationException::withMessages([
                'user_id' => 'Super administrator accounts cannot be linked to employee records.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function employmentSnapshot(Employee $employee): array
    {
        return [
            'employee_code' => $employee->employee_code,
            'joining_date' => $employee->joining_date?->format('Y-m-d'),
            'employment_type' => $employee->employment_type,
            'branch_id' => $employee->branch_id,
            'department_id' => $employee->department_id,
            'designation_id' => $employee->designation_id,
            'reporting_manager_id' => $employee->reporting_manager_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function recordEmploymentEvent(
        Employee $employee,
        string $eventType,
        string|\DateTimeInterface $effectiveDate,
        array $details,
        int $actorId,
    ): void {
        EmployeeEmploymentEvent::query()->create([
            'employee_id' => $employee->id,
            'event_type' => $eventType,
            'effective_date' => $effectiveDate,
            'details' => $details,
            'created_by' => $actorId,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function recordAudit(Request $request, string $event, Employee $employee, array $properties = []): void
    {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => Employee::class,
            'subject_id' => $employee->id,
            'properties' => $properties,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    private function recordSensitiveView(Request $request, Employee $employee): void
    {
        $this->recordAudit($request, 'employee.sensitive_viewed', $employee, [
            'fields' => ['email', 'phone', 'address', 'emergency_contact_name', 'emergency_contact_phone'],
        ]);
    }

    /**
     * @param  list<string>  $fields
     * @param  array<string, mixed>  $filters
     */
    private function recordExportAudit(
        Request $request,
        string $event,
        int $rowCount,
        array $fields,
        array $filters = [],
    ): void {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => User::class,
            'subject_id' => $request->user()->id,
            'properties' => ['row_count' => $rowCount, 'fields' => $fields, 'filters' => $filters],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    private function safeCsvCell(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1
            ? "'".$value
            : $value;
    }
}
