<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\EmployeeLeaveType;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApprovalsInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_lists_only_actionable_work_in_visible_branches(): void
    {
        $this->seed(RolePermissionSeeder::class);
        [$north, $northEmployee] = $this->branchWithEmployee('NORTH');
        [$south, $southEmployee] = $this->branchWithEmployee('SOUTH');

        $submitter = User::factory()->create();
        foreach ([[$north, $northEmployee, '2026-12-10'], [$south, $southEmployee, '2026-12-11']] as [$branch, $employee, $date]) {
            $shift = DB::table('shifts')->insertGetId(['branch_id' => $branch->id, 'code' => 'DAY', 'name' => 'Day', 'starts_at' => '09:00:00', 'ends_at' => '17:00:00', 'ends_next_day' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $status = DB::table('attendance_status_options')->insertGetId(['branch_id' => $branch->id, 'code' => 'P', 'label' => 'Present', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            AttendanceRecord::query()->create(['employee_id' => $employee->id, 'shift_id' => $shift, 'status_option_id' => $status, 'work_date' => $date, 'workflow_state' => 'submitted']);
            $type = EmployeeLeaveType::query()->create(['branch_id' => $branch->id, 'code' => 'CASUAL', 'name' => 'Casual leave', 'is_paid' => true, 'is_active' => true]);
            EmployeeLeaveRequest::query()->create(['employee_id' => $employee->id, 'branch_id' => $branch->id, 'leave_type_id' => $type->id, 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-21', 'reason' => 'Trip', 'status' => 'pending', 'submitted_by' => $submitter->id]);
        }

        $manager = User::factory()->create();
        $manager->assignRole('branch-manager');
        $manager->branches()->attach($north);

        $this->actingAs($manager)->get(route('approvals.index'))->assertOk()
            ->assertSee('Attendance to review')->assertSee('Thu 10 Dec 2026')->assertDontSee('11 Dec 2026')
            ->assertSee('NORTH Employee')->assertDontSee('SOUTH Employee')
            ->assertDontSee('Payroll steps');

        $creator = User::factory()->create();
        $creator->assignRole('payroll-officer');
        $creator->branches()->attach($north);
        $reviewer = User::factory()->create();
        $reviewer->assignRole('payroll-officer');
        $reviewer->branches()->attach($north);
        $run = PayrollRun::query()->create(['branch_id' => $north->id, 'period_starts_on' => '2026-11-01', 'period_ends_on' => '2026-11-30', 'status' => 'draft', 'created_by' => $creator->id]);
        PayrollItem::query()->create(['payroll_run_id' => $run->id, 'employee_id' => $northEmployee->id, 'currency_code' => 'PKR']);

        $this->actingAs($reviewer)->get(route('approvals.index'))->assertOk()->assertSee('Mark as reviewed');
        $this->actingAs($creator)->get(route('approvals.index'))->assertOk()->assertDontSee('Mark as reviewed');
    }

    /**
     * @return array{Branch, Employee}
     */
    private function branchWithEmployee(string $code): array
    {
        $branch = Branch::query()->create(['code' => $code, 'name' => "{$code} Branch", 'is_active' => true]);
        $department = Department::query()->create(['branch_id' => $branch->id, 'name' => 'Ops', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => "{$code} Officer", 'is_active' => true]);
        $employee = Employee::query()->create([
            'employee_code' => "{$code}-001", 'full_name' => "{$code} Employee", 'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time', 'status' => 'active', 'branch_id' => $branch->id,
            'department_id' => $department->id, 'designation_id' => $designation->id,
        ]);

        return [$branch, $employee];
    }
}
