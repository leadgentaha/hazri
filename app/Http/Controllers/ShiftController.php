<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssignShiftRequest;
use App\Http\Requests\EndShiftAssignmentRequest;
use App\Http\Requests\StoreAttendanceStatusRequest;
use App\Http\Requests\StoreShiftRequest;
use App\Models\AttendanceStatusOption;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeShiftAssignment;
use App\Models\Shift;
use App\Models\User;
use App\Support\Toast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShiftController extends Controller
{
    public function print(Request $request): View
    {
        abort_unless($request->user()->can('shifts.view'), 403);
        $user = $request->user();
        $branchIds = $user->visibleBranchIds();
        $today = today()->format('Y-m-d');

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive'],
            'employee_ids' => ['nullable', 'array', 'max:200'],
            'employee_ids.*' => ['integer'],
        ]);
        $employeeIds = array_values(array_unique(array_map('intval', $filters['employee_ids'] ?? [])));

        $shifts = Shift::query()
            ->forBranches($branchIds)
            ->when($filters['branch_id'] ?? null, fn (Builder $q, int $id) => $q->where('branch_id', $id))
            ->when($filters['department_id'] ?? null, fn (Builder $q, int $id) => $q->where('department_id', $id))
            ->when(($filters['status'] ?? null) === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when(($filters['status'] ?? null) === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->when(! empty($filters['search']), function (Builder $q) use ($filters): void {
                $t = '%'.trim($filters['search']).'%';
                $q->where(fn (Builder $i) => $i->where('name', 'like', $t)->orWhere('code', 'like', $t));
            })
            ->with([
                'branch:id,name',
                'department:id,name',
                'assignments' => fn ($q) => $q->activeOn($today)
                    ->when($employeeIds !== [], fn (Builder $a) => $a->whereIn('employee_id', $employeeIds))
                    ->whereHas('employee', fn (Builder $e) => $e->visibleTo($user)->where('status', 'active')->whereNull('archived_at'))
                    ->with('employee:id,employee_code,full_name'),
            ])
            ->orderBy('name')
            ->limit(100)
            ->get();

        return view('shifts.print', [
            'shifts' => $shifts,
            'appliedFilters' => array_filter([
                'Branch' => ! empty($filters['branch_id']) ? Branch::find($filters['branch_id'])?->name : null,
                'Department' => ! empty($filters['department_id']) ? Department::find($filters['department_id'])?->name : null,
                'Status' => ! empty($filters['status']) ? ucfirst($filters['status']) : null,
                'Search' => $filters['search'] ?? null,
                'Selected' => $employeeIds !== [] ? count($employeeIds).' employee(s)' : null,
            ]),
            'backUrl' => route('shifts.index', array_diff_key($filters, ['employee_ids' => 1])),
        ]);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $branchIds = $user->visibleBranchIds();
        $today = today()->format('Y-m-d');

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'branch_id' => $request->query('branch_id') !== null && $request->query('branch_id') !== '' ? $request->integer('branch_id') : null,
            'department_id' => $request->query('department_id') !== null && $request->query('department_id') !== '' ? $request->integer('department_id') : null,
            'status' => in_array($request->query('status'), ['active', 'inactive'], true) ? (string) $request->query('status') : '',
            'overnight' => $request->boolean('overnight') ? '1' : '',
            'sort' => in_array($request->query('sort'), ['name', 'code', 'headcount', 'newest'], true) ? (string) $request->query('sort') : 'name',
        ];

        $shiftsQuery = Shift::query()
            ->forBranches($branchIds)
            ->with(['branch:id,name', 'department:id,name'])
            ->withCount([
                'assignments as active_assignments_count' => fn (Builder $query) => $query
                    ->activeOn($today)
                    ->whereHas('employee', fn (Builder $employee) => $employee->visibleTo($user)->where('status', 'active')->whereNull('archived_at')),
            ]);

        if ($filters['search'] !== '') {
            $term = '%'.$filters['search'].'%';
            $shiftsQuery->where(function (Builder $query) use ($term): void {
                $query->where('name', 'like', $term)->orWhere('code', 'like', $term);
            });
        }
        if ($filters['branch_id'] !== null) {
            $shiftsQuery->where('branch_id', $filters['branch_id']);
        }
        if ($filters['department_id'] !== null) {
            $shiftsQuery->where('department_id', $filters['department_id']);
        }
        if ($filters['status'] !== '') {
            $shiftsQuery->where('is_active', $filters['status'] === 'active');
        }
        if ($filters['overnight'] === '1') {
            $shiftsQuery->where('ends_next_day', true);
        }

        match ($filters['sort']) {
            'code' => $shiftsQuery->orderBy('code'),
            'headcount' => $shiftsQuery->orderByDesc('active_assignments_count')->orderBy('name'),
            'newest' => $shiftsQuery->orderByDesc('id'),
            default => $shiftsQuery->orderBy('branch_id')->orderBy('name'),
        };

        $counts = [
            'active' => Shift::query()->forBranches($branchIds)->where('is_active', true)->count(),
            'inactive' => Shift::query()->forBranches($branchIds)->where('is_active', false)->count(),
            'overnight' => Shift::query()->forBranches($branchIds)->where('is_active', true)->where('ends_next_day', true)->count(),
            'assigned_today' => EmployeeShiftAssignment::query()
                ->activeOn($today)
                ->whereHas('shift', fn (Builder $query) => $query->forBranches($branchIds))
                ->whereHas('employee', fn (Builder $query) => $query->visibleTo($user)->where('status', 'active')->whereNull('archived_at'))
                ->distinct('employee_id')
                ->count('employee_id'),
            'status_options' => AttendanceStatusOption::query()->whereIn('branch_id', $branchIds)->count(),
        ];

        return view('shifts.index', [
            'branches' => $this->visibleBranches($branchIds),
            'departments' => $this->visibleDepartments($branchIds),
            'shifts' => $shiftsQuery->paginate(15)->withQueryString(),
            'activeShifts' => $this->activeShifts($branchIds),
            'eligibleEmployees' => $this->eligibleEmployees($user),
            'filters' => $filters,
            'counts' => $counts,
            'canManageShifts' => $user->can('shifts.manage'),
            'canManagePolicy' => $user->can('attendance.policy.manage'),
        ]);
    }

    public function assignments(Request $request): View
    {
        $user = $request->user();
        $branchIds = $user->visibleBranchIds();
        $today = today()->format('Y-m-d');
        $filters = $this->assignmentFilters($request);

        $assignments = $this->assignmentsQuery($user, $branchIds, $filters)
            ->paginate(20)
            ->withQueryString();

        $baseVisible = EmployeeShiftAssignment::query()
            ->notCancelled()
            ->whereHas('shift', fn (Builder $query) => $query->whereIn('branch_id', $branchIds))
            ->whereHas('employee', fn (Builder $query) => $query->visibleTo($user));

        $activeEmployeesCount = Employee::query()
            ->visibleTo($user)
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->count();

        $assignedTodayCount = (clone $baseVisible)
            ->activeOn($today)
            ->whereHas('employee', fn (Builder $query) => $query->where('status', 'active')->whereNull('archived_at'))
            ->distinct('employee_id')
            ->count('employee_id');

        $counts = [
            'active' => (clone $baseVisible)->activeOn($today)->count(),
            'upcoming' => (clone $baseVisible)->whereDate('effective_from', '>', $today)->count(),
            'ended' => (clone $baseVisible)->whereNotNull('effective_until')->whereDate('effective_until', '<', $today)->count(),
            'unassigned' => max(0, $activeEmployeesCount - $assignedTodayCount),
        ];

        return view('shifts.assignments', [
            'branches' => $this->visibleBranches($branchIds),
            'departments' => $this->visibleDepartments($branchIds),
            'activeShifts' => $this->activeShifts($branchIds),
            'eligibleEmployees' => $this->eligibleEmployees($user),
            'assignments' => $assignments,
            'filters' => $filters,
            'counts' => $counts,
            'canManageShifts' => $user->can('shifts.manage'),
        ]);
    }

    public function exportAssignments(Request $request): StreamedResponse
    {
        $user = $request->user();
        $branchIds = $user->visibleBranchIds();
        $filters = $this->assignmentFilters($request);
        $rows = $this->assignmentsQuery($user, $branchIds, $filters)->get();
        $filename = 'shift-assignments-'.today()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Employee Code',
                'Employee Name',
                'Branch',
                'Department',
                'Shift Code',
                'Shift Name',
                'Starts At',
                'Ends At',
                'Effective From',
                'Effective Until',
                'Status',
            ]);
            foreach ($rows as $assignment) {
                fputcsv($out, [
                    $assignment->employee->employee_code,
                    $assignment->employee->full_name,
                    $assignment->shift->branch?->name ?? '',
                    $assignment->employee->department?->name ?? 'All departments',
                    $assignment->shift->code,
                    $assignment->shift->name,
                    substr((string) $assignment->shift->starts_at, 0, 5),
                    substr((string) $assignment->shift->ends_at, 0, 5).($assignment->shift->ends_next_day ? ' (+1d)' : ''),
                    $assignment->effective_from->format('Y-m-d'),
                    $assignment->effective_until?->format('Y-m-d') ?? 'Ongoing',
                    ucfirst($assignment->statusLabel()),
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function roster(Request $request): View
    {
        $user = $request->user();
        $branchIds = $user->visibleBranchIds();

        $weekParam = (string) $request->query('week', '');
        try {
            $weekStart = $weekParam !== ''
                ? CarbonImmutable::parse($weekParam)->startOfWeek(CarbonImmutable::MONDAY)
                : CarbonImmutable::today()->startOfWeek(CarbonImmutable::MONDAY);
        } catch (\Throwable) {
            $weekStart = CarbonImmutable::today()->startOfWeek(CarbonImmutable::MONDAY);
        }
        $weekEnd = $weekStart->addDays(6);

        $filters = [
            'week' => $weekStart->format('Y-m-d'),
            'branch_id' => $request->query('branch_id') !== null && $request->query('branch_id') !== '' ? $request->integer('branch_id') : null,
            'department_id' => $request->query('department_id') !== null && $request->query('department_id') !== '' ? $request->integer('department_id') : null,
        ];

        $weekDays = collect(range(0, 6))->map(fn (int $offset) => $weekStart->addDays($offset));

        $shiftsQuery = Shift::query()
            ->forBranches($branchIds)
            ->where('is_active', true)
            ->with(['branch:id,name', 'department:id,name'])
            ->orderBy('branch_id')
            ->orderBy('name');

        if ($filters['branch_id'] !== null) {
            $shiftsQuery->where('branch_id', $filters['branch_id']);
        }
        if ($filters['department_id'] !== null) {
            $shiftsQuery->where('department_id', $filters['department_id']);
        }

        $shifts = $shiftsQuery->get();

        $assignments = EmployeeShiftAssignment::query()
            ->notCancelled()
            ->whereIn('shift_id', $shifts->pluck('id'))
            ->whereDate('effective_from', '<=', $weekEnd->format('Y-m-d'))
            ->where(function (Builder $query) use ($weekStart): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $weekStart->format('Y-m-d'));
            })
            ->whereHas('employee', fn (Builder $query) => $query->visibleTo($user)->where('status', 'active')->whereNull('archived_at'))
            ->with('employee:id,employee_code,full_name')
            ->get()
            ->groupBy('shift_id');

        $dailyTotals = array_fill(0, 7, 0);
        $rosterRows = $shifts->map(function (Shift $shift) use ($assignments, $weekDays, &$dailyTotals): array {
            $shiftAssignments = $assignments->get($shift->id, collect());
            $days = [];
            foreach ($weekDays as $index => $day) {
                $dateStr = $day->format('Y-m-d');
                $weekday = $day->dayOfWeekIso;
                $scheduled = $shift->scheduled_weekdays === null || $shift->scheduled_weekdays === []
                    ? null
                    : in_array($weekday, $shift->scheduled_weekdays, true);

                $onDay = $shiftAssignments->filter(function (EmployeeShiftAssignment $assignment) use ($dateStr): bool {
                    $from = $assignment->effective_from->format('Y-m-d');
                    $until = $assignment->effective_until?->format('Y-m-d');

                    return $from <= $dateStr && ($until === null || $until >= $dateStr);
                })->values();

                if ($scheduled !== false) {
                    $dailyTotals[$index] += $onDay->count();
                }

                $days[] = [
                    'date' => $dateStr,
                    'scheduled' => $scheduled,
                    'count' => $onDay->count(),
                    'employees' => $onDay->map(fn (EmployeeShiftAssignment $a) => $a->employee->employee_code.' · '.$a->employee->full_name)->all(),
                ];
            }

            return [
                'shift' => $shift,
                'days' => $days,
            ];
        });

        $activeEmployeesCount = Employee::query()
            ->visibleTo($user)
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->when($filters['branch_id'] !== null, fn (Builder $q) => $q->where('branch_id', $filters['branch_id']))
            ->when($filters['department_id'] !== null, fn (Builder $q) => $q->where('department_id', $filters['department_id']))
            ->count();

        $assignedInWeekCount = EmployeeShiftAssignment::query()
            ->notCancelled()
            ->whereHas('shift', fn (Builder $query) => $query->forBranches($branchIds))
            ->whereDate('effective_from', '<=', $weekEnd->format('Y-m-d'))
            ->where(function (Builder $query) use ($weekStart): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $weekStart->format('Y-m-d'));
            })
            ->whereHas('employee', fn (Builder $query) => $query
                ->visibleTo($user)
                ->where('status', 'active')
                ->whereNull('archived_at')
                ->when($filters['branch_id'] !== null, fn (Builder $q) => $q->where('branch_id', $filters['branch_id']))
                ->when($filters['department_id'] !== null, fn (Builder $q) => $q->where('department_id', $filters['department_id'])))
            ->distinct('employee_id')
            ->count('employee_id');

        return view('shifts.roster', [
            'branches' => $this->visibleBranches($branchIds),
            'departments' => $this->visibleDepartments($branchIds),
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'weekDays' => $weekDays,
            'rosterRows' => $rosterRows,
            'dailyTotals' => $dailyTotals,
            'unassignedCount' => max(0, $activeEmployeesCount - $assignedInWeekCount),
            'filters' => $filters,
            'canManageShifts' => $user->can('shifts.manage'),
        ]);
    }

    public function policy(Request $request): View
    {
        $user = $request->user();
        $branchIds = $user->visibleBranchIds();

        return view('shifts.policy', [
            'branches' => $this->visibleBranches($branchIds),
            'statusOptions' => AttendanceStatusOption::query()
                ->whereIn('branch_id', $branchIds)
                ->with('branch:id,name')
                ->orderBy('branch_id')
                ->orderBy('label')
                ->paginate(20),
            'canManagePolicy' => $user->can('attendance.policy.manage'),
        ]);
    }

    public function store(StoreShiftRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $branchId = isset($data['branch_id']) && $data['branch_id'] !== null ? (int) $data['branch_id'] : null;
        $this->authorizeShiftBranch($request->user(), $branchId);
        $this->validateShiftDepartment($branchId, $data['department_id'] ?? null);

        $shift = Shift::query()->create([
            ...$data,
            'branch_id' => $branchId,
            'department_id' => $data['department_id'] ?? null,
            'scheduled_weekdays' => isset($data['scheduled_weekdays'])
                ? array_map('intval', $data['scheduled_weekdays'])
                : null,
            'is_active' => $data['is_active'] ?? true,
        ]);
        $this->recordAudit($request, 'shift.created', Shift::class, $shift->id, [
            'branch_id' => $shift->branch_id,
            'department_id' => $shift->department_id,
        ]);

        return redirect()
            ->route('shifts.index')
            ->with('status', 'Shift created.')
            ->with('toast', Toast::success('Shift created', "{$shift->name} ({$shift->code}) is ready."));
    }

    public function update(StoreShiftRequest $request, Shift $shift): RedirectResponse
    {
        $this->authorizeShiftBranch($request->user(), $shift->branch_id);
        $data = $request->validated();
        $submittedBranchId = isset($data['branch_id']) && $data['branch_id'] !== null ? (int) $data['branch_id'] : null;
        abort_unless($submittedBranchId === $shift->branch_id, 422, 'A shift cannot be moved to another branch.');
        $this->validateShiftDepartment($shift->branch_id, $data['department_id'] ?? null);
        $before = $shift->only([
            'department_id', 'code', 'name', 'starts_at', 'ends_at', 'ends_next_day',
            'grace_period_minutes', 'break_duration_minutes', 'scheduled_weekdays',
        ]);

        $shift->update([
            ...$data,
            'branch_id' => $shift->branch_id,
            'department_id' => $data['department_id'] ?? null,
            'scheduled_weekdays' => isset($data['scheduled_weekdays'])
                ? array_map('intval', $data['scheduled_weekdays'])
                : null,
            'is_active' => $data['is_active'] ?? $shift->is_active,
        ]);
        $this->recordAudit($request, 'shift.updated', Shift::class, $shift->id, [
            'before' => $before,
            'after' => $shift->only(array_keys($before)),
        ]);

        return redirect()
            ->route('shifts.index')
            ->with('status', 'Shift updated.')
            ->with('toast', Toast::success('Shift updated', "{$shift->name} ({$shift->code}) saved."));
    }

    public function duplicate(StoreShiftRequest $request, Shift $shift): RedirectResponse
    {
        $this->authorizeShiftBranch($request->user(), $shift->branch_id);
        $data = $request->validated();
        $branchId = isset($data['branch_id']) && $data['branch_id'] !== null ? (int) $data['branch_id'] : null;
        $this->authorizeShiftBranch($request->user(), $branchId);
        $this->validateShiftDepartment($branchId, $data['department_id'] ?? null);

        $copy = Shift::query()->create([
            ...$data,
            'branch_id' => $branchId,
            'department_id' => $data['department_id'] ?? null,
            'scheduled_weekdays' => isset($data['scheduled_weekdays'])
                ? array_map('intval', $data['scheduled_weekdays'])
                : null,
            'is_active' => true,
        ]);
        $this->recordAudit($request, 'shift.duplicated', Shift::class, $copy->id, [
            'source_shift_id' => $shift->id,
            'branch_id' => $copy->branch_id,
            'department_id' => $copy->department_id,
        ]);

        return redirect()
            ->route('shifts.index')
            ->with('toast', Toast::success('Shift duplicated', "Created {$copy->name} ({$copy->code}) from {$shift->code}."));
    }

    public function updateShiftStatus(Request $request, Shift $shift): RedirectResponse
    {
        abort_unless($request->user()->can('shifts.manage'), 403);
        $this->authorizeShiftBranch($request->user(), $shift->branch_id);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $shift->update(['is_active' => $data['is_active']]);
        $this->recordAudit($request, 'shift.status_updated', Shift::class, $shift->id, [
            'is_active' => $shift->is_active,
        ]);

        $title = $shift->is_active ? 'Shift reactivated' : 'Shift archived';

        return redirect()
            ->route('shifts.index')
            ->with('status', 'Shift status updated.')
            ->with('toast', Toast::success($title, "{$shift->name} ({$shift->code})"));
    }

    public function storeStatus(StoreAttendanceStatusRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $branchId = (int) $data['branch_id'];
        $this->authorizeBranch($request->user(), $branchId);
        $status = AttendanceStatusOption::query()->create([
            ...$data,
            'branch_id' => $branchId,
            'is_active' => true,
        ]);
        $this->recordAudit($request, 'attendance.status_created', AttendanceStatusOption::class, $status->id, [
            'branch_id' => $branchId,
            'code' => $status->code,
        ]);

        $targetRoute = $request->input('return_to') === 'policy' ? 'shifts.policy' : 'shifts.index';

        return redirect()
            ->route($targetRoute)
            ->with('status', 'Attendance status option created.')
            ->with('toast', Toast::success('Status option added', "{$status->label} ({$status->code})"));
    }

    public function updateStatus(Request $request, AttendanceStatusOption $status): RedirectResponse
    {
        abort_unless($request->user()->can('attendance.policy.manage'), 403);
        $this->authorizeBranch($request->user(), $status->branch_id);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $status->update(['is_active' => $data['is_active']]);
        $this->recordAudit($request, 'attendance.status_updated', AttendanceStatusOption::class, $status->id, [
            'is_active' => $status->is_active,
        ]);

        $targetRoute = $request->input('return_to') === 'policy' ? 'shifts.policy' : 'shifts.index';

        return redirect()
            ->route($targetRoute)
            ->with('status', 'Attendance status option updated.')
            ->with('toast', Toast::success($status->is_active ? 'Status reactivated' : 'Status deactivated', $status->label));
    }

    public function assign(AssignShiftRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $employee = Employee::query()
            ->visibleTo($request->user())
            ->where('employee_code', strtoupper(trim($data['employee_code'])))
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->firstOrFail();
        $shift = Shift::query()
            ->forBranches($request->user()->visibleBranchIds())
            ->where('is_active', true)
            ->findOrFail($data['shift_id']);
        if (($shift->branch_id !== null && $shift->branch_id !== $employee->branch_id)
            || ($shift->department_id !== null && $shift->department_id !== $employee->department_id)) {
            throw ValidationException::withMessages([
                'shift_id' => 'The selected shift does not apply to this employee’s branch and department.',
            ]);
        }
        if ($employee->joining_date->format('Y-m-d') > $data['effective_from']) {
            throw ValidationException::withMessages([
                'effective_from' => 'A shift assignment cannot begin before the employee joining date.',
            ]);
        }

        DB::transaction(function () use ($request, $data, $employee, $shift): void {
            $employee = Employee::query()
                ->visibleTo($request->user())
                ->whereKey($employee->id)
                ->lockForUpdate()
                ->firstOrFail();
            $shift = Shift::query()
                ->forBranches($request->user()->visibleBranchIds())
                ->whereKey($shift->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                $employee->status === 'active'
                    && $employee->archived_at === null
                    && $shift->is_active
                    && ($shift->branch_id === null || $shift->branch_id === $employee->branch_id)
                    && ($shift->department_id === null || $shift->department_id === $employee->department_id),
                409,
                'The employee or shift changed before the assignment could be saved.',
            );
            if ($employee->joining_date->format('Y-m-d') > $data['effective_from']) {
                throw ValidationException::withMessages([
                    'effective_from' => 'A shift assignment cannot begin before the employee joining date.',
                ]);
            }
            $conflict = EmployeeShiftAssignment::query()
                ->where('employee_id', $employee->id)
                ->whereNull('cancelled_at')
                ->whereDate('effective_from', '<=', $data['effective_until'] ?? '9999-12-31')
                ->where(function (Builder $query) use ($data): void {
                    $query->whereNull('effective_until')
                        ->orWhereDate('effective_until', '>=', $data['effective_from']);
                })
                ->lockForUpdate()
                ->exists();
            if ($conflict) {
                throw ValidationException::withMessages([
                    'employee_code' => 'This employee already has a shift assignment that overlaps the requested dates.',
                ]);
            }

            $assignment = EmployeeShiftAssignment::query()->create([
                'employee_id' => $employee->id,
                'shift_id' => $shift->id,
                'effective_from' => $data['effective_from'],
                'effective_until' => $data['effective_until'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            $this->recordAudit($request, 'shift.assigned', Employee::class, $employee->id, [
                'assignment_id' => $assignment->id,
                'shift_id' => $shift->id,
                'effective_from' => $data['effective_from'],
                'effective_until' => $data['effective_until'] ?? null,
            ]);
        });

        $targetRoute = $request->input('return_to') === 'assignments' ? 'shifts.assignments' : 'shifts.index';

        return redirect()
            ->route($targetRoute)
            ->with('status', 'Shift assignment added to employee history.')
            ->with('toast', Toast::success('Shift assigned', "{$employee->full_name} → {$shift->name}"));
    }

    public function bulkAssign(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('shifts.manage'), 403);

        $data = $request->validate([
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer', 'distinct'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ]);

        $assignedCount = 0;
        $skipped = [];

        DB::transaction(function () use ($request, $data, &$assignedCount, &$skipped): void {
            $shift = Shift::query()
                ->forBranches($request->user()->visibleBranchIds())
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail($data['shift_id']);

            $employees = Employee::query()
                ->visibleTo($request->user())
                ->whereIn('id', $data['employee_ids'])
                ->where('status', 'active')
                ->whereNull('archived_at')
                ->orderBy('full_name')
                ->lockForUpdate()
                ->get();

            foreach ($employees as $employee) {
                if (($shift->branch_id !== null && $shift->branch_id !== $employee->branch_id)
                    || ($shift->department_id !== null && $shift->department_id !== $employee->department_id)) {
                    $skipped[] = [
                        'label' => "{$employee->employee_code} · {$employee->full_name}",
                        'text' => 'Different branch or department',
                    ];

                    continue;
                }

                if ($employee->joining_date->format('Y-m-d') > $data['effective_from']) {
                    $skipped[] = [
                        'label' => "{$employee->employee_code} · {$employee->full_name}",
                        'text' => 'Starts before joining date ('.$employee->joining_date->format('Y-m-d').')',
                    ];

                    continue;
                }

                $conflict = EmployeeShiftAssignment::query()
                    ->where('employee_id', $employee->id)
                    ->whereNull('cancelled_at')
                    ->whereDate('effective_from', '<=', $data['effective_until'] ?? '9999-12-31')
                    ->where(function (Builder $query) use ($data): void {
                        $query->whereNull('effective_until')
                            ->orWhereDate('effective_until', '>=', $data['effective_from']);
                    })
                    ->lockForUpdate()
                    ->exists();

                if ($conflict) {
                    $skipped[] = [
                        'label' => "{$employee->employee_code} · {$employee->full_name}",
                        'text' => 'Overlapping shift assignment on these dates',
                    ];

                    continue;
                }

                $assignment = EmployeeShiftAssignment::query()->create([
                    'employee_id' => $employee->id,
                    'shift_id' => $shift->id,
                    'effective_from' => $data['effective_from'],
                    'effective_until' => $data['effective_until'] ?? null,
                    'created_by' => $request->user()->id,
                ]);
                $this->recordAudit($request, 'shift.assigned', Employee::class, $employee->id, [
                    'assignment_id' => $assignment->id,
                    'shift_id' => $shift->id,
                    'effective_from' => $data['effective_from'],
                    'effective_until' => $data['effective_until'] ?? null,
                    'bulk' => true,
                ]);
                $assignedCount++;
            }
        });

        $targetRoute = $request->input('return_to') === 'index' ? 'shifts.index' : 'shifts.assignments';

        if ($assignedCount === 0) {
            return redirect()
                ->route($targetRoute)
                ->with('toast', Toast::error('No employees assigned', 'Every selected employee had a conflict or branch/department mismatch.', $skipped));
        }

        if ($skipped !== []) {
            return redirect()
                ->route($targetRoute)
                ->with('toast', Toast::warning(
                    "Assigned {$assignedCount} ".($assignedCount === 1 ? 'employee' : 'employees'),
                    count($skipped).' skipped due to conflicts or eligibility.',
                    $skipped,
                ));
        }

        return redirect()
            ->route($targetRoute)
            ->with('toast', Toast::success(
                "Assigned {$assignedCount} ".($assignedCount === 1 ? 'employee' : 'employees'),
                'Shift assignments saved.',
            ));
    }

    public function endAssignment(EndShiftAssignmentRequest $request, EmployeeShiftAssignment $assignment): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $assignment, $data): void {
            $assignment = EmployeeShiftAssignment::query()
                ->whereKey($assignment->id)
                ->whereHas('shift', fn (Builder $query) => $query->forBranches($request->user()->visibleBranchIds()))
                ->whereHas('employee', fn (Builder $query) => $query->visibleTo($request->user()))
                ->lockForUpdate()
                ->firstOrFail();
            abort_if($assignment->cancelled_at !== null, 409, 'This shift assignment was cancelled.');
            abort_if($assignment->effective_until !== null, 409, 'This shift assignment already has an end date.');
            if ($data['effective_until'] < $assignment->effective_from->format('Y-m-d')) {
                throw ValidationException::withMessages([
                    'effective_until' => 'The assignment end date cannot be before its start date.',
                ]);
            }

            $assignment->update(['effective_until' => $data['effective_until']]);
            $this->recordAudit($request, 'shift.assignment_ended', Employee::class, $assignment->employee_id, [
                'assignment_id' => $assignment->id,
                'effective_until' => $data['effective_until'],
            ]);
        });

        $targetRoute = $request->input('return_to') === 'assignments' ? 'shifts.assignments' : 'shifts.index';

        return redirect()
            ->route($targetRoute)
            ->with('status', 'Shift assignment end date recorded.')
            ->with('toast', Toast::success('Assignment ended', 'End date '.$data['effective_until'].' saved.'));
    }

    public function reassign(Request $request, EmployeeShiftAssignment $assignment): RedirectResponse
    {
        abort_unless($request->user()->can('shifts.manage'), 403);

        $data = $request->validate([
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ]);

        $newShiftName = '';
        $employeeName = '';

        DB::transaction(function () use ($request, $assignment, $data, &$newShiftName, &$employeeName): void {
            $assignment = EmployeeShiftAssignment::query()
                ->whereKey($assignment->id)
                ->whereHas('shift', fn (Builder $query) => $query->forBranches($request->user()->visibleBranchIds()))
                ->whereHas('employee', fn (Builder $query) => $query->visibleTo($request->user()))
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($assignment->cancelled_at !== null, 409, 'This shift assignment was cancelled.');
            abort_if($assignment->effective_until !== null, 409, 'This shift assignment already has an end date.');

            if ($data['effective_from'] <= $assignment->effective_from->format('Y-m-d')) {
                throw ValidationException::withMessages([
                    'effective_from' => 'Reassignment start date must be after the current assignment start date ('.$assignment->effective_from->format('Y-m-d').').',
                ]);
            }

            $employee = Employee::query()
                ->visibleTo($request->user())
                ->whereKey($assignment->employee_id)
                ->lockForUpdate()
                ->firstOrFail();

            $newShift = Shift::query()
                ->forBranches($request->user()->visibleBranchIds())
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail($data['shift_id']);

            if ($newShift->id === $assignment->shift_id) {
                throw ValidationException::withMessages([
                    'shift_id' => 'Choose a different shift to reassign this employee.',
                ]);
            }

            if (($newShift->branch_id !== null && $newShift->branch_id !== $employee->branch_id)
                || ($newShift->department_id !== null && $newShift->department_id !== $employee->department_id)) {
                throw ValidationException::withMessages([
                    'shift_id' => 'The selected shift does not apply to this employee’s branch and department.',
                ]);
            }

            $endPreviousOn = CarbonImmutable::parse($data['effective_from'])->subDay()->format('Y-m-d');

            $conflict = EmployeeShiftAssignment::query()
                ->where('employee_id', $employee->id)
                ->where('id', '!=', $assignment->id)
                ->whereNull('cancelled_at')
                ->whereDate('effective_from', '<=', $data['effective_until'] ?? '9999-12-31')
                ->where(function (Builder $query) use ($data): void {
                    $query->whereNull('effective_until')
                        ->orWhereDate('effective_until', '>=', $data['effective_from']);
                })
                ->lockForUpdate()
                ->exists();

            if ($conflict) {
                throw ValidationException::withMessages([
                    'effective_from' => 'This employee has another assignment overlapping the requested dates.',
                ]);
            }

            $assignment->update(['effective_until' => $endPreviousOn]);
            $this->recordAudit($request, 'shift.assignment_ended', Employee::class, $employee->id, [
                'assignment_id' => $assignment->id,
                'effective_until' => $endPreviousOn,
                'reassigned' => true,
            ]);

            $newAssignment = EmployeeShiftAssignment::query()->create([
                'employee_id' => $employee->id,
                'shift_id' => $newShift->id,
                'effective_from' => $data['effective_from'],
                'effective_until' => $data['effective_until'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            $this->recordAudit($request, 'shift.assigned', Employee::class, $employee->id, [
                'assignment_id' => $newAssignment->id,
                'shift_id' => $newShift->id,
                'effective_from' => $data['effective_from'],
                'effective_until' => $data['effective_until'] ?? null,
                'reassigned_from_assignment_id' => $assignment->id,
            ]);

            $newShiftName = $newShift->name;
            $employeeName = $employee->full_name;
        });

        return redirect()
            ->route('shifts.assignments')
            ->with('toast', Toast::success('Employee reassigned', "{$employeeName} → {$newShiftName} from {$data['effective_from']}"));
    }

    /**
     * @return array{search: string, branch_id: int|null, department_id: int|null, shift_id: int|null, state: string, sort: string}
     */
    private function assignmentFilters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search', '')),
            'branch_id' => $request->query('branch_id') !== null && $request->query('branch_id') !== '' ? $request->integer('branch_id') : null,
            'department_id' => $request->query('department_id') !== null && $request->query('department_id') !== '' ? $request->integer('department_id') : null,
            'shift_id' => $request->query('shift_id') !== null && $request->query('shift_id') !== '' ? $request->integer('shift_id') : null,
            'state' => in_array($request->query('state'), ['active', 'upcoming', 'ended', 'cancelled'], true) ? (string) $request->query('state') : '',
            'sort' => in_array($request->query('sort'), ['newest', 'oldest', 'employee', 'shift'], true) ? (string) $request->query('sort') : 'newest',
        ];
    }

    /**
     * @param  list<int>  $branchIds
     * @param  array{search: string, branch_id: int|null, department_id: int|null, shift_id: int|null, state: string, sort: string}  $filters
     */
    private function assignmentsQuery(User $user, array $branchIds, array $filters): Builder
    {
        $today = today()->format('Y-m-d');

        $query = EmployeeShiftAssignment::query()
            ->whereHas('shift', fn (Builder $q) => $q->forBranches($branchIds))
            ->whereHas('employee', fn (Builder $q) => $q->visibleTo($user))
            ->with([
                'employee:id,employee_code,full_name,branch_id,department_id',
                'employee.department:id,name',
                'shift:id,code,name,branch_id,department_id,starts_at,ends_at,ends_next_day',
                'shift.branch:id,name',
            ]);

        if ($filters['search'] !== '') {
            $term = '%'.$filters['search'].'%';
            $query->where(function (Builder $q) use ($term): void {
                $q->whereHas('employee', fn (Builder $e) => $e->where('full_name', 'like', $term)->orWhere('employee_code', 'like', $term))
                    ->orWhereHas('shift', fn (Builder $s) => $s->where('name', 'like', $term)->orWhere('code', 'like', $term));
            });
        }
        if ($filters['branch_id'] !== null) {
            $query->whereHas('shift', fn (Builder $q) => $q->where('branch_id', $filters['branch_id']));
        }
        if ($filters['department_id'] !== null) {
            $query->whereHas('employee', fn (Builder $q) => $q->where('department_id', $filters['department_id']));
        }
        if ($filters['shift_id'] !== null) {
            $query->where('shift_id', $filters['shift_id']);
        }
        match ($filters['state']) {
            'active' => $query->activeOn($today),
            'upcoming' => $query->notCancelled()->whereDate('effective_from', '>', $today),
            'ended' => $query->notCancelled()->whereNotNull('effective_until')->whereDate('effective_until', '<', $today),
            'cancelled' => $query->whereNotNull('cancelled_at'),
            default => null,
        };

        match ($filters['sort']) {
            'oldest' => $query->orderBy('effective_from')->orderBy('id'),
            'employee' => $query->join('employees', 'employees.id', '=', 'employee_shift_assignments.employee_id')
                ->orderBy('employees.full_name')
                ->select('employee_shift_assignments.*'),
            'shift' => $query->join('shifts', 'shifts.id', '=', 'employee_shift_assignments.shift_id')
                ->orderBy('shifts.name')
                ->select('employee_shift_assignments.*'),
            default => $query->orderByDesc('effective_from')->orderByDesc('id'),
        };

        return $query;
    }

    /**
     * @param  list<int>  $branchIds
     */
    private function visibleBranches(array $branchIds): Collection
    {
        return Branch::query()->whereIn('id', $branchIds)->where('is_active', true)->orderBy('name')->get();
    }

    /**
     * @param  list<int>  $branchIds
     */
    private function visibleDepartments(array $branchIds): Collection
    {
        return Department::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  list<int>  $branchIds
     */
    private function activeShifts(array $branchIds): Collection
    {
        return Shift::query()
            ->forBranches($branchIds)
            ->where('is_active', true)
            ->with(['branch:id,name', 'department:id,name'])
            ->orderByRaw('branch_id is not null')
            ->orderBy('branch_id')
            ->orderBy('name')
            ->get();
    }

    private function eligibleEmployees(User $user): Collection
    {
        return Employee::query()
            ->visibleTo($user)
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->with(['branch:id,name', 'department:id,name'])
            ->orderBy('full_name')
            ->get(['id', 'employee_code', 'full_name', 'branch_id', 'department_id']);
    }

    private function authorizeShiftBranch(User $user, ?int $branchId): void
    {
        if ($branchId !== null) {
            $this->authorizeBranch($user, $branchId);
        }
    }

    private function authorizeBranch(User $user, int $branchId): void
    {
        abort_unless(in_array($branchId, $user->visibleBranchIds(), true), 404);
    }

    private function validateShiftDepartment(?int $branchId, mixed $departmentId): void
    {
        if ($departmentId === null) {
            return;
        }

        $valid = Department::query()
            ->whereKey($departmentId)
            ->where('is_active', true)
            ->exists();
        if (! $valid) {
            throw ValidationException::withMessages([
                'department_id' => 'Choose an active department.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function recordAudit(
        Request $request,
        string $event,
        string $subjectType,
        int $subjectId,
        array $properties = [],
    ): void {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'properties' => $properties,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
