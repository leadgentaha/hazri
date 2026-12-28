<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReopenAttendanceRecordRequest;
use App\Http\Requests\ReviewAttendanceRecordRequest;
use App\Http\Requests\StoreAttendanceRecordRequest;
use App\Http\Requests\UpdateAttendanceRecordRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordVersion;
use App\Models\AttendanceStatusOption;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchPayrollPolicy;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeShiftAssignment;
use App\Models\Shift;
use App\Models\User;
use App\Services\Payroll\AttendancePayrollCalculator;
use App\Support\Toast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public const WORKFLOW_STATES = ['entered', 'submitted', 'reviewed', 'returned'];

    private const SORTS = ['shift', 'name', 'code', 'status', 'workflow', 'check_in_asc', 'check_in_desc', 'check_out_asc', 'check_out_desc', 'recent'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'shift_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'workflow_state' => ['nullable', Rule::in(self::WORKFLOW_STATES)],
            'status_code' => ['nullable', 'string', 'max:50'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
        ]);
        $date = $filters['date'] ?? today()->format('Y-m-d');
        $sort = $filters['sort'] ?? 'shift';
        $branchIds = $request->user()->visibleBranchIds();
        $this->authorizeSelectedBranch($request->user(), $filters['branch_id'] ?? null);
        $this->authorizeSelectedShift($request->user(), $filters['shift_id'] ?? null);
        $this->authorizeSelectedDepartment($request->user(), $filters['department_id'] ?? null);

        $dayBase = $this->dayRecords($request->user(), $filters, $date);
        $stateCounts = (clone $dayBase)
            ->selectRaw('workflow_state, COUNT(*) as total')
            ->groupBy('workflow_state')
            ->pluck('total', 'workflow_state');

        $statusBreakdown = (clone $dayBase)
            ->join('attendance_status_options', 'attendance_status_options.id', '=', 'attendance_records.status_option_id')
            ->select('attendance_status_options.code', 'attendance_status_options.label', DB::raw('COUNT(*) as total'))
            ->groupBy('attendance_status_options.code', 'attendance_status_options.label')
            ->orderByDesc('total')
            ->get();

        $filteredRecords = $this->applyRecordFilters(clone $dayBase, $filters);
        $recordQuery = $this->sortRecords($filteredRecords, $sort)
            ->with([
                'employee:id,employee_code,full_name,branch_id,department_id',
                'employee.branch:id,name',
                'employee.department:id,name',
                'shift:id,code,name',
                'statusOption:id,branch_id,code,label',
                'reviewedBy:id,name',
            ])
            ->paginate(25)
            ->withQueryString();

        $weekday = CarbonImmutable::parse($date)->dayOfWeekIso;
        $search = trim((string) ($filters['search'] ?? ''));
        $unmarkedQuery = EmployeeShiftAssignment::query()
            ->whereNull('cancelled_at')
            ->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date))
            ->whereHas('employee', function (Builder $query) use ($request, $filters, $search): void {
                $query->visibleTo($request->user())
                    ->where('status', 'active')
                    ->whereNull('archived_at')
                    ->when($filters['branch_id'] ?? null, fn (Builder $builder, int $id) => $builder->where('branch_id', $id))
                    ->when($filters['department_id'] ?? null, fn (Builder $builder, int $id) => $builder->where('department_id', $id))
                    ->when($filters['employee_id'] ?? null, fn (Builder $builder, int $id) => $builder->whereKey($id))
                    ->when($search !== '', fn (Builder $builder) => $this->applyEmployeeSearch($builder, $search));
            })
            ->whereHas('shift', function (Builder $query) use ($branchIds, $filters, $weekday): void {
                $query->whereIn('branch_id', $branchIds)
                    ->where('is_active', true)
                    ->whereJsonContains('scheduled_weekdays', $weekday)
                    ->when($filters['branch_id'] ?? null, fn (Builder $builder, int $id) => $builder->where('branch_id', $id))
                    ->when($filters['shift_id'] ?? null, fn (Builder $builder, int $id) => $builder->whereKey($id));
            });

        $unmarkedTotal = (clone $unmarkedQuery)
            ->whereDoesntHave('employee.attendanceRecords', fn (Builder $q) => $q->whereDate('work_date', $date)->whereColumn('attendance_records.shift_id', 'employee_shift_assignments.shift_id'))
            ->count();

        $unmarkedAssignments = $unmarkedQuery
            ->with([
                'employee:id,employee_code,full_name,branch_id,department_id',
                'employee.attendanceRecords' => fn ($query) => $query->whereDate('work_date', $date),
                'shift:id,code,name,branch_id',
            ])
            ->orderBy('employee_id')
            ->paginate(25, ['*'], 'unmarked')
            ->withQueryString();

        $statusOptions = AttendanceStatusOption::query()
            ->where('is_active', true)
            ->orderBy('label')
            ->get();

        $activeEmployeesCount = Employee::query()
            ->visibleTo($request->user())
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->when($filters['branch_id'] ?? null, fn (Builder $builder, int $id) => $builder->where('branch_id', $id))
            ->when($filters['department_id'] ?? null, fn (Builder $builder, int $id) => $builder->where('department_id', $id))
            ->count();

        $unassignedActiveCount = Employee::query()
            ->visibleTo($request->user())
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->when($filters['branch_id'] ?? null, fn (Builder $builder, int $id) => $builder->where('branch_id', $id))
            ->when($filters['department_id'] ?? null, fn (Builder $builder, int $id) => $builder->where('department_id', $id))
            ->whereDoesntHave('shiftAssignments', fn (Builder $q) => $q
                ->whereNull('cancelled_at')
                ->whereDate('effective_from', '<=', $date)
                ->where(fn (Builder $end) => $end->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date)))
            ->count();

        $shiftsQuery = Shift::query()->forBranches($branchIds)->where('is_active', true);
        $shiftsCount = (clone $shiftsQuery)->count();

        return view('attendance.index', [
            'date' => $date,
            'sort' => $sort,
            'filters' => $filters,
            'records' => $recordQuery,
            'unmarkedAssignments' => $unmarkedAssignments,
            'branches' => Branch::query()->whereIn('id', $branchIds)->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(),
            'shifts' => $shiftsQuery->with('branch:id,name')->orderBy('name')->get(),
            'statusOptions' => $statusOptions,
            'statusBreakdown' => $statusBreakdown,
            'canCreate' => $request->user()->can('attendance.create'),
            'enteredCount' => (int) ($stateCounts['entered'] ?? 0),
            'submittedCount' => (int) ($stateCounts['submitted'] ?? 0),
            'reviewedCount' => (int) ($stateCounts['reviewed'] ?? 0),
            'returnedCount' => (int) ($stateCounts['returned'] ?? 0),
            'markedTotal' => (int) $stateCounts->sum(),
            'unmarkedTotal' => $unmarkedTotal,
            'activeEmployeesCount' => $activeEmployeesCount,
            'unassignedActiveCount' => $unassignedActiveCount,
            'shiftsCount' => $shiftsCount,
            'statusOptionsCount' => $statusOptions->count(),
        ]);
    }

    /**
     * Submits entered records, or marks submitted records reviewed, either for
     * selected record IDs or for every matching record on the work date.
     */
    public function bulkTransition(Request $request, string $action): RedirectResponse
    {
        abort_unless(in_array($action, ['submit', 'review'], true), 404);
        abort_unless($request->user()->can($action === 'submit' ? 'attendance.submit' : 'attendance.review'), 403);
        $filters = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'shift_id' => ['nullable', 'integer'],
            'record_ids' => ['nullable', 'array', 'max:200'],
            'record_ids.*' => ['integer'],
        ]);
        $this->authorizeSelectedBranch($request->user(), $filters['branch_id'] ?? null);
        $this->authorizeSelectedShift($request->user(), $filters['shift_id'] ?? null);
        $this->authorizeSelectedDepartment($request->user(), $filters['department_id'] ?? null);
        [$from, $to, $event] = $action === 'submit' ? ['entered', 'submitted', 'attendance.submitted'] : ['submitted', 'reviewed', 'attendance.reviewed'];

        $selectedIds = array_values(array_unique(array_map('intval', $filters['record_ids'] ?? [])));

        $count = DB::transaction(function () use ($request, $filters, $from, $to, $event, $selectedIds): int {
            $query = $this->dayRecords($request->user(), $filters, $filters['date'])
                ->where('workflow_state', $from)
                ->when($selectedIds !== [], fn (Builder $q) => $q->whereIn('id', $selectedIds));

            $records = $query->lockForUpdate()->get();
            foreach ($records as $record) {
                $this->appendVersion($record, $to, $request->user()->id);
                $record->update($to === 'submitted'
                    ? ['workflow_state' => 'submitted', 'submitted_at' => now()]
                    : ['workflow_state' => 'reviewed', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
                $this->recordAudit($request, $event, $record, ['bulk' => true]);
            }

            return $records->count();
        });

        $message = $action === 'submit' ? "Submitted {$count} record(s) for review." : "Marked {$count} record(s) as reviewed.";
        $redirectParams = array_filter(array_intersect_key($filters, array_flip(['date', 'branch_id', 'department_id', 'employee_id', 'shift_id'])), fn ($value) => $value !== null);

        return redirect()->route('attendance.index', $redirectParams)
            ->with('status', $message)
            ->with('toast', Toast::success($action === 'submit' ? 'Submitted for review' : 'Marked reviewed', $message));
    }

    /**
     * Manual bulk adjustment for selected entered or returned records.
     */
    public function bulkAdjust(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('attendance.update'), 403);
        $data = $request->validateWithBag('bulkAdjust', [
            'record_ids' => ['required', 'array', 'min:1', 'max:200'],
            'record_ids.*' => ['integer'],
            'status_code' => ['nullable', 'string', 'max:50'],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:5000'],
            'correction_reason' => ['required', 'string', 'min:3', 'max:2000'],
            'redirect_to' => ['nullable', 'string', 'max:500'],
        ]);

        if (empty($data['status_code']) && empty($data['check_in']) && empty($data['check_out']) && ! array_key_exists('note', $data)) {
            throw ValidationException::withMessages([
                'status_code' => 'Choose a status, time, or note to adjust.',
            ])->errorBag('bulkAdjust');
        }

        $ids = array_values(array_unique(array_map('intval', $data['record_ids'])));
        $updated = 0;
        $skipped = 0;

        $bypassApproval = $this->bypassesApproval($request->user());

        DB::transaction(function () use ($request, $data, $ids, $bypassApproval, &$updated, &$skipped): void {
            $records = $this->visibleRecords($request->user())
                ->whereIn('id', $ids)
                ->with('employee:id,branch_id')
                ->lockForUpdate()
                ->get();

            $targetStatus = null;
            if (! empty($data['status_code'])) {
                $targetStatus = AttendanceStatusOption::query()
                    ->where('is_active', true)
                    ->whereRaw('LOWER(code) = ?', [strtolower($data['status_code'])])
                    ->first();
            }

            foreach ($records as $record) {
                if (! $bypassApproval && ! in_array($record->workflow_state, ['entered', 'returned'], true)) {
                    $skipped++;

                    continue;
                }

                $newStatusId = $record->status_option_id;
                if (! empty($data['status_code'])) {
                    if (! $targetStatus) {
                        $skipped++;

                        continue;
                    }
                    $newStatusId = $targetStatus->id;
                }

                $this->appendVersion($record, 'corrected', $request->user()->id, $data['correction_reason']);
                $record->update([
                    'status_option_id' => $newStatusId,
                    'check_in' => $data['check_in'] ?? $record->check_in,
                    'check_out' => $data['check_out'] ?? $record->check_out,
                    'note' => isset($data['note']) && $data['note'] !== '' ? $data['note'] : $record->note,
                    'workflow_state' => $bypassApproval ? 'reviewed' : 'entered',
                    'submitted_at' => $bypassApproval ? ($record->submitted_at ?? now()) : null,
                    'reviewed_by' => $bypassApproval ? $request->user()->id : $record->reviewed_by,
                    'reviewed_at' => $bypassApproval ? now() : $record->reviewed_at,
                ]);
                $this->recordAudit($request, 'attendance.corrected', $record, [
                    'status_option_id' => $newStatusId,
                    'reason_recorded' => true,
                    'bulk' => true,
                ]);
                $updated++;
            }
        });

        $toast = $updated > 0
            ? Toast::success("Adjusted {$updated} ".str('record')->plural($updated), $skipped > 0 ? "Skipped {$skipped} locked or incompatible record(s)." : 'All changes recorded in version history.')
            : Toast::warning('No records adjusted', 'Selected records must be in entered or returned state with a matching branch status.');

        $redirect = $this->safeRedirectUrl($request->input('redirect_to')) ?? route('attendance.index');

        return redirect()->to($redirect)->with('toast', $toast);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function dayRecords(User $user, array $filters, string $date): Builder
    {
        return $this->visibleRecords($user)
            ->whereDate('work_date', $date)
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('branch_id', $id)))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('department_id', $id)))
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int $id) => $query->where('employee_id', $id))
            ->when($filters['shift_id'] ?? null, fn (Builder $query, int $id) => $query->where('shift_id', $id));
    }

    public function store(StoreAttendanceRecordRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $employee = Employee::query()
            ->visibleTo($request->user())
            ->whereKey($data['employee_id'])
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->firstOrFail();
        $shift = Shift::query()
            ->forBranches($request->user()->visibleBranchIds())
            ->where('is_active', true)
            ->findOrFail($data['shift_id']);
        $this->ensureApplicableShift($employee, $shift, $data['work_date']);
        $status = AttendanceStatusOption::query()
            ->where('is_active', true)
            ->findOrFail($data['status_option_id']);

        $bypassApproval = $this->bypassesApproval($request->user());

        DB::transaction(function () use ($request, $data, $employee, $shift, $status, $bypassApproval): void {
            $employee = Employee::query()
                ->visibleTo($request->user())
                ->whereKey($employee->id)
                ->lockForUpdate()
                ->firstOrFail();
            $shift = Shift::query()
                ->forBranches($request->user()->visibleBranchIds())
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail($shift->id);
            $status = AttendanceStatusOption::query()
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail($status->id);
            $this->ensureApplicableShift($employee, $shift, $data['work_date']);
            if (AttendanceRecord::query()
                ->where('employee_id', $employee->id)
                ->where('shift_id', $shift->id)
                ->whereDate('work_date', $data['work_date'])
                ->exists()) {
                throw ValidationException::withMessages([
                    'employee_id' => 'An attendance record already exists for this employee, date and shift.',
                ]);
            }

            $record = AttendanceRecord::query()->create([
                'employee_id' => $employee->id,
                'shift_id' => $shift->id,
                'status_option_id' => $status->id,
                'work_date' => $data['work_date'],
                'check_in' => $data['check_in'] ?? null,
                'check_out' => $data['check_out'] ?? null,
                'note' => $data['note'] ?? null,
                'workflow_state' => $bypassApproval ? 'reviewed' : 'entered',
                'entered_by' => $request->user()->id,
                'submitted_at' => $bypassApproval ? now() : null,
                'reviewed_by' => $bypassApproval ? $request->user()->id : null,
                'reviewed_at' => $bypassApproval ? now() : null,
            ]);
            $this->appendVersion($record, 'created', $request->user()->id);
            $this->recordAudit($request, 'attendance.created', $record, [
                'shift_id' => $shift->id,
                'status_option_id' => $status->id,
                'work_date' => $data['work_date'],
            ]);
        });

        return redirect()->route('attendance.index', ['date' => $data['work_date']])
            ->with('status', 'Manual attendance record entered.')
            ->with('toast', Toast::success('Attendance recorded', $employee->full_name.' marked '.$status->label.'.'));
    }

    /**
     * Mark several unmarked roster rows as present in one go, using each
     * branch's "present" status.
     */
    public function storePresent(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('attendance.create'), 403);
        $data = $request->validate([
            'work_date' => ['required', 'date_format:Y-m-d'],
            'entries' => ['required', 'array', 'min:1', 'max:200'],
            'entries.*' => ['required', 'string', 'regex:/^\d+:\d+$/'],
        ]);
        $created = 0;
        $skipped = 0;

        $bypassApproval = $this->bypassesApproval($request->user());

        foreach (array_unique($data['entries']) as $entry) {
            [$employeeId, $shiftId] = array_map('intval', explode(':', $entry));
            $saved = DB::transaction(function () use ($request, $data, $employeeId, $shiftId, $bypassApproval): bool {
                $employee = Employee::query()->visibleTo($request->user())->whereKey($employeeId)
                    ->where('status', 'active')->whereNull('archived_at')->lockForUpdate()->first();
                $shift = Shift::query()->forBranches($request->user()->visibleBranchIds())
                    ->where('is_active', true)->lockForUpdate()->find($shiftId);
                if (! $employee || ! $shift) {
                    return false;
                }
                $status = AttendanceStatusOption::query()
                    ->where('is_active', true)
                    ->where(fn (Builder $q) => $q->whereRaw('LOWER(code) = ?', ['present'])->orWhereRaw('LOWER(label) = ?', ['present']))
                    ->first();
                $assigned = ($shift->branch_id === null || $shift->branch_id === $employee->branch_id)
                    && ($shift->department_id === null || $shift->department_id === $employee->department_id)
                    && EmployeeShiftAssignment::query()->where('employee_id', $employee->id)->where('shift_id', $shift->id)
                        ->whereDate('effective_from', '<=', $data['work_date'])
                        ->where(fn (Builder $query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $data['work_date']))
                        ->whereNull('cancelled_at')->exists();
                if (! $status || ! $assigned || AttendanceRecord::query()->where('employee_id', $employee->id)
                    ->where('shift_id', $shift->id)->whereDate('work_date', $data['work_date'])->exists()) {
                    return false;
                }
                $record = AttendanceRecord::query()->create([
                    'employee_id' => $employee->id,
                    'shift_id' => $shift->id,
                    'status_option_id' => $status->id,
                    'work_date' => $data['work_date'],
                    'workflow_state' => $bypassApproval ? 'reviewed' : 'entered',
                    'entered_by' => $request->user()->id,
                    'submitted_at' => $bypassApproval ? now() : null,
                    'reviewed_by' => $bypassApproval ? $request->user()->id : null,
                    'reviewed_at' => $bypassApproval ? now() : null,
                ]);
                $this->appendVersion($record, 'created', $request->user()->id);
                $this->recordAudit($request, 'attendance.created', $record, [
                    'shift_id' => $shift->id,
                    'status_option_id' => $status->id,
                    'work_date' => $data['work_date'],
                    'bulk' => true,
                ]);

                return true;
            });
            $saved ? $created++ : $skipped++;
        }

        $message = "Marked {$created} ".str('employee')->plural($created).' present.';
        if ($skipped > 0) {
            $message .= " Skipped {$skipped}: already recorded, not assigned to that shift, or the branch has no status with the code \"present\".";
        }

        return redirect()->route('attendance.index', ['date' => $data['work_date']])
            ->with('status', $message)
            ->with('toast', Toast::success("Marked {$created} present", $skipped > 0 ? "Skipped {$skipped} row(s)." : null));
    }

    public function show(Request $request, AttendanceRecord $record): View
    {
        $record = $this->findVisibleRecord($request->user(), $record->id)
            ->load([
                'employee:id,employee_code,full_name,branch_id,department_id',
                'employee.branch:id,name',
                'employee.department:id,name',
                'shift:id,code,name,branch_id',
                'statusOption',
                'enteredBy:id,name',
                'reviewedBy:id,name',
                'versions.actor:id,name',
            ]);
        $statuses = AttendanceStatusOption::query()
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereKey($record->status_option_id))
            ->orderBy('label')
            ->get();
        $statusLabels = AttendanceStatusOption::query()
            ->pluck('label', 'id');

        $bypassApproval = $this->bypassesApproval($request->user());

        return view('attendance.show', [
            'record' => $record,
            'statuses' => $statuses,
            'statusLabels' => $statusLabels,
            'canUpdate' => $request->user()->can('attendance.update')
                && ($bypassApproval || in_array($record->workflow_state, ['entered', 'returned'], true)),
            'canSubmit' => $request->user()->can('attendance.submit') && $record->workflow_state === 'entered',
            'canReview' => $request->user()->can('attendance.review')
                && in_array($record->workflow_state, ['submitted', 'reviewed'], true),
        ]);
    }

    public function update(UpdateAttendanceRecordRequest $request, AttendanceRecord $record): RedirectResponse
    {
        $bypassApproval = $this->bypassesApproval($request->user());

        DB::transaction(function () use ($request, $record, $bypassApproval): void {
            $record = $this->visibleRecords($request->user())
                ->whereKey($record->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($bypassApproval || in_array($record->workflow_state, ['entered', 'returned'], true), 409, 'Only entered or returned records can be corrected.');
            $data = $request->validated();
            $status = AttendanceStatusOption::query()
                ->whereKey($data['status_option_id'])
                ->firstOrFail();
            abort_unless($status->is_active || $status->id === $record->status_option_id, 422, 'Choose an active attendance status.');

            $this->appendVersion($record, 'corrected', $request->user()->id, $data['correction_reason']);
            $record->update([
                'status_option_id' => $status->id,
                'check_in' => $data['check_in'] ?? null,
                'check_out' => $data['check_out'] ?? null,
                'note' => $data['note'] ?? null,
                'workflow_state' => $bypassApproval ? 'reviewed' : 'entered',
                'submitted_at' => $bypassApproval ? ($record->submitted_at ?? now()) : null,
                'reviewed_by' => $bypassApproval ? $request->user()->id : $record->reviewed_by,
                'reviewed_at' => $bypassApproval ? now() : $record->reviewed_at,
            ]);
            $this->recordAudit($request, 'attendance.corrected', $record, [
                'status_option_id' => $status->id,
                'reason_recorded' => true,
            ]);
        });

        $redirect = $this->safeRedirectUrl($request->input('redirect_to')) ?? route('attendance.show', $record);

        return redirect()->to($redirect)
            ->with('status', 'Correction saved. The record is ready for submission.')
            ->with('toast', Toast::success('Adjustment saved', 'Correction recorded in encrypted version history.'));
    }

    public function submit(Request $request, AttendanceRecord $record): RedirectResponse
    {
        abort_unless($request->user()->can('attendance.submit'), 403);
        DB::transaction(function () use ($request, $record): void {
            $record = $this->visibleRecords($request->user())->whereKey($record->id)->lockForUpdate()->firstOrFail();
            abort_unless($record->workflow_state === 'entered', 409, 'Only entered records can be submitted.');
            $this->appendVersion($record, 'submitted', $request->user()->id);
            $record->update([
                'workflow_state' => 'submitted',
                'submitted_at' => now(),
            ]);
            $this->recordAudit($request, 'attendance.submitted', $record);
        });

        return redirect()->route('attendance.show', $record)->with('status', 'Attendance submitted for review.');
    }

    public function review(ReviewAttendanceRecordRequest $request, AttendanceRecord $record): RedirectResponse
    {
        DB::transaction(function () use ($request, $record): void {
            $record = $this->visibleRecords($request->user())->whereKey($record->id)->lockForUpdate()->firstOrFail();
            abort_unless($record->workflow_state === 'submitted', 409, 'Only submitted records can be reviewed.');
            $data = $request->validated();
            $this->appendVersion($record, $data['decision'], $request->user()->id, $data['reason'] ?? null);
            $record->update([
                'workflow_state' => $data['decision'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
            $this->recordAudit($request, 'attendance.'.$data['decision'], $record, [
                'reason_recorded' => isset($data['reason']),
            ]);
        });

        return redirect()->route('attendance.show', $record)->with('status', 'Attendance review recorded.');
    }

    public function reopen(ReopenAttendanceRecordRequest $request, AttendanceRecord $record): RedirectResponse
    {
        DB::transaction(function () use ($request, $record): void {
            $record = $this->visibleRecords($request->user())->whereKey($record->id)->lockForUpdate()->firstOrFail();
            abort_unless($record->workflow_state === 'reviewed', 409, 'Only reviewed records can be reopened.');
            $data = $request->validated();
            $this->appendVersion($record, 'reopened', $request->user()->id, $data['reason']);
            $record->update(['workflow_state' => 'returned']);
            $this->recordAudit($request, 'attendance.reopened', $record, ['reason_recorded' => true]);
        });

        return redirect()->route('attendance.show', $record)->with('status', 'Reviewed record reopened for correction.');
    }

    public function monthly(Request $request, AttendancePayrollCalculator $calculator): View
    {
        $filters = $this->validateReportFilters($request);
        [$month, $start, $end, $usingCustomRange] = $this->resolvePeriod($filters);

        $baseQuery = $this->periodQuery($request->user(), $filters, $start, $end);
        $filteredQuery = $this->applyRecordFilters(clone $baseQuery, $filters);

        $summary = (clone $baseQuery)
            ->join('attendance_status_options', 'attendance_status_options.id', '=', 'attendance_records.status_option_id')
            ->select('attendance_status_options.code', 'attendance_status_options.label', DB::raw('COUNT(*) as record_count'))
            ->groupBy('attendance_status_options.code', 'attendance_status_options.label')
            ->orderByDesc('record_count')
            ->orderBy('attendance_status_options.label')
            ->get();

        $workflowCounts = (clone $baseQuery)
            ->selectRaw('workflow_state, COUNT(*) as total')
            ->groupBy('workflow_state')
            ->pluck('total', 'workflow_state');

        $totalRecords = (int) $summary->sum('record_count');
        $presentCount = (int) $summary->filter(fn ($s) => strtolower($s->code) === 'present')->sum('record_count');
        $lateCount = (int) $summary->filter(fn ($s) => str_contains(strtolower($s->code), 'late'))->sum('record_count');
        $leaveCount = (int) $summary->filter(fn ($s) => str_contains(strtolower($s->code), 'leave'))->sum('record_count');
        $absentCount = (int) $summary->filter(fn ($s) => str_contains(strtolower($s->code), 'absent') || str_contains(strtolower($s->code), 'off'))->sum('record_count');
        $attendedCount = $presentCount + $lateCount;

        $analytics = [
            'total_records' => $totalRecords,
            'present_count' => $presentCount,
            'late_count' => $lateCount,
            'leave_count' => $leaveCount,
            'absent_count' => $absentCount,
            'reviewed_count' => (int) ($workflowCounts['reviewed'] ?? 0),
            'pending_review_count' => (int) (($workflowCounts['entered'] ?? 0) + ($workflowCounts['submitted'] ?? 0) + ($workflowCounts['returned'] ?? 0)),
            'attendance_rate' => $totalRecords > 0 ? round(($attendedCount / $totalRecords) * 100, 1) : 0.0,
            'punctuality_rate' => $attendedCount > 0 ? round(($presentCount / $attendedCount) * 100, 1) : 0.0,
        ];

        $branchBreakdown = (clone $baseQuery)
            ->join('employees', 'employees.id', '=', 'attendance_records.employee_id')
            ->join('branches', 'branches.id', '=', 'employees.branch_id')
            ->join('attendance_status_options', 'attendance_status_options.id', '=', 'attendance_records.status_option_id')
            ->selectRaw('branches.id as branch_id, branches.name as branch_name, COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) = 'present' THEN 1 ELSE 0 END) as present_count")
            ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) LIKE '%late%' THEN 1 ELSE 0 END) as late_count")
            ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) LIKE '%leave%' THEN 1 ELSE 0 END) as leave_count")
            ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) LIKE '%absent%' OR LOWER(attendance_status_options.code) LIKE '%off%' THEN 1 ELSE 0 END) as absent_count")
            ->groupBy('branches.id', 'branches.name')
            ->orderBy('branches.name')
            ->get();

        $dailyTrend = (clone $baseQuery)
            ->join('attendance_status_options', 'attendance_status_options.id', '=', 'attendance_records.status_option_id')
            ->selectRaw('work_date, COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) = 'present' THEN 1 ELSE 0 END) as present_count")
            ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) LIKE '%late%' THEN 1 ELSE 0 END) as late_count")
            ->groupBy('work_date')
            ->orderBy('work_date')
            ->limit(31)
            ->get();

        $employees = $this->reportEmployees($request->user(), $filters, $start, $end)
            ->paginate(25, ['*'], 'employees_page')
            ->withQueryString();
        $outcomes = $this->employeeOutcomes($employees->getCollection(), $start, $end, $calculator);

        $branchIds = $request->user()->visibleBranchIds();

        return view('attendance.monthly', [
            'month' => $month,
            'start' => $start,
            'end' => $end,
            'usingCustomRange' => $usingCustomRange,
            'summary' => $summary,
            'analytics' => $analytics,
            'branchBreakdown' => $branchBreakdown,
            'dailyTrend' => $dailyTrend,
            'employees' => $employees,
            'outcomes' => $outcomes,
            'records' => $filteredQuery
                ->with(['employee:id,employee_code,full_name,branch_id,department_id', 'employee.branch:id,name', 'employee.department:id,name', 'shift:id,code,name', 'statusOption:id,code,label'])
                ->orderByDesc('work_date')
                ->orderBy('employee_id')
                ->paginate(25)
                ->withQueryString(),
            'branches' => Branch::query()->whereIn('id', $branchIds)->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::query()->orderBy('name')->get(),
            'shifts' => Shift::query()->forBranches($branchIds)->where('is_active', true)->with('branch:id,name')->orderBy('name')->get(),
            'statusOptions' => AttendanceStatusOption::query()->where('is_active', true)->orderBy('label')->get(),
            'filters' => $filters,
        ]);
    }

    /**
     * In-tab Employee Attendance Card drawer: ongoing month & past 6 months
     * stats aggregated from attendance_records, plus daily records for the
     * selected period with manual adjustment shortcuts.
     */
    public function employeeCard(Request $request, Employee $employee, AttendancePayrollCalculator $calculator): View
    {
        abort_unless($request->user()->can('attendance.view'), 403);
        $employee = Employee::query()
            ->visibleTo($request->user())
            ->with(['branch:id,name', 'department:id,name', 'designation:id,name'])
            ->findOrFail($employee->id);

        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        [$month, $start, $end] = $this->resolvePeriod($filters);

        $policy = BranchPayrollPolicy::forBranch($employee->branch_id);
        $outcome = $calculator->attendanceOutcome($employee, $start, $end, $policy);

        // Past 6 months aggregated directly from attendance_records (no redundant summary tables).
        $historyStart = $end->startOfMonth()->subMonths(5);
        $historyRecords = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $historyStart->toDateString())
            ->whereDate('work_date', '<=', $end->endOfMonth()->toDateString())
            ->with('statusOption:id,code,label')
            ->get(['id', 'work_date', 'status_option_id', 'workflow_state']);

        $monthlyHistory = [];
        for ($i = 0; $i < 6; $i++) {
            $cursor = $end->startOfMonth()->subMonths($i);
            $key = $cursor->format('Y-m');
            $monthRows = $historyRecords->filter(fn ($r) => $r->work_date->format('Y-m') === $key);
            $present = $monthRows->filter(fn ($r) => strtolower((string) $r->statusOption?->code) === 'present')->count();
            $late = $monthRows->filter(fn ($r) => str_contains(strtolower((string) $r->statusOption?->code), 'late'))->count();
            $leave = $monthRows->filter(fn ($r) => str_contains(strtolower((string) $r->statusOption?->code), 'leave'))->count();
            $absent = $monthRows->filter(fn ($r) => str_contains(strtolower((string) $r->statusOption?->code), 'absent') || str_contains(strtolower((string) $r->statusOption?->code), 'off'))->count();
            $total = $monthRows->count();
            $monthlyHistory[] = [
                'month' => $key,
                'label' => $cursor->format('M Y'),
                'is_current' => $key === now()->format('Y-m'),
                'total' => $total,
                'present' => $present,
                'late' => $late,
                'leave' => $leave,
                'absent' => $absent,
                'rate' => $total > 0 ? round((($present + $late) / $total) * 100, 1) : 0.0,
            ];
        }

        $periodRecords = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $end->toDateString())
            ->with(['shift:id,code,name', 'statusOption:id,code,label'])
            ->orderByDesc('work_date')
            ->get();

        $branchStatuses = AttendanceStatusOption::query()
            ->where('is_active', true)
            ->orderBy('label')
            ->get();

        return view('attendance.partials.employee-card', [
            'employee' => $employee,
            'month' => $month,
            'start' => $start,
            'end' => $end,
            'outcome' => $outcome,
            'policy' => $policy,
            'monthlyHistory' => $monthlyHistory,
            'periodRecords' => $periodRecords,
            'branchStatuses' => $branchStatuses,
            'canUpdate' => $request->user()->can('attendance.update'),
        ]);
    }

    public function exportMonthly(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can('attendance.export'), 403);
        $filters = $this->validateReportFilters($request);
        [$month, $start, $end] = $this->resolvePeriod($filters);
        $query = $this->applyRecordFilters($this->periodQuery($request->user(), $filters, $start, $end), $filters)
            ->with(['employee:id,employee_code,full_name,branch_id,department_id', 'employee.branch:id,name', 'employee.department:id,name', 'shift:id,code,name', 'statusOption:id,code,label']);
        $count = (clone $query)->count();
        $this->recordExportAudit($request, 'attendance.exported', $count, $month, $filters);

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Unable to open the attendance export stream.');
            }

            $fields = ['employee_code', 'employee_name', 'branch', 'department', 'shift', 'work_date', 'status_code', 'status_label', 'check_in', 'check_out', 'workflow_state'];
            if (fputcsv($output, $fields, ',', '"', '') === false) {
                throw new \RuntimeException('Unable to write the attendance export header.');
            }
            $query->chunkById(500, function ($records) use ($output): void {
                foreach ($records as $record) {
                    $row = [
                        $record->employee->employee_code,
                        $record->employee->full_name,
                        $record->employee->branch->name,
                        $record->employee->department?->name ?? '',
                        $record->shift->name,
                        $record->work_date->format('Y-m-d'),
                        $record->statusOption->code,
                        $record->statusOption->label,
                        $record->check_in ? substr($record->check_in, 0, 5) : '',
                        $record->check_out ? substr($record->check_out, 0, 5) : '',
                        $record->workflow_state,
                    ];
                    if (fputcsv($output, array_map(fn (string $cell): string => $this->safeCsvCell($cell), $row), ',', '"', '') === false) {
                        throw new \RuntimeException('Unable to write an attendance export row.');
                    }
                }
            });
            fclose($output);
        }, "attendance-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function printDaily(Request $request): View
    {
        abort_unless($request->user()->can('attendance.print'), 403);
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'shift_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'workflow_state' => ['nullable', Rule::in(self::WORKFLOW_STATES)],
            'status_code' => ['nullable', 'string', 'max:50'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'record_ids' => ['nullable', 'array', 'max:500'],
            'record_ids.*' => ['integer'],
        ]);
        $date = $filters['date'] ?? today()->format('Y-m-d');
        $sort = $filters['sort'] ?? 'shift';
        $this->authorizeSelectedBranch($request->user(), $filters['branch_id'] ?? null);
        $this->authorizeSelectedShift($request->user(), $filters['shift_id'] ?? null);
        $this->authorizeSelectedDepartment($request->user(), $filters['department_id'] ?? null);

        $recordIds = array_values(array_unique(array_map('intval', $filters['record_ids'] ?? [])));
        $query = $this->applyRecordFilters($this->dayRecords($request->user(), $filters, $date), $filters)
            ->when($recordIds !== [], fn (Builder $q) => $q->whereIn('id', $recordIds));

        $totalMatching = (clone $query)->count();
        $records = $this->sortRecords($query, $sort)
            ->with([
                'employee:id,employee_code,full_name,branch_id,department_id',
                'employee.branch:id,name',
                'employee.department:id,name',
                'shift:id,code,name',
                'statusOption:id,code,label',
            ])
            ->limit(500)
            ->get();

        $totalMinutes = (int) $records->sum(fn (AttendanceRecord $r) => $r->workedMinutes() ?? 0);
        $presentCount = $records->filter(fn ($r) => strtolower($r->statusOption->code) === 'present' || strtolower($r->statusOption->label) === 'present')->count();
        $lateCount = $records->filter(fn ($r) => str_contains(strtolower($r->statusOption->code.' '.$r->statusOption->label), 'late'))->count();
        $this->recordExportAudit($request, 'attendance.daily_printed', $records->count(), $date, $filters);

        return view('attendance.print-daily', [
            'date' => $date,
            'records' => $records,
            'truncated' => $totalMatching > 500,
            'totalMatching' => $totalMatching,
            'kpis' => [
                'total' => $records->count(),
                'present' => $presentCount,
                'late' => $lateCount,
                'worked_label' => sprintf('%dh %02dm', intdiv($totalMinutes, 60), $totalMinutes % 60),
            ],
            'appliedFilters' => array_filter([
                'Date' => CarbonImmutable::parse($date)->format('j M Y'),
                'Branch' => ! empty($filters['branch_id']) ? Branch::find($filters['branch_id'])?->name : null,
                'Department' => ! empty($filters['department_id']) ? Department::find($filters['department_id'])?->name : null,
                'Shift' => ! empty($filters['shift_id']) ? Shift::find($filters['shift_id'])?->name : null,
                'Status' => ! empty($filters['status_code']) ? ucfirst($filters['status_code']) : null,
                'State' => ! empty($filters['workflow_state']) ? ucfirst($filters['workflow_state']) : null,
                'Search' => ! empty($filters['search']) ? $filters['search'] : null,
                'Selected' => $recordIds !== [] ? count($recordIds).' row(s)' : null,
            ]),
            'backUrl' => route('attendance.index', array_filter(array_intersect_key($filters, array_flip(['date', 'branch_id', 'department_id', 'shift_id', 'search', 'workflow_state', 'status_code', 'sort'])))),
        ]);
    }

    public function printMonthly(Request $request, AttendancePayrollCalculator $calculator): View
    {
        abort_unless($request->user()->can('attendance.print'), 403);
        $filters = $this->validateReportFilters($request);
        $employeeIds = array_values(array_unique(array_map('intval', $request->validate([
            'employee_ids' => ['nullable', 'array', 'max:500'],
            'employee_ids.*' => ['integer'],
        ])['employee_ids'] ?? [])));

        [$month, $start, $end] = $this->resolvePeriod($filters);
        $query = $this->applyRecordFilters($this->periodQuery($request->user(), $filters, $start, $end), $filters)
            ->when($employeeIds !== [], fn (Builder $q) => $q->whereIn('employee_id', $employeeIds));
        $this->recordExportAudit($request, 'attendance.printed', (clone $query)->count(), $month, $filters);

        $employees = $this->reportEmployees($request->user(), $filters, $start, $end)
            ->when($employeeIds !== [], fn (Builder $q) => $q->whereIn('employees.id', $employeeIds))
            ->limit(250)
            ->get();

        $totalMatching = (clone $query)->count();
        $records = $query
            ->with(['employee:id,employee_code,full_name,branch_id,department_id', 'employee.branch:id,name', 'employee.department:id,name', 'shift:id,name', 'statusOption:id,code,label'])
            ->orderByDesc('work_date')
            ->orderBy('employee_id')
            ->limit(500)
            ->get();

        return view('attendance.print-monthly', [
            'month' => $month,
            'start' => $start,
            'end' => $end,
            'employees' => $employees,
            'outcomes' => $this->employeeOutcomes($employees, $start, $end, $calculator),
            'records' => $records,
            'truncated' => $totalMatching > 500,
            'totalMatching' => $totalMatching,
            'appliedFilters' => array_filter([
                'Period' => $start->format('j M Y').' – '.$end->format('j M Y'),
                'Branch' => ! empty($filters['branch_id']) ? Branch::find($filters['branch_id'])?->name : null,
                'Department' => ! empty($filters['department_id']) ? Department::find($filters['department_id'])?->name : null,
                'Shift' => ! empty($filters['shift_id']) ? Shift::find($filters['shift_id'])?->name : null,
                'Search' => ! empty($filters['search']) ? $filters['search'] : null,
                'Selected' => $employeeIds !== [] ? count($employeeIds).' employee(s)' : null,
            ]),
            'backUrl' => route('attendance.reports.monthly', $request->except('employee_ids')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateReportFilters(Request $request): array
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'shift_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'workflow_state' => ['nullable', Rule::in(self::WORKFLOW_STATES)],
            'status_code' => ['nullable', 'string', 'max:50'],
        ]);
        $this->authorizeSelectedBranch($request->user(), $filters['branch_id'] ?? null);
        $this->authorizeSelectedDepartment($request->user(), $filters['department_id'] ?? null);
        $this->authorizeSelectedShift($request->user(), $filters['shift_id'] ?? null);

        return $filters;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable, 3: bool}
     */
    private function resolvePeriod(array $filters): array
    {
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;
        if ($dateFrom || $dateTo) {
            $start = CarbonImmutable::parse($dateFrom ?? $dateTo)->startOfDay();
            $end = CarbonImmutable::parse($dateTo ?? $dateFrom)->startOfDay();

            return [$start->format('Y-m'), $start, $end, true];
        }
        $month = $filters['month'] ?? now()->format('Y-m');
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();

        return [$month, $start, $start->endOfMonth(), false];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function periodQuery(User $user, array $filters, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return $this->visibleRecords($user)
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $end->toDateString())
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('branch_id', $id)))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('department_id', $id)))
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int $id) => $query->where('employee_id', $id))
            ->when($filters['shift_id'] ?? null, fn (Builder $query, int $id) => $query->where('shift_id', $id))
            ->when($search !== '', fn (Builder $query) => $query->whereHas('employee', fn (Builder $employee) => $this->applyEmployeeSearch($employee, $search)));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyRecordFilters(Builder $query, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return $query
            ->when($filters['workflow_state'] ?? null, fn (Builder $q, string $state) => $q->where('workflow_state', $state))
            ->when($filters['status_code'] ?? null, fn (Builder $q, string $code) => $q->whereHas('statusOption', fn (Builder $s) => $s->whereRaw('LOWER(code) = ?', [strtolower($code)])))
            ->when($search !== '', fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $this->applyEmployeeSearch($e, $search)));
    }

    private function sortRecords(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            'name' => $query->orderBy(Employee::select('full_name')->whereColumn('employees.id', 'attendance_records.employee_id')),
            'code' => $query->orderBy(Employee::select('employee_code')->whereColumn('employees.id', 'attendance_records.employee_id')),
            'status' => $query->orderBy(AttendanceStatusOption::select('label')->whereColumn('attendance_status_options.id', 'attendance_records.status_option_id')),
            'workflow' => $query->orderBy('workflow_state')->orderBy('employee_id'),
            'check_in_asc' => $query->orderByRaw('CASE WHEN check_in IS NULL THEN 1 ELSE 0 END, check_in ASC')->orderBy('employee_id'),
            'check_in_desc' => $query->orderByRaw('CASE WHEN check_in IS NULL THEN 1 ELSE 0 END, check_in DESC')->orderBy('employee_id'),
            'check_out_asc' => $query->orderByRaw('CASE WHEN check_out IS NULL THEN 1 ELSE 0 END, check_out ASC')->orderBy('employee_id'),
            'check_out_desc' => $query->orderByRaw('CASE WHEN check_out IS NULL THEN 1 ELSE 0 END, check_out DESC')->orderBy('employee_id'),
            'recent' => $query->orderByDesc('updated_at')->orderByDesc('id'),
            default => $query->orderBy('shift_id')->orderBy('employee_id'),
        };
    }

    private function applyEmployeeSearch(Builder $query, string $search): Builder
    {
        $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return $query->where(fn (Builder $inner) => $inner
            ->where('full_name', 'like', $term)
            ->orWhere('employee_code', 'like', $term));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function reportEmployees(User $user, array $filters, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return Employee::query()
            ->visibleTo($user)
            ->with(['branch:id,name', 'department:id,name'])
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $id) => $query->where('employees.branch_id', $id))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->where('employees.department_id', $id))
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int $id) => $query->where('employees.id', $id))
            ->when($search !== '', fn (Builder $query) => $this->applyEmployeeSearch($query, $search))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $active) => $active
                    ->where('employees.status', 'active')
                    ->whereNull('employees.archived_at')
                    ->where(fn (Builder $joined) => $joined->whereNull('employees.joining_date')->orWhereDate('employees.joining_date', '<=', $end->toDateString())))
                ->orWhereHas('attendanceRecords', fn (Builder $records) => $records
                    ->whereDate('work_date', '>=', $start->toDateString())
                    ->whereDate('work_date', '<=', $end->toDateString())))
            ->orderBy('employees.employee_code');
    }

    /**
     * @param  iterable<Employee>  $employees
     * @return array<int, array<string, mixed>>
     */
    private function employeeOutcomes(iterable $employees, CarbonImmutable $start, CarbonImmutable $end, AttendancePayrollCalculator $calculator): array
    {
        $policies = [];
        $outcomes = [];
        foreach ($employees as $employee) {
            $policy = $policies[$employee->branch_id] ??= BranchPayrollPolicy::forBranch($employee->branch_id);
            $outcome = $calculator->attendanceOutcome($employee, $start, $end, $policy);
            $allowed = (float) $policy->allowed_off_days_per_month;
            $lateDays = $policy->late_deduction_enabled && $policy->lates_per_deducted_day > 0
                ? intdiv($outcome['late_count'], (int) $policy->lates_per_deducted_day)
                : 0;
            $outcomes[$employee->id] = [
                ...$outcome,
                'allowed_off_days' => $allowed,
                'extra_off_days' => max(0, $outcome['off_days'] - $allowed),
                'late_deducted_days' => $lateDays,
                'late_deduction_enabled' => (bool) $policy->late_deduction_enabled,
            ];
        }

        return $outcomes;
    }

    private function safeRedirectUrl(?string $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }
        $parsed = parse_url($url);
        if ($parsed === false) {
            return null;
        }
        if (isset($parsed['host']) && $parsed['host'] !== request()->getHost()) {
            return null;
        }

        return $url;
    }

    private function visibleRecords(User $user): Builder
    {
        return AttendanceRecord::query()->whereHas('employee', fn (Builder $query) => $query->visibleTo($user));
    }

    private function bypassesApproval(User $user): bool
    {
        return $user->hasRole('super-admin');
    }

    private function findVisibleRecord(User $user, int $recordId): AttendanceRecord
    {
        return $this->visibleRecords($user)->findOrFail($recordId);
    }

    private function ensureApplicableShift(Employee $employee, Shift $shift, string $workDate): void
    {
        abort_unless(
            $employee->status === 'active'
                && $employee->archived_at === null
                && $shift->is_active
                && ($shift->branch_id === null || $shift->branch_id === $employee->branch_id)
                && ($shift->department_id === null || $shift->department_id === $employee->department_id)
                && EmployeeShiftAssignment::query()
                    ->where('employee_id', $employee->id)
                    ->where('shift_id', $shift->id)
                    ->whereDate('effective_from', '<=', $workDate)
                    ->where(fn (Builder $query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $workDate))
                    ->whereNull('cancelled_at')
                    ->lockForUpdate()
                    ->exists(),
            422,
            'The employee must have an active assignment to this shift on the selected work date.',
        );
    }

    private function authorizeSelectedBranch(User $user, mixed $branchId): void
    {
        if ($branchId !== null) {
            abort_unless(in_array((int) $branchId, $user->visibleBranchIds(), true), 404);
        }
    }

    private function authorizeSelectedDepartment(User $user, mixed $departmentId): void
    {
        if ($departmentId === null) {
            return;
        }
        $department = Department::query()->findOrFail($departmentId);
        $this->authorizeSelectedBranch($user, $department->branch_id);
    }

    private function authorizeSelectedShift(User $user, mixed $shiftId): void
    {
        if ($shiftId === null) {
            return;
        }
        $shift = Shift::query()->findOrFail($shiftId);
        $this->authorizeSelectedBranch($user, $shift->branch_id);
    }

    private function appendVersion(
        AttendanceRecord $record,
        string $action,
        int $actorId,
        ?string $reason = null,
    ): void {
        $snapshot = [
            'employee_id' => $record->employee_id,
            'shift_id' => $record->shift_id,
            'work_date' => $record->work_date->format('Y-m-d'),
            'status_option_id' => $record->status_option_id,
            'check_in' => $record->check_in,
            'check_out' => $record->check_out,
            'note' => $record->note,
            'workflow_state' => $record->workflow_state,
            'submitted_at' => $record->submitted_at?->toIso8601String(),
            'reviewed_by' => $record->reviewed_by,
            'reviewed_at' => $record->reviewed_at?->toIso8601String(),
        ];
        if ($reason !== null) {
            $snapshot['reason'] = $reason;
        }

        $versionNumber = (int) $record->versions()->max('version_number') + 1;
        AttendanceRecordVersion::query()->create([
            'attendance_record_id' => $record->id,
            'version_number' => $versionNumber,
            'action' => $action,
            'snapshot' => $snapshot,
            'actor_id' => $actorId,
            'created_at' => now(),
        ]);
    }

    private function recordAudit(
        Request $request,
        string $event,
        AttendanceRecord $record,
        array $properties = [],
    ): void {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => AttendanceRecord::class,
            'subject_id' => $record->id,
            'properties' => $properties,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function recordExportAudit(Request $request, string $event, int $count, string $month, array $filters): void
    {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => User::class,
            'subject_id' => $request->user()->id,
            'properties' => [
                'row_count' => $count,
                'month' => $month,
                'filters' => array_intersect_key($filters, array_flip(['branch_id', 'department_id', 'employee_id', 'shift_id'])),
            ],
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
