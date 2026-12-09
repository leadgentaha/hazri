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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ShiftController extends Controller
{
    public function index(Request $request): View
    {
        $branchIds = $this->visibleBranchIds($request->user());

        return view('shifts.index', [
            'branches' => Branch::query()->whereIn('id', $branchIds)->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::query()
                ->whereIn('branch_id', $branchIds)
                ->where('is_active', true)
                ->with('branch:id,name')
                ->orderBy('name')
                ->get(),
            'shifts' => Shift::query()
                ->whereIn('branch_id', $branchIds)
                ->with(['branch:id,name', 'department:id,name'])
                ->orderBy('branch_id')
                ->orderBy('name')
                ->paginate(15, ['*'], 'shifts'),
            'activeShifts' => Shift::query()
                ->whereIn('branch_id', $branchIds)
                ->where('is_active', true)
                ->with('branch:id,name')
                ->orderBy('branch_id')
                ->orderBy('name')
                ->get(),
            'assignments' => EmployeeShiftAssignment::query()
                ->whereHas('shift', fn (Builder $query) => $query->whereIn('branch_id', $branchIds))
                ->whereHas('employee', fn (Builder $query) => $query->visibleTo($request->user()))
                ->with(['employee:id,employee_code,full_name,branch_id', 'shift:id,code,name,branch_id'])
                ->orderByDesc('effective_from')
                ->paginate(15, ['*'], 'assignments'),
            'statusOptions' => AttendanceStatusOption::query()
                ->whereIn('branch_id', $branchIds)
                ->with('branch:id,name')
                ->orderBy('branch_id')
                ->orderBy('label')
                ->paginate(15, ['*'], 'statuses'),
            'canManageShifts' => $request->user()->can('shifts.manage'),
            'canManagePolicy' => $request->user()->can('attendance.policy.manage'),
        ]);
    }

    public function store(StoreShiftRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $branchId = (int) $data['branch_id'];
        $this->authorizeBranch($request->user(), $branchId);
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

        return redirect()->route('shifts.index')->with('status', 'Shift created.');
    }

    public function update(StoreShiftRequest $request, Shift $shift): RedirectResponse
    {
        $this->authorizeBranch($request->user(), $shift->branch_id);
        $data = $request->validated();
        abort_unless((int) $data['branch_id'] === $shift->branch_id, 422, 'A shift cannot be moved to another branch.');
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

        return redirect()->route('shifts.index')->with('status', 'Shift updated.');
    }

    public function updateShiftStatus(Request $request, Shift $shift): RedirectResponse
    {
        abort_unless($request->user()->can('shifts.manage'), 403);
        $this->authorizeBranch($request->user(), $shift->branch_id);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $shift->update(['is_active' => $data['is_active']]);
        $this->recordAudit($request, 'shift.status_updated', Shift::class, $shift->id, [
            'is_active' => $shift->is_active,
        ]);

        return redirect()->route('shifts.index')->with('status', 'Shift status updated.');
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

        return redirect()->route('shifts.index')->with('status', 'Attendance status option created.');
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

        return redirect()->route('shifts.index')->with('status', 'Attendance status option updated.');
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
            ->whereIn('branch_id', $this->visibleBranchIds($request->user()))
            ->where('is_active', true)
            ->findOrFail($data['shift_id']);
        if ($shift->branch_id !== $employee->branch_id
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
                ->whereIn('branch_id', $this->visibleBranchIds($request->user()))
                ->whereKey($shift->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                $employee->status === 'active'
                    && $employee->archived_at === null
                    && $shift->is_active
                    && $shift->branch_id === $employee->branch_id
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

        return redirect()->route('shifts.index')->with('status', 'Shift assignment added to employee history.');
    }

    public function endAssignment(EndShiftAssignmentRequest $request, EmployeeShiftAssignment $assignment): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $assignment, $data): void {
            $assignment = EmployeeShiftAssignment::query()
                ->whereKey($assignment->id)
                ->whereHas('shift', fn (Builder $query) => $query->whereIn('branch_id', $this->visibleBranchIds($request->user())))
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

        return redirect()->route('shifts.index')->with('status', 'Shift assignment end date recorded.');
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

    private function authorizeBranch(User $user, int $branchId): void
    {
        abort_unless(in_array($branchId, $this->visibleBranchIds($user), true), 404);
    }

    private function validateShiftDepartment(int $branchId, mixed $departmentId): void
    {
        if ($departmentId === null) {
            return;
        }

        $valid = Department::query()
            ->whereKey($departmentId)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->exists();
        if (! $valid) {
            throw ValidationException::withMessages([
                'department_id' => 'Choose an active department belonging to the selected branch.',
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
