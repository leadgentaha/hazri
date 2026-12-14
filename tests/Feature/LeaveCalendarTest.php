<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchHoliday;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\EmployeeLeaveType;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_shows_month_leave_and_holidays_for_visible_branches_only(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $submitter = User::factory()->create();
        $branches = [];
        foreach (['NORTH', 'SOUTH'] as $code) {
            $branch = Branch::query()->create(['code' => $code, 'name' => "{$code} Branch", 'is_active' => true]);
            $department = Department::query()->create(['branch_id' => $branch->id, 'name' => 'Ops', 'is_active' => true]);
            $designation = Designation::query()->create(['name' => "{$code} Officer", 'is_active' => true]);
            $employee = Employee::query()->create([
                'employee_code' => "{$code}-001", 'full_name' => "{$code} Person", 'joining_date' => '2024-01-15',
                'employment_type' => 'Full-time', 'status' => 'active', 'branch_id' => $branch->id,
                'department_id' => $department->id, 'designation_id' => $designation->id,
            ]);
            $type = EmployeeLeaveType::query()->create(['branch_id' => $branch->id, 'code' => 'CASUAL', 'name' => 'Casual leave', 'is_paid' => true, 'is_active' => true]);
            EmployeeLeaveRequest::query()->create(['employee_id' => $employee->id, 'branch_id' => $branch->id, 'leave_type_id' => $type->id, 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-22', 'reason' => 'Trip', 'status' => 'approved', 'submitted_by' => $submitter->id]);
            BranchHoliday::query()->create(['branch_id' => $branch->id, 'holiday_date' => '2026-12-25', 'name' => "{$code} Founders Day", 'category' => 'public', 'is_active' => true, 'created_by' => $submitter->id]);
            $branches[$code] = $branch;
        }

        $manager = User::factory()->create();
        $manager->assignRole('branch-manager');
        $manager->branches()->attach($branches['NORTH']);

        $this->actingAs($manager)->get(route('people-operations.calendar', ['month' => '2026-12']))
            ->assertOk()->assertSee('December 2026')
            ->assertSee('NORTH Person')->assertSee('NORTH Founders Day')
            ->assertDontSee('SOUTH Person')->assertDontSee('SOUTH Founders Day');

        $this->actingAs($manager)->get(route('people-operations.calendar', ['month' => '2027-01']))
            ->assertOk()->assertDontSee('NORTH Person');

        $this->actingAs($manager)->get(route('people-operations.calendar', ['branch_id' => $branches['SOUTH']->id]))
            ->assertNotFound();
    }
}
