<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeShiftAssignment;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShiftSectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_shift_tabs_and_branch_visibility_work(): void
    {
        $north = $this->createOrganization('NORTH');
        $south = $this->createOrganization('SOUTH');

        $northShift = $this->createShift($north['branch'], $north['department'], 'DAY', 'North Day', '09:00', '18:00', false, 60, 15);
        $this->createShift($south['branch'], $south['department'], 'NIGHT', 'South Night', '22:00', '06:00', true, 30, 10);

        $manager = $this->userWithRole('branch-manager', $north['branch']);
        $manager->givePermissionTo('shifts.manage');

        $this->actingAs($manager)
            ->get(route('shifts.index'))
            ->assertOk()
            ->assertSee('North Day')
            ->assertSee('8h net')
            ->assertDontSee('South Night');

        $this->actingAs($manager)
            ->get(route('shifts.assignments'))
            ->assertOk()
            ->assertSee('Assignments');

        $this->actingAs($manager)
            ->get(route('shifts.roster'))
            ->assertOk()
            ->assertSee('North Day')
            ->assertDontSee('South Night');

        $this->actingAs($manager)
            ->get(route('shifts.policy'))
            ->assertOk()
            ->assertSee('Attendance policy');

        // Cannot view or duplicate another branch's shift
        $southShift = Shift::query()->where('code', 'NIGHT')->firstOrFail();
        $this->actingAs($manager)
            ->post(route('shifts.duplicate', $southShift), [
                'branch_id' => $south['branch']->id,
                'code' => 'NIGHT_COPY',
                'name' => 'Copied',
                'starts_at' => '22:00',
                'ends_at' => '06:00',
                'ends_next_day' => '1',
            ])
            ->assertNotFound();

        $this->assertSame('09:00–18:00 · 8h work after 60m break · 15m grace', $northShift->summaryLine());
    }

    public function test_shift_filters_and_duplicate_work(): void
    {
        $north = $this->createOrganization('NORTH');
        $manager = $this->userWithRole('hr-admin', $north['branch']);
        $manager->givePermissionTo('shifts.manage');

        $day = $this->createShift($north['branch'], $north['department'], 'DAY', 'Morning Shift', '09:00', '17:00', false, 60, 10);
        $this->createShift($north['branch'], $north['department'], 'NIGHT', 'Graveyard Shift', '22:00', '06:00', true, 30, 5);

        $this->actingAs($manager)
            ->get(route('shifts.index', ['search' => 'Graveyard']))
            ->assertOk()
            ->assertSee('1 shift match')
            ->assertSee('Graveyard Shift');

        $this->actingAs($manager)
            ->get(route('shifts.index', ['overnight' => '1']))
            ->assertOk()
            ->assertSee('1 shift match')
            ->assertSee('Graveyard Shift');

        $this->actingAs($manager)
            ->post(route('shifts.duplicate', $day), [
                'branch_id' => $north['branch']->id,
                'department_id' => $north['department']->id,
                'code' => 'DAY_2',
                'name' => 'Morning Shift (Copy)',
                'starts_at' => '09:30',
                'ends_at' => '17:30',
                'ends_next_day' => '0',
                'break_duration_minutes' => 60,
                'grace_period_minutes' => 10,
                'scheduled_weekdays' => ['1', '2', '3', '4', '5'],
            ])
            ->assertRedirect(route('shifts.index'));

        $this->assertDatabaseHas('shifts', [
            'branch_id' => $north['branch']->id,
            'code' => 'DAY_2',
            'name' => 'Morning Shift (Copy)',
        ]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'shift.duplicated']);
    }

    public function test_bulk_assign_reassign_roster_and_csv_export(): void
    {
        $north = $this->createOrganization('NORTH');
        $emp2 = $this->createEmployee($north['branch'], $north['department'], $north['designation'], 'NORTH-002', 'Second Employee');
        $manager = $this->userWithRole('hr-admin', $north['branch']);
        $manager->givePermissionTo('shifts.manage');

        $day = $this->createShift($north['branch'], $north['department'], 'DAY', 'Day Shift', '09:00', '17:00', false, 60, 15);
        $eve = $this->createShift($north['branch'], $north['department'], 'EVE', 'Evening Shift', '14:00', '22:00', false, 45, 10);

        // Bulk assign both employees
        $this->actingAs($manager)
            ->post(route('shifts.assignments.bulk'), [
                'shift_id' => $day->id,
                'employee_ids' => [$north['employee']->id, $emp2->id],
                'effective_from' => '2026-01-01',
                'return_to' => 'assignments',
            ])
            ->assertRedirect(route('shifts.assignments'));

        $this->assertDatabaseCount('employee_shift_assignments', 2);

        // Bulk assign again with overlap: skips both and flashes error toast
        $this->actingAs($manager)
            ->post(route('shifts.assignments.bulk'), [
                'shift_id' => $eve->id,
                'employee_ids' => [$north['employee']->id],
                'effective_from' => '2026-02-01',
            ])
            ->assertRedirect(route('shifts.assignments'));
        $this->assertDatabaseCount('employee_shift_assignments', 2);

        // Reassign employee 1 from Day to Evening starting 2026-03-01
        $assignment = EmployeeShiftAssignment::query()
            ->where('employee_id', $north['employee']->id)
            ->firstOrFail();

        $this->actingAs($manager)
            ->patch(route('shifts.assignments.reassign', $assignment), [
                'shift_id' => $eve->id,
                'effective_from' => '2026-03-01',
            ])
            ->assertRedirect(route('shifts.assignments'));

        $assignment->refresh();
        $this->assertSame('2026-02-28', $assignment->effective_until->format('Y-m-d'));
        $this->assertDatabaseHas('employee_shift_assignments', [
            'employee_id' => $north['employee']->id,
            'shift_id' => $eve->id,
            'effective_from' => '2026-03-01 00:00:00',
            'effective_until' => null,
        ]);

        // Roster shows both shifts and coverage for week of 2026-03-02
        $this->actingAs($manager)
            ->get(route('shifts.roster', ['week' => '2026-03-02']))
            ->assertOk()
            ->assertSee('Day Shift')
            ->assertSee('Evening Shift');

        // CSV export works and respects filters
        $export = $this->actingAs($manager)
            ->get(route('shifts.assignments.export', ['shift_id' => $eve->id]));
        $export->assertOk();
        $this->assertStringContainsString('text/csv', (string) $export->headers->get('content-type'));
        $csv = $export->streamedContent();
        $this->assertStringContainsString('NORTH-001', $csv);
        $this->assertStringContainsString('Evening Shift', $csv);
        $this->assertStringNotContainsString('NORTH-002', $csv);
    }

    public function test_viewer_cannot_manage_shifts_or_assignments(): void
    {
        $north = $this->createOrganization('NORTH');
        $viewer = $this->userWithRole('attendance-operator', $north['branch']);
        $shift = $this->createShift($north['branch'], $north['department'], 'DAY', 'Day Shift');

        $this->actingAs($viewer)
            ->post(route('shifts.assignments.bulk'), [
                'shift_id' => $shift->id,
                'employee_ids' => [$north['employee']->id],
                'effective_from' => '2026-01-01',
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->post(route('shifts.duplicate', $shift), [
                'branch_id' => $north['branch']->id,
                'code' => 'DAY2',
                'name' => 'Day 2',
                'starts_at' => '09:00',
                'ends_at' => '17:00',
                'ends_next_day' => '0',
            ])
            ->assertForbidden();
    }

    public function test_central_shift_can_be_created_and_assigned_to_employees_across_all_branches(): void
    {
        $orgA = $this->createOrganization('LHR');
        $orgB = $this->createOrganization('KHI');

        $user = $this->userWithRole('super-admin', $orgA['branch']);
        $user->branches()->attach($orgB['branch']);

        $this->actingAs($user)
            ->post(route('shifts.store'), [
                'branch_id' => '',
                'department_id' => '',
                'code' => 'CENTRAL-DAY',
                'name' => 'Central Day Shift',
                'starts_at' => '09:00',
                'ends_at' => '18:00',
                'ends_next_day' => '0',
                'grace_period_minutes' => '15',
            ])
            ->assertRedirect(route('shifts.index'));

        $centralShift = Shift::query()->where('code', 'CENTRAL-DAY')->firstOrFail();
        $this->assertNull($centralShift->branch_id);

        $this->actingAs($user)
            ->post(route('shifts.assignments.bulk'), [
                'shift_id' => $centralShift->id,
                'employee_ids' => [$orgA['employee']->id, $orgB['employee']->id],
                'effective_from' => '2026-12-01',
            ])
            ->assertRedirect(route('shifts.assignments'));

        $this->assertDatabaseHas('employee_shift_assignments', [
            'employee_id' => $orgA['employee']->id,
            'shift_id' => $centralShift->id,
        ]);
        $this->assertDatabaseHas('employee_shift_assignments', [
            'employee_id' => $orgB['employee']->id,
            'shift_id' => $centralShift->id,
        ]);
    }

    /**
     * @return array{branch: Branch, department: Department, designation: Designation, employee: Employee}
     */
    private function createOrganization(string $code): array
    {
        $branch = Branch::query()->create(['code' => $code, 'name' => "{$code} Branch", 'is_active' => true]);
        $department = Department::query()->firstOrCreate(['name' => 'Operations'], ['is_active' => true]);
        $designation = Designation::query()->create(['name' => "{$code} Officer", 'is_active' => true]);
        $employee = $this->createEmployee($branch, $department, $designation, "{$code}-001", "{$code} Employee");

        return compact('branch', 'department', 'designation', 'employee');
    }

    private function createEmployee(
        Branch $branch,
        Department $department,
        Designation $designation,
        string $code,
        string $name,
    ): Employee {
        return Employee::query()->create([
            'employee_code' => $code,
            'full_name' => $name,
            'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]);
    }

    private function createShift(
        Branch $branch,
        ?Department $department,
        string $code,
        string $name,
        string $startsAt = '09:00',
        string $endsAt = '17:00',
        bool $endsNextDay = false,
        ?int $breakMinutes = null,
        ?int $graceMinutes = null,
    ): Shift {
        return Shift::query()->create([
            'branch_id' => $branch->id,
            'department_id' => $department?->id,
            'code' => $code,
            'name' => $name,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'ends_next_day' => $endsNextDay,
            'break_duration_minutes' => $breakMinutes,
            'grace_period_minutes' => $graceMinutes,
            'scheduled_weekdays' => [1, 2, 3, 4, 5],
            'is_active' => true,
        ]);
    }

    private function userWithRole(string $roleName, Branch $branch): User
    {
        $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->firstOrFail();
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($branch);

        return $user;
    }
}
