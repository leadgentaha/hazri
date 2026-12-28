<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceStatusOption;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeShiftAssignment;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceSectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_daily_register_supports_search_filters_bulk_adjust_and_favicon(): void
    {
        [$branch, $emp, $shift, $present, $late] = $this->setupBranchAndEmployee('LHR');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);
        $hrAdmin->givePermissionTo(['attendance.create', 'attendance.update', 'attendance.view']);

        $this->actingAs($hrAdmin)
            ->post(route('attendance.store'), [
                'employee_id' => $emp->id,
                'shift_id' => $shift->id,
                'status_option_id' => $present->id,
                'work_date' => '2026-12-18',
            ])
            ->assertRedirect();

        $record = AttendanceRecord::query()->firstOrFail();

        $this->actingAs($hrAdmin)
            ->get(route('attendance.index', [
                'date' => '2026-12-18',
                'search' => 'LHR-001',
                'status_code' => 'present',
                'workflow_state' => 'entered',
                'sort' => 'name',
            ]))
            ->assertOk()
            ->assertSee('LHR Employee')
            ->assertSee('favicon.svg');

        // Bulk manual adjustment
        $this->actingAs($hrAdmin)
            ->post(route('attendance.bulk-adjust'), [
                'record_ids' => [$record->id],
                'status_code' => 'late',
                'check_in' => '09:25',
                'correction_reason' => 'Biometric sync correction',
            ])
            ->assertRedirect();

        $record->refresh();
        $this->assertSame($late->id, $record->status_option_id);
        $this->assertSame('09:25', substr((string) $record->check_in, 0, 5));
        $this->assertSame(2, $record->versions()->count());
    }

    public function test_analytics_reports_date_range_and_employee_card_enforce_branch_scope(): void
    {
        [$branchA, $empA, $shiftA, $presentA] = $this->setupBranchAndEmployee('KHI');
        [$branchB, $empB] = $this->setupBranchAndEmployee('ISB');

        $managerA = $this->userWithRole('branch-manager', $branchA);

        AttendanceRecord::query()->create([
            'employee_id' => $empA->id,
            'shift_id' => $shiftA->id,
            'status_option_id' => $presentA->id,
            'work_date' => '2026-12-15',
            'workflow_state' => 'reviewed',
            'entered_by' => $managerA->id,
        ]);

        $this->actingAs($managerA)
            ->get(route('attendance.reports.monthly', [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-18',
                'search' => 'KHI-001',
            ]))
            ->assertOk()
            ->assertSee('100%')
            ->assertSee('KHI Employee')
            ->assertDontSee('ISB Employee');

        // Employee card shows 6-month history & period log
        $this->actingAs($managerA)
            ->get(route('attendance.employee-card', ['employee' => $empA->id, 'month' => '2026-12']))
            ->assertOk()
            ->assertSee('KHI Employee')
            ->assertSee('Dec 2026');

        // Out-of-branch employee card is blocked
        $this->actingAs($managerA)
            ->get(route('attendance.employee-card', ['employee' => $empB->id]))
            ->assertNotFound();
    }

    /**
     * @return array{Branch, Employee, Shift, AttendanceStatusOption, AttendanceStatusOption}
     */
    private function setupBranchAndEmployee(string $code): array
    {
        $branch = Branch::query()->create(['code' => $code, 'name' => "{$code} Branch", 'is_active' => true]);
        $dept = Department::query()->firstOrCreate(['name' => 'Ops'], ['is_active' => true]);
        $desig = Designation::query()->firstOrCreate(['name' => 'Staff'], ['is_active' => true]);
        $emp = Employee::query()->create([
            'employee_code' => "{$code}-001",
            'full_name' => "{$code} Employee",
            'joining_date' => '2025-01-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
        ]);
        $shift = Shift::query()->create([
            'branch_id' => $branch->id,
            'code' => "{$code}-DAY",
            'name' => 'Day Shift',
            'starts_at' => '09:00',
            'ends_at' => '17:00',
            'grace_minutes' => 15,
            'break_minutes' => 60,
            'scheduled_weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'is_active' => true,
        ]);
        EmployeeShiftAssignment::query()->create([
            'employee_id' => $emp->id,
            'shift_id' => $shift->id,
            'effective_from' => '2025-01-01',
        ]);
        $present = AttendanceStatusOption::query()->firstOrCreate(
            ['code' => 'present'],
            ['label' => 'Present', 'is_active' => true],
        );
        $late = AttendanceStatusOption::query()->firstOrCreate(
            ['code' => 'late'],
            ['label' => 'Late', 'is_active' => true],
        );

        return [$branch, $emp, $shift, $present, $late];
    }

    public function test_super_admin_can_mark_and_adjust_attendance_without_approvals(): void
    {
        [$branch, $emp, $shift, $present, $late] = $this->setupBranchAndEmployee('HQ');
        $admin = $this->userWithRole('super-admin', $branch);

        $this->actingAs($admin)
            ->post(route('attendance.store'), [
                'employee_id' => $emp->id,
                'shift_id' => $shift->id,
                'status_option_id' => $present->id,
                'work_date' => '2026-12-21',
                'check_in' => '09:05',
                'check_out' => '17:00',
            ])
            ->assertRedirect(route('attendance.index', ['date' => '2026-12-21']));

        $record = AttendanceRecord::query()->where('employee_id', $emp->id)->whereDate('work_date', '2026-12-21')->firstOrFail();
        $this->assertSame('reviewed', $record->workflow_state);
        $this->assertNotNull($record->reviewed_at);

        // Super admin can adjust a reviewed record directly without going back to approvals
        $this->actingAs($admin)
            ->put(route('attendance.update', $record), [
                'status_option_id' => $late->id,
                'check_in' => '09:30',
                'check_out' => '17:30',
                'correction_reason' => 'Corrected arrival time',
            ])
            ->assertRedirect(route('attendance.show', $record));

        $record->refresh();
        $this->assertSame('reviewed', $record->workflow_state);
        $this->assertSame($late->id, $record->status_option_id);
        $this->assertSame('09:30', $record->check_in);
        $this->assertSame('17:30', $record->check_out);
    }

    private function userWithRole(string $role, Branch $branch): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($branch);

        return $user;
    }
}
