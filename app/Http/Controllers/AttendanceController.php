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
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'shift_id' => ['nullable', 'integer'],
        ]);
        $date = $filters['date'] ?? today()->format('Y-m-d');
        $branchIds = $this->visibleBranchIds($request->user());
        $this->authorizeSelectedBranch($request->user(), $filters['branch_id'] ?? null);
        $this->authorizeSelectedShift($request->user(), $filters['shift_id'] ?? null);
        $this->authorizeSelectedDepartment($request->user(), $filters['department_id'] ?? null);

        $dayRecords = $this->dayRecords($request->user(), $filters, $date);
        $stateCounts = (clone $dayRecords)->selectRaw('workflow_state, COUNT(*) as total')->groupBy('workflow_state')->pluck('total', 'workflow_state');
        $recordQuery = $dayRecords
            ->with(['employee:id,employee_code,full_name,branch_id,department_id', 'employee.branch:id,name', 'shift:id,code,name', 'statusOption:id,branch_id,code,label', 'reviewedBy:id,name'])
            ->orderBy('shift_id')
            ->orderBy('employee_id')
            ->paginate(25)
            ->withQueryString();

        $weekday = CarbonImmutable::parse($date)->dayOfWeekIso;
        $unmarkedAssignments = EmployeeShiftAssignment::query()
            ->whereNull('cancelled_at')
            ->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date))
            ->whereHas('employee', function (Builder $query) use ($request, $filters): void {
                $query->visibleTo($request->user())
                    ->where('status', 'active')
                    ->whereNull('archived_at')
                    ->when($filters['branch_id'] ?? null, fn (Builder $builder, int $id) => $builder->where('branch_id', $id))
                    ->when($filters['department_id'] ?? null, fn (Builder $builder, int $id) => $builder->where('department_id', $id))
                    ->when($filters['employee_id'] ?? null, fn (Builder $builder, int $id) => $builder->whereKey($id));
            })
            ->whereHas('shift', function (Builder $query) use ($branchIds, $filters, $weekday): void {
                $query->whereIn('branch_id', $branchIds)
                    ->where('is_active', true)
                    ->whereJsonContains('scheduled_weekdays', $weekday)
                    ->when($filters['branch_id'] ?? null, fn (Builder $builder, int $id) => $builder->where('branch_id', $id))
                    ->when($filters['shift_id'] ?? null, fn (Builder $builder, int $id) => $builder->whereKey($id));
            })
            ->with([
                'employee:id,employee_code,full_name,branch_id,department_id',
                'employee.attendanceRecords' => fn ($query) => $query->whereDate('work_date', $date),
                'shift:id,code,name,branch_id',
            ])
            ->orderBy('employee_id')
            ->paginate(25, ['*'], 'unmarked')
            ->withQueryString();

        return view('attendance.index', [
            'date' => $date,
            'filters' => $filters,
            'records' => $recordQuery,
            'unmarkedAssignments' => $unmarkedAssignments,
            'branches' => Branch::query()->whereIn('id', $branchIds)->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::query()->whereIn('branch_id', $branchIds)->where('is_active', true)->with('branch:id,name')->orderBy('name')->get(),
            'shifts' => Shift::query()->whereIn('branch_id', $branchIds)->where('is_active', true)->with('branch:id,name')->orderBy('name')->get(),
            'statusOptions' => AttendanceStatusOption::query()->whereIn('branch_id', $branchIds)->where('is_active', true)->orderBy('label')->get(),
            'canCreate' => $request->user()->can('attendance.create'),
            'enteredCount' => (int) ($stateCounts['entered'] ?? 0),
            'submittedCount' => (int) ($stateCounts['submitted'] ?? 0),
        ]);
    }

    /**
     * Submits every entered record, or marks every submitted record reviewed,
     * for one work date within the filters shown on the daily screen. Each
     * record gets its own version entry and audit event, as when done singly.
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
        ]);
        $this->authorizeSelectedBranch($request->user(), $filters['branch_id'] ?? null);
        $this->authorizeSelectedShift($request->user(), $filters['shift_id'] ?? null);
        $this->authorizeSelectedDepartment($request->user(), $filters['department_id'] ?? null);
        [$from, $to, $event] = $action === 'submit' ? ['entered', 'submitted', 'attendance.submitted'] : ['submitted', 'reviewed', 'attendance.reviewed'];

        $count = DB::transaction(function () use ($request, $filters, $from, $to, $event): int {
            $records = $this->dayRecords($request->user(), $filters, $filters['date'])
                ->where('workflow_state', $from)->lockForUpdate()->get();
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

        return redirect()->route('attendance.index', array_filter($filters, fn ($value) => $value !== null))->with('status', $message);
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
            ->whereIn('branch_id', $this->visibleBranchIds($request->user()))
            ->where('is_active', true)
            ->findOrFail($data['shift_id']);
        $this->ensureApplicableShift($employee, $shift, $data['work_date']);
        $status = AttendanceStatusOption::query()
            ->where('branch_id', $employee->branch_id)
            ->where('is_active', true)
            ->findOrFail($data['status_option_id']);

        DB::transaction(function () use ($request, $data, $employee, $shift, $status): void {
            $employee = Employee::query()
                ->visibleTo($request->user())
                ->whereKey($employee->id)
                ->lockForUpdate()
                ->firstOrFail();
            $shift = Shift::query()
                ->whereIn('branch_id', $this->visibleBranchIds($request->user()))
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail($shift->id);
            $status = AttendanceStatusOption::query()
                ->where('branch_id', $employee->branch_id)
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
                'workflow_state' => 'entered',
                'entered_by' => $request->user()->id,
            ]);
            $this->appendVersion($record, 'created', $request->user()->id);
            $this->recordAudit($request, 'attendance.created', $record, [
                'shift_id' => $shift->id,
                'status_option_id' => $status->id,
                'work_date' => $data['work_date'],
            ]);
        });

        return redirect()->route('attendance.index', ['date' => $data['work_date']])
            ->with('status', 'Manual attendance record entered.');
    }

    /**
     * Mark several unmarked roster rows as present in one go, using each
     * branch's "present" status. Rows that already have a record, are not
     * assigned to the shift, or whose branch has no "present" status are skipped.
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

        foreach (array_unique($data['entries']) as $entry) {
            [$employeeId, $shiftId] = array_map('intval', explode(':', $entry));
            $saved = DB::transaction(function () use ($request, $data, $employeeId, $shiftId): bool {
                $employee = Employee::query()->visibleTo($request->user())->whereKey($employeeId)
                    ->where('status', 'active')->whereNull('archived_at')->lockForUpdate()->first();
                $shift = Shift::query()->whereIn('branch_id', $this->visibleBranchIds($request->user()))
                    ->where('is_active', true)->lockForUpdate()->find($shiftId);
                if (! $employee || ! $shift) {
                    return false;
                }
                $status = AttendanceStatusOption::query()->where('branch_id', $employee->branch_id)
                    ->where('is_active', true)->whereRaw('LOWER(code) = ?', ['present'])->first();
                $assigned = $shift->branch_id === $employee->branch_id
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
                    'workflow_state' => 'entered',
                    'entered_by' => $request->user()->id,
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

        return redirect()->route('attendance.index', ['date' => $data['work_date']])->with('status', $message);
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
            ->where('branch_id', $record->employee->branch_id)
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereKey($record->status_option_id))
            ->orderBy('label')
            ->get();

        return view('attendance.show', [
            'record' => $record,
            'statuses' => $statuses,
            'canUpdate' => $request->user()->can('attendance.update')
                && in_array($record->workflow_state, ['entered', 'returned'], true),
            'canSubmit' => $request->user()->can('attendance.submit') && $record->workflow_state === 'entered',
            'canReview' => $request->user()->can('attendance.review')
                && in_array($record->workflow_state, ['submitted', 'reviewed'], true),
        ]);
    }

    public function update(UpdateAttendanceRecordRequest $request, AttendanceRecord $record): RedirectResponse
    {
        DB::transaction(function () use ($request, $record): void {
            $record = $this->visibleRecords($request->user())
                ->whereKey($record->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(in_array($record->workflow_state, ['entered', 'returned'], true), 409, 'Only entered or returned records can be corrected.');
            $data = $request->validated();
            $employee = $record->employee()->firstOrFail();
            $status = AttendanceStatusOption::query()
                ->where('branch_id', $employee->branch_id)
                ->whereKey($data['status_option_id'])
                ->firstOrFail();
            abort_unless($status->is_active || $status->id === $record->status_option_id, 422, 'Choose an active attendance status.');

            $this->appendVersion($record, 'corrected', $request->user()->id, $data['correction_reason']);
            $record->update([
                'status_option_id' => $status->id,
                'check_in' => $data['check_in'] ?? null,
                'check_out' => $data['check_out'] ?? null,
                'note' => $data['note'] ?? null,
                'workflow_state' => 'entered',
                'submitted_at' => null,
            ]);
            $this->recordAudit($request, 'attendance.corrected', $record, [
                'status_option_id' => $status->id,
                'reason_recorded' => true,
            ]);
        });

        return redirect()->route('attendance.show', $record)
            ->with('status', 'Correction saved. The record is ready for submission.');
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
        $month = $filters['month'] ?? now()->format('Y-m');
        $query = $this->monthlyQuery($request->user(), $filters, $month);
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01');
        $summary = (clone $query)
            ->join('attendance_status_options', 'attendance_status_options.id', '=', 'attendance_records.status_option_id')
            ->select('attendance_status_options.code', 'attendance_status_options.label', DB::raw('COUNT(*) as record_count'))
            ->groupBy('attendance_status_options.code', 'attendance_status_options.label')
            ->orderBy('attendance_status_options.label')
            ->get();

        $employees = $this->reportEmployees($request->user(), $filters, $month)
            ->paginate(25, ['*'], 'employees_page')
            ->withQueryString();
        $outcomes = $this->employeeOutcomes($employees->getCollection(), $month, $calculator);

        return view('attendance.monthly', [
            'month' => $month,
            'summary' => $summary,
            'employees' => $employees,
            'outcomes' => $outcomes,
            'records' => $query->with(['employee:id,employee_code,full_name,branch_id,department_id', 'employee.branch:id,name', 'employee.department:id,name', 'shift:id,code,name', 'statusOption:id,code,label'])
                ->orderBy('work_date')
                ->orderBy('employee_id')
                ->paginate(50)
                ->withQueryString(),
            'branches' => Branch::query()->whereIn('id', $this->visibleBranchIds($request->user()))->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::query()->whereIn('branch_id', $this->visibleBranchIds($request->user()))->with('branch:id,name')->orderBy('name')->get(),
            'filters' => $filters,
        ]);
    }

    public function exportMonthly(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can('attendance.export'), 403);
        $filters = $this->validateReportFilters($request);
        $month = $filters['month'] ?? now()->format('Y-m');
        $query = $this->monthlyQuery($request->user(), $filters, $month)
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

    public function printMonthly(Request $request, AttendancePayrollCalculator $calculator): View
    {
        abort_unless($request->user()->can('attendance.print'), 403);
        $filters = $this->validateReportFilters($request);
        $month = $filters['month'] ?? now()->format('Y-m');
        $query = $this->monthlyQuery($request->user(), $filters, $month);
        $this->recordExportAudit($request, 'attendance.printed', (clone $query)->count(), $month, $filters);

        $employees = $this->reportEmployees($request->user(), $filters, $month)->get();

        return view('attendance.print-monthly', [
            'month' => $month,
            'employees' => $employees,
            'outcomes' => $this->employeeOutcomes($employees, $month, $calculator),
            'records' => $query
                ->with(['employee:id,employee_code,full_name,branch_id,department_id', 'employee.branch:id,name', 'employee.department:id,name', 'shift:id,name', 'statusOption:id,code,label'])
                ->lazyById(500),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateReportFilters(Request $request): array
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'shift_id' => ['nullable', 'integer'],
        ]);
        $this->authorizeSelectedBranch($request->user(), $filters['branch_id'] ?? null);
        $this->authorizeSelectedDepartment($request->user(), $filters['department_id'] ?? null);
        $this->authorizeSelectedShift($request->user(), $filters['shift_id'] ?? null);

        return $filters;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function monthlyQuery(User $user, array $filters, string $month): Builder
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $end = $start->endOfMonth();

        return $this->visibleRecords($user)
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $end->toDateString())
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('branch_id', $id)))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('department_id', $id)))
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int $id) => $query->where('employee_id', $id))
            ->when($filters['shift_id'] ?? null, fn (Builder $query, int $id) => $query->where('shift_id', $id));
    }

    /**
     * Employees the monthly off-day/late summary covers: those in scope who were
     * active and had joined by the month's end, plus anyone with an attendance
     * record in the month (for example, someone offboarded mid-month).
     *
     * @param  array<string, mixed>  $filters
     */
    private function reportEmployees(User $user, array $filters, string $month): Builder
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $end = $start->endOfMonth();

        return Employee::query()
            ->visibleTo($user)
            ->with(['branch:id,name', 'department:id,name'])
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $id) => $query->where('employees.branch_id', $id))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->where('employees.department_id', $id))
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int $id) => $query->where('employees.id', $id))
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
     * Off-day and late outcome per employee, using each branch's payroll rules
     * so the report matches what payroll Calculate would deduct.
     *
     * @param  iterable<Employee>  $employees
     * @return array<int, array<string, mixed>>
     */
    private function employeeOutcomes(iterable $employees, string $month, AttendancePayrollCalculator $calculator): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $end = $start->endOfMonth();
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

    private function visibleRecords(User $user): Builder
    {
        return AttendanceRecord::query()->whereHas('employee', fn (Builder $query) => $query->visibleTo($user));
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
                && $shift->branch_id === $employee->branch_id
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
            abort_unless(in_array((int) $branchId, $this->visibleBranchIds($user), true), 404);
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
