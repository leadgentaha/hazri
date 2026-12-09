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
use App\Models\EmployeeEmploymentEvent;
use App\Models\EmployeeShiftAssignment;
use App\Models\User;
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
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'include_archived' => ['nullable', 'boolean'],
        ]);

        $employees = $this->visibleEmployees($request->user())
            ->select([
                'id', 'employee_code', 'full_name', 'branch_id', 'department_id',
                'designation_id', 'status', 'archived_at',
            ])
            ->with(['branch', 'department', 'designation'])
            ->when(empty($filters['include_archived']), fn (Builder $query) => $query->whereNull('archived_at'))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('employee_code', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            })
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $branchId) => $query->where('branch_id', $branchId))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $departmentId) => $query->where('department_id', $departmentId))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->orderBy('employee_code')
            ->paginate(20)
            ->withQueryString();

        return view('employees.index', [
            'employees' => $employees,
            'branches' => $this->availableBranches($request->user()),
            'departments' => Department::query()
                ->whereIn('branch_id', $this->visibleBranchIds($request->user()))
                ->where('is_active', true)
                ->with('branch:id,name')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'include_archived' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        $includeSensitive = $user->can('employees.sensitive.view')
            && $user->can('employees.sensitive.export');
        $query = $this->visibleEmployees($user)
            ->select([
                'id', 'employee_code', 'full_name', 'branch_id', 'department_id',
                'designation_id', 'status', 'joining_date', 'employment_type', 'archived_at',
                ...($includeSensitive ? ['email', 'phone'] : []),
            ])
            ->with(['branch', 'department', 'designation'])
            ->when(empty($filters['include_archived']), fn (Builder $builder) => $builder->whereNull('archived_at'))
            ->when($filters['search'] ?? null, function (Builder $builder, string $search): void {
                $builder->where(function (Builder $builder) use ($search): void {
                    $builder->where('employee_code', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            })
            ->when($filters['branch_id'] ?? null, fn (Builder $builder, int $branchId) => $builder->where('branch_id', $branchId))
            ->when($filters['department_id'] ?? null, fn (Builder $builder, int $departmentId) => $builder->where('department_id', $departmentId))
            ->when($filters['status'] ?? null, fn (Builder $builder, string $status) => $builder->where('status', $status))
            ->orderBy('employee_code');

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
            array_intersect_key($filters, array_flip(['branch_id', 'department_id', 'status', 'include_archived'])),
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
        $this->authorizeBranch($request->user(), (int) $data['branch_id']);
        $this->validateManager($data['reporting_manager_id'] ?? null, (int) $data['branch_id'], null);
        $this->validateLinkedAccount($data['user_id'] ?? null);

        $employee = DB::transaction(function () use ($data, $request): Employee {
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

            return $employee;
        });

        return redirect()->route('employees.show', $employee)
            ->with('status', 'Employee record created.');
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
            ->with('status', 'Employee record updated.');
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
            ->with('status', 'Employee record archived. Its history has been retained.');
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
    private function visibleBranchIds(User $user): array
    {
        if ($user->hasAnyRole(['super-admin', 'hr-admin'])) {
            return Branch::query()->pluck('id')->all();
        }

        return $user->branches()->pluck('branches.id')->all();
    }

    private function availableBranches(User $user)
    {
        return Branch::query()
            ->whereIn('id', $this->visibleBranchIds($user))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    private function availableDepartments(User $user)
    {
        return Department::query()
            ->whereIn('branch_id', $this->visibleBranchIds($user))
            ->where('is_active', true)
            ->with('branch')
            ->orderBy('name')
            ->get();
    }

    private function authorizeBranch(User $user, int $branchId): void
    {
        abort_unless(in_array($branchId, $this->visibleBranchIds($user), true), 404);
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
