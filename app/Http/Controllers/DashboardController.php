<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\Candidate;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeLeaveRequest;
use App\Models\HiringBudget;
use App\Models\PayrollRun;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $branchIds = $user->hasAnyRole(['super-admin', 'hr-admin'])
            ? Branch::query()->pluck('id')->all()
            : $user->branches()->pluck('branches.id')->all();
        $data = ['user' => $user];

        if ($user->can('employees.view')) {
            $employees = Employee::query()->visibleTo($user);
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
                ->whereNull('employees.archived_at')
                ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
                ->selectRaw("COALESCE(departments.name, 'Unassigned') as label, COUNT(employees.id) as total")
                ->groupBy('departments.id', 'departments.name')->orderBy('label')->get();
        }

        if ($user->can('attendance.view')) {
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
                ->groupBy('attendance_status_options.id', 'attendance_status_options.label', 'attendance_records.workflow_state')
                ->orderBy('attendance_status_options.label')->orderBy('attendance_records.workflow_state')->get();
        }

        if ($user->can('leaves.view')) {
            $data['pendingLeaves'] = EmployeeLeaveRequest::query()->whereIn('branch_id', $branchIds)
                ->where('status', 'pending')->count();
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
}
