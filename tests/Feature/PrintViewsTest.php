<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceStatusOption;
use App\Models\Branch;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrintViewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_super_admin_can_render_all_section_a4_print_views(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');

        $branch = Branch::query()->create(['code' => 'HO', 'name' => 'Headoffice', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Engineer', 'is_active' => true]);
        $shift = Shift::query()->create([
            'branch_id' => $branch->id,
            'code' => 'DAY',
            'name' => 'Day Shift',
            'starts_at' => '09:00:00',
            'ends_at' => '17:00:00',
            'grace_period_minutes' => 15,
            'scheduled_weekdays' => [1, 2, 3, 4, 5],
            'is_active' => true,
        ]);
        $employee = Employee::query()->create([
            'employee_code' => 'HO-001',
            'full_name' => 'Ayesha Khan',
            'joining_date' => '2026-12-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'designation_id' => $designation->id,
        ]);
        $present = AttendanceStatusOption::query()->create([
            'branch_id' => $branch->id,
            'code' => 'present',
            'label' => 'Present',
            'is_active' => true,
        ]);
        $record = AttendanceRecord::query()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'status_option_id' => $present->id,
            'work_date' => '2026-12-21',
            'check_in' => '09:00:00',
            'check_out' => '17:00:00',
            'workflow_state' => 'reviewed',
            'entered_by' => $admin->id,
        ]);
        $run = PayrollRun::query()->create([
            'branch_id' => $branch->id,
            'period_starts_on' => '2026-12-01',
            'period_ends_on' => '2026-12-31',
            'status' => 'draft',
            'created_by' => $admin->id,
        ]);
        $item = PayrollItem::query()->create([
            'payroll_run_id' => $run->id,
            'employee_id' => $employee->id,
            'currency_code' => 'PKR',
            'earnings_total' => 80000,
            'deductions_total' => 0,
            'net_total' => 80000,
            'employee_snapshot' => ['employee_code' => 'HO-001', 'full_name' => 'Ayesha Khan'],
            'attendance_summary' => [],
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->get(route('dashboard.print'))->assertOk()->assertSee('Print A4');
        $this->actingAs($admin)->get(route('approvals.print'))->assertOk()->assertSee('Approvals Queue Summary');
        $this->actingAs($admin)->get(route('attendance.print', ['date' => '2026-12-21', 'record_ids' => [$record->id]]))
            ->assertOk()
            ->assertSee('Ayesha Khan')
            ->assertSee('8h 00m');
        $this->actingAs($admin)->get(route('attendance.reports.monthly.print', ['month' => '2026-12', 'employee_ids' => [$employee->id]]))
            ->assertOk()
            ->assertSee('Ayesha Khan');
        $this->actingAs($admin)->get(route('attendance.devices.print'))->assertOk()->assertSee('Synced ZKTeco Device Punches');
        $this->actingAs($admin)->get(route('people-operations.print'))->assertOk()->assertSee('Leave & Salary Advances Report');
        $this->actingAs($admin)->get(route('shifts.print'))->assertOk()->assertSee('Day Shift');
        $this->actingAs($admin)->get(route('employees.directory.print', ['employee_ids' => [$employee->id]]))
            ->assertOk()
            ->assertSee('Ayesha Khan');
        $this->actingAs($admin)->get(route('hiring.print'))->assertOk()->assertSee('Hiring & Requisitions Report');
        $this->actingAs($admin)->get(route('letters.register.print'))->assertOk()->assertSee('HR Letters Register');
        $this->actingAs($admin)->get(route('payroll.runs.print', ['run' => $run, 'item_ids' => [$item->id]]))
            ->assertOk()
            ->assertSee('Ayesha Khan');
        $this->actingAs($admin)->get(route('payroll.runs.slips.print', ['run' => $run, 'item_ids' => [$item->id]]))
            ->assertOk()
            ->assertSee('Ayesha Khan');
        $this->actingAs($admin)->get(route('organization.print'))->assertOk()->assertSee('Headoffice');
        $this->actingAs($admin)->get(route('admin.users.print'))->assertOk()->assertSee($admin->email);
        $this->actingAs($admin)->get(route('admin.audit.print'))->assertOk()->assertSee('Audit Log Report');
    }

    public function test_print_views_enforce_permissions_and_branch_scope(): void
    {
        $branchA = Branch::query()->create(['code' => 'A', 'name' => 'Branch A', 'is_active' => true]);
        $branchB = Branch::query()->create(['code' => 'B', 'name' => 'Branch B', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Clerk', 'is_active' => true]);

        Employee::query()->create([
            'employee_code' => 'A-01',
            'full_name' => 'Alpha User',
            'joining_date' => '2026-12-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branchA->id,
            'designation_id' => $designation->id,
        ]);
        Employee::query()->create([
            'employee_code' => 'B-01',
            'full_name' => 'Beta User',
            'joining_date' => '2026-12-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branchB->id,
            'designation_id' => $designation->id,
        ]);

        $user = User::factory()->create();
        $user->branches()->attach($branchA);
        $user->givePermissionTo(['employees.view', 'employees.print', 'attendance.view']);

        $this->actingAs($user)->get(route('attendance.print'))->assertForbidden();
        $this->actingAs($user)->get(route('employees.directory.print'))
            ->assertOk()
            ->assertSee('Alpha User')
            ->assertDontSee('Beta User');
    }
}
