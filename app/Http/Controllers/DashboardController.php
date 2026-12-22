<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\BranchHoliday;
use App\Models\BranchPayrollPolicy;
use App\Models\Candidate;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeLeaveRequest;
use App\Models\HiringBudget;
use App\Models\PayrollRun;
use App\Services\Payroll\AttendancePayrollCalculator;
use App\Support\PendingWork;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** Tiles drawn per branch before the strip says "and N more". */
    private const TILE_LIMIT = 120;

    public function print(Request $request, PendingWork $pendingWork, AttendancePayrollCalculator $calculator): View
    {
        $view = $this->__invoke($request, $pendingWork, $calculator);
        $data = $view->getData();
        $branchName = ! empty($data['selectedBranchId'])
            ? $data['branches']->firstWhere('id', $data['selectedBranchId'])?->name
            : 'All visible branches';

        return view('dashboard.print', [
            ...$data,
            'appliedFilters' => array_filter([
                'Branch scope' => $branchName,
                'As of' => now()->format('j M Y'),
            ]),
            'backUrl' => route('dashboard', $request->only('branch_id')),
        ]);
    }

    public function __invoke(Request $request, PendingWork $pendingWork, AttendancePayrollCalculator $calculator): View
    {
        $user = $request->user();
        $visibleBranchIds = $user->visibleBranchIds();
        $selectedBranchId = $request->filled('branch_id') ? $request->integer('branch_id') : null;
        if ($selectedBranchId !== null) {
            abort_unless(in_array($selectedBranchId, $visibleBranchIds, true), 404);
        }
        $branchIds = $selectedBranchId !== null ? [$selectedBranchId] : $visibleBranchIds;
        $branches = Branch::query()->whereIn('id', $visibleBranchIds)->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        $data = [
            'user' => $user,
            'pending' => $pendingWork->sections($user, $selectedBranchId !== null ? $branchIds : null),
            'branches' => $branches,
            'selectedBranchId' => $selectedBranchId,
        ];

        if ($user->can('employees.view')) {
            $employees = Employee::query()->visibleTo($user)->whereIn('employees.branch_id', $branchIds);
            $data['employeeCounts'] = [
                'active' => (clone $employees)->where('status', 'active')->whereNull('archived_at')->count(),
                'former' => (clone $employees)->where(fn ($query) => $query
                    ->where('status', 'inactive')->orWhereNotNull('archived_at'))->count(),
            ];
            $data['branchDistribution'] = (clone $employees)
                ->whereNull('employees.archived_at')
                ->join('branches', 'branches.id', '=', 'employees.branch_id')
                ->select('branches.name as label', DB::raw('COUNT(employees.id) as total'))
                ->groupBy('branches.id', 'branches.name')->orderBy('branches.name')->get();
            $data['departmentDistribution'] = Employee::query()
                ->visibleTo($user)
                ->whereIn('employees.branch_id', $branchIds)
                ->whereNull('employees.archived_at')
                ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
                ->leftJoin('branches as department_branches', 'department_branches.id', '=', 'departments.branch_id')
                ->selectRaw('departments.name as department_name, department_branches.name as branch_name, COUNT(employees.id) as total')
                ->groupBy('departments.id', 'departments.name', 'department_branches.name')
                ->get()
                ->map(function ($row) {
                    $row->label = $row->department_name === null ? 'Unassigned' : $row->branch_name.' · '.$row->department_name;

                    return $row;
                })
                ->sortBy('label')->values();
        }

        if ($user->can('attendance.view')) {
            $data['todayTiles'] = $this->todayTiles($user, $branchIds, $calculator);
            $data['todayAttendance'] = AttendanceRecord::query()
                ->join('employees', 'employees.id', '=', 'attendance_records.employee_id')
                ->join('attendance_status_options', 'attendance_status_options.id', '=', 'attendance_records.status_option_id')
                ->whereIn('employees.branch_id', $branchIds)
                ->whereDate('attendance_records.work_date', today())
                ->select(
                    'attendance_status_options.label as status',
                    'attendance_records.workflow_state',
                    DB::raw('COUNT(attendance_records.id) as total')
                )
                ->groupBy('attendance_status_options.label', 'attendance_records.workflow_state')
                ->orderBy('attendance_status_options.label')->orderBy('attendance_records.workflow_state')->get();

            // Month-to-date attendance analytics directly from attendance_records.
            $monthStart = today()->startOfMonth()->toDateString();
            $monthEnd = today()->endOfMonth()->toDateString();
            $monthRows = AttendanceRecord::query()
                ->join('employees', 'employees.id', '=', 'attendance_records.employee_id')
                ->join('attendance_status_options', 'attendance_status_options.id', '=', 'attendance_records.status_option_id')
                ->whereIn('employees.branch_id', $branchIds)
                ->whereDate('attendance_records.work_date', '>=', $monthStart)
                ->whereDate('attendance_records.work_date', '<=', $monthEnd)
                ->selectRaw('COUNT(attendance_records.id) as total')
                ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) = 'present' OR LOWER(attendance_status_options.label) = 'present' THEN 1 ELSE 0 END) as present_count")
                ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) LIKE '%late%' OR LOWER(attendance_status_options.label) LIKE '%late%' THEN 1 ELSE 0 END) as late_count")
                ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) LIKE '%leave%' OR LOWER(attendance_status_options.label) LIKE '%leave%' THEN 1 ELSE 0 END) as leave_count")
                ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) LIKE '%absent%' OR LOWER(attendance_status_options.code) LIKE '%off%' OR LOWER(attendance_status_options.label) LIKE '%absent%' THEN 1 ELSE 0 END) as absent_count")
                ->first();

            $mTotal = (int) ($monthRows->total ?? 0);
            $mPresent = (int) ($monthRows->present_count ?? 0);
            $mLate = (int) ($monthRows->late_count ?? 0);
            $mAttended = $mPresent + $mLate;
            $data['monthAttendance'] = [
                'total' => $mTotal,
                'present' => $mPresent,
                'late' => $mLate,
                'leave' => (int) ($monthRows->leave_count ?? 0),
                'absent' => (int) ($monthRows->absent_count ?? 0),
                'attendance_rate' => $mTotal > 0 ? round(($mAttended / $mTotal) * 100, 1) : 0.0,
                'punctuality_rate' => $mAttended > 0 ? round(($mPresent / $mAttended) * 100, 1) : 0.0,
            ];

            // Last 7 days trend from attendance_records.
            $trendStart = today()->subDays(6);
            $trendRows = AttendanceRecord::query()
                ->join('employees', 'employees.id', '=', 'attendance_records.employee_id')
                ->join('attendance_status_options', 'attendance_status_options.id', '=', 'attendance_records.status_option_id')
                ->whereIn('employees.branch_id', $branchIds)
                ->whereDate('attendance_records.work_date', '>=', $trendStart->toDateString())
                ->whereDate('attendance_records.work_date', '<=', today()->toDateString())
                ->selectRaw('attendance_records.work_date as day')
                ->selectRaw('COUNT(attendance_records.id) as total')
                ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) = 'present' OR LOWER(attendance_status_options.label) = 'present' THEN 1 ELSE 0 END) as present_count")
                ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) LIKE '%late%' OR LOWER(attendance_status_options.label) LIKE '%late%' THEN 1 ELSE 0 END) as late_count")
                ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) LIKE '%leave%' OR LOWER(attendance_status_options.label) LIKE '%leave%' THEN 1 ELSE 0 END) as leave_count")
                ->selectRaw("SUM(CASE WHEN LOWER(attendance_status_options.code) LIKE '%absent%' OR LOWER(attendance_status_options.code) LIKE '%off%' OR LOWER(attendance_status_options.label) LIKE '%absent%' THEN 1 ELSE 0 END) as absent_count")
                ->groupBy('attendance_records.work_date')
                ->get()
                ->keyBy(fn ($r) => CarbonImmutable::parse($r->day)->toDateString());

            $trend = [];
            for ($i = 6; $i >= 0; $i--) {
                $d = today()->subDays($i);
                $key = $d->toDateString();
                $row = $trendRows->get($key);
                $trend[] = [
                    'date' => $key,
                    'label' => $d->format('D'),
                    'day_num' => $d->format('j M'),
                    'total' => (int) ($row->total ?? 0),
                    'present' => (int) ($row->present_count ?? 0),
                    'late' => (int) ($row->late_count ?? 0),
                    'leave' => (int) ($row->leave_count ?? 0),
                    'absent' => (int) ($row->absent_count ?? 0),
                ];
            }
            $data['weeklyTrend'] = $trend;
        }

        if ($user->can('leaves.view')) {
            $data['pendingLeaves'] = EmployeeLeaveRequest::query()->whereIn('branch_id', $branchIds)
                ->where('status', 'pending')->count();
            $weekEnd = today()->addDays(6);
            $data['leaveThisWeek'] = EmployeeLeaveRequest::query()->whereIn('branch_id', $branchIds)
                ->where('status', 'approved')
                ->whereDate('starts_on', '<=', $weekEnd->toDateString())
                ->whereDate('ends_on', '>=', today()->toDateString())
                ->whereHas('employee', fn ($query) => $query->visibleTo($user))
                ->with(['employee:id,employee_code,full_name,branch_id', 'employee.branch:id,name', 'leaveType:id,name'])
                ->orderBy('starts_on')->limit(20)->get();
            $data['upcomingHolidays'] = BranchHoliday::query()->whereIn('branch_id', $branchIds)
                ->where('is_active', true)
                ->where('category', '!=', 'weekly_off')
                ->whereDate('holiday_date', '>=', today()->toDateString())
                ->whereDate('holiday_date', '<=', today()->addDays(30)->toDateString())
                ->with('branch:id,name')
                ->orderBy('holiday_date')->limit(8)->get();
        }

        if ($user->can('advances.view')) {
            $data['pendingAdvances'] = EmployeeAdvance::query()->whereIn('branch_id', $branchIds)
                ->where('status', 'pending')->count();
        }

        if ($user->can('payroll.view')) {
            $data['payrollStatuses'] = PayrollRun::query()->whereIn('branch_id', $branchIds)
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')->orderBy('status')->get();
        }

        if ($user->can('hiring.view')) {
            $data['candidateStatuses'] = Candidate::query()->whereIn('branch_id', $branchIds)
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')->orderBy('status')->get();
        }

        if ($user->can('hiring-budget.view')) {
            $data['pendingHiringBudgets'] = HiringBudget::query()->whereIn('branch_id', $branchIds)
                ->where('status', 'pending')->count();
        }

        return view('dashboard', $data);
    }

    /**
     * Today's attendance per visible branch: one tile per active employee,
     * coloured from the recorded status. Employees with no record stay
     * "not marked"; nothing is inferred as absent.
     *
     * @param  list<int>  $branchIds
     * @return list<array{branch: Branch, tiles: list<array{name: string, code: string, kind: string, label: string}>, counts: array<string, int>, labels: array<string, string>, hidden: int}>
     */
    private function todayTiles($user, array $branchIds, AttendancePayrollCalculator $calculator): array
    {
        $today = today()->toDateString();
        $strips = [];
        foreach (Branch::query()->whereIn('id', $branchIds)->where('is_active', true)->orderBy('name')->get(['id', 'name']) as $branch) {
            $employees = Employee::query()->visibleTo($user)
                ->where('branch_id', $branch->id)->where('status', 'active')->whereNull('archived_at')
                ->whereDate('joining_date', '<=', $today)
                ->orderBy('employee_code')->get(['id', 'employee_code', 'full_name']);
            if ($employees->isEmpty()) {
                continue;
            }
            $shown = $employees->take(self::TILE_LIMIT);
            $records = AttendanceRecord::query()
                ->whereIn('employee_id', $shown->pluck('id'))
                ->whereDate('work_date', $today)
                ->with(['statusOption:id,code,label', 'shift:id,starts_at,grace_period_minutes'])
                ->orderBy('check_in')->get()->groupBy('employee_id');
            $onLeave = EmployeeLeaveRequest::query()->where('status', 'approved')
                ->whereIn('employee_id', $shown->pluck('id'))
                ->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)
                ->pluck('employee_id')->flip();
            $offCodes = BranchPayrollPolicy::forBranch($branch->id)->offStatusCodes();

            $tiles = [];
            $labels = [];
            foreach ($shown as $employee) {
                $record = $records->get($employee->id)?->first();
                if ($record) {
                    $code = strtolower((string) $record->statusOption?->code);
                    $label = (string) ($record->statusOption?->label ?? 'Recorded');
                    $labelLower = strtolower($label);
                    if (in_array($code, $offCodes, true)) {
                        $kind = str_contains($code, 'leave') || str_contains($labelLower, 'leave') ? 'leave' : 'absent';
                    } elseif ($calculator->minutesLate($record->check_in, $record->shift?->starts_at, (int) $record->shift?->grace_period_minutes) > 0) {
                        [$kind, $label] = ['late', 'Late'];
                    } else {
                        $kind = ($code === 'present' || $labelLower === 'present' || str_starts_with($labelLower, 'present')) ? 'present' : 'other';
                    }
                } elseif ($onLeave->has($employee->id)) {
                    [$kind, $label] = ['leave', 'On approved leave'];
                } else {
                    [$kind, $label] = ['empty', 'Not marked'];
                }
                $labels[$kind] ??= $label;
                $tiles[] = ['name' => $employee->full_name, 'code' => $employee->employee_code, 'kind' => $kind, 'label' => $label];
            }

            $strips[] = [
                'branch' => $branch,
                'tiles' => $tiles,
                'counts' => collect($tiles)->countBy('kind')->all(),
                'labels' => $labels,
                'hidden' => $employees->count() - $shown->count(),
            ];
        }

        return $strips;
    }
}
