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
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ManualAttendanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_manual_record_requires_assignment_and_status_then_supports_corrections_review_and_reopen(): void
    {
        $organization = $this->createOrganization('NORTH');
        $operator = $this->userWithRole('attendance-operator', $organization['branch']);
        $reviewer = $this->userWithRole('branch-manager', $organization['branch']);
        $shift = $this->createShift($organization);
        $this->assign($organization['employee'], $shift);
        $status = $this->createStatus($organization['branch'], 'PRESENT', 'Present');

        $this->actingAs($operator)
            ->get(route('attendance.index', ['date' => '2026-12-07']))
            ->assertOk()
            ->assertSee('Not marked')
            ->assertSee('North Employee');

        $this->actingAs($operator)
            ->post(route('attendance.store'), [
                'employee_id' => $organization['employee']->id,
                'shift_id' => $shift->id,
                'work_date' => '2026-12-07',
                'status_option_id' => $status->id,
                'check_in' => '09:10',
                'check_out' => '17:00',
                'note' => 'Entered from the signed register.',
            ])
            ->assertRedirect(route('attendance.index', ['date' => '2026-12-07']));

        $record = AttendanceRecord::query()->firstOrFail();
        $this->assertSame('entered', $record->workflow_state);
        $storedNote = DB::table('attendance_records')->where('id', $record->id)->value('note');
        $this->assertIsString($storedNote);
        $this->assertStringNotContainsString('signed register', $storedNote);
        $this->assertDatabaseHas('attendance_record_versions', [
            'attendance_record_id' => $record->id,
            'action' => 'created',
        ]);
        $this->actingAs($operator)
            ->get(route('attendance.index', ['date' => '2026-12-07']))
            ->assertOk()
            ->assertSee('Attendance already recorded');

        $this->actingAs($operator)
            ->post(route('attendance.store'), [
                'employee_id' => $organization['employee']->id,
                'shift_id' => $shift->id,
                'work_date' => '2026-12-07',
                'status_option_id' => $status->id,
            ])
            ->assertSessionHasErrors('employee_id');

        $this->actingAs($operator)
            ->post(route('attendance.submit', $record))
            ->assertRedirect(route('attendance.show', $record));
        $this->assertSame('submitted', $record->fresh()->workflow_state);

        $this->actingAs($reviewer)
            ->post(route('attendance.review', $record), [
                'decision' => 'returned',
                'reason' => 'Please verify the handwritten checkout time.',
            ])
            ->assertRedirect(route('attendance.show', $record));
        $this->assertSame('returned', $record->fresh()->workflow_state);

        $this->actingAs($operator)
            ->put(route('attendance.update', $record), [
                'status_option_id' => $status->id,
                'check_in' => '09:00',
                'check_out' => '17:15',
                'note' => 'Updated from the confirmed register.',
                'correction_reason' => 'Supervisor confirmed the corrected times.',
            ])
            ->assertRedirect(route('attendance.show', $record));
        $this->assertSame('entered', $record->fresh()->workflow_state);
        $this->assertSame('09:00', substr($record->fresh()->check_in, 0, 5));

        $this->actingAs($operator)->post(route('attendance.submit', $record));
        $this->actingAs($reviewer)
            ->post(route('attendance.review', $record), ['decision' => 'reviewed'])
            ->assertRedirect(route('attendance.show', $record));
        $this->assertSame('reviewed', $record->fresh()->workflow_state);

        $this->actingAs($reviewer)
            ->post(route('attendance.reopen', $record), ['reason' => 'Recheck requested by HR.'])
            ->assertRedirect(route('attendance.show', $record));
        $this->assertSame('returned', $record->fresh()->workflow_state);
        $this->assertDatabaseHas('attendance_record_versions', [
            'attendance_record_id' => $record->id,
            'action' => 'reopened',
        ]);

        $this->actingAs($operator)
            ->get(route('attendance.reports.monthly', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('Present')
            ->assertSee('North Employee');
        $this->actingAs($reviewer)
            ->get(route('attendance.reports.monthly.export', ['month' => '2026-12']))
            ->assertOk()
            ->assertDownload('attendance-2026-12.csv');
        $this->actingAs($reviewer)
            ->get(route('attendance.reports.monthly.print', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('Attendance report')
            ->assertSee('North Employee');
    }

    public function test_attendance_views_and_writes_are_scoped_to_assigned_branches(): void
    {
        $north = $this->createOrganization('NORTH');
        $south = $this->createOrganization('SOUTH');
        $operator = $this->userWithRole('attendance-operator', $north['branch']);
        $southShift = $this->createShift($south);
        $this->assign($south['employee'], $southShift);
        $status = $this->createStatus($south['branch'], 'PRESENT', 'Present');
        $record = AttendanceRecord::query()->create([
            'employee_id' => $south['employee']->id,
            'shift_id' => $southShift->id,
            'status_option_id' => $status->id,
            'work_date' => '2026-12-07',
            'workflow_state' => 'entered',
            'entered_by' => $operator->id,
        ]);

        $this->actingAs($operator)
            ->get(route('attendance.show', $record))
            ->assertNotFound();
        $this->actingAs($operator)
            ->post(route('attendance.store'), [
                'employee_id' => $south['employee']->id,
                'shift_id' => $southShift->id,
                'work_date' => '2026-12-07',
                'status_option_id' => $status->id,
            ])
            ->assertNotFound();
        $this->actingAs($operator)
            ->get(route('attendance.reports.monthly', ['month' => '2026-12', 'branch_id' => $south['branch']->id]))
            ->assertNotFound();
    }

    public function test_mark_all_present_creates_records_and_skips_unassigned_or_existing_rows(): void
    {
        $north = $this->createOrganization('NORTH');
        $south = $this->createOrganization('SOUTH');
        $operator = $this->userWithRole('attendance-operator', $north['branch']);
        $shift = $this->createShift($north);
        $this->assign($north['employee'], $shift);
        $this->createStatus($north['branch'], 'PRESENT', 'Present');
        $southShift = $this->createShift($south);
        $this->assign($south['employee'], $southShift);
        $this->createStatus($south['branch'], 'PRESENT', 'Present');

        $this->actingAs($operator)->get(route('attendance.index', ['date' => '2026-12-07']))
            ->assertOk()->assertSee('Mark all 1 present');

        $entries = [
            $north['employee']->id.':'.$shift->id,
            $south['employee']->id.':'.$southShift->id,
        ];
        $this->actingAs($operator)->post(route('attendance.present.store'), ['work_date' => '2026-12-07', 'entries' => $entries])
            ->assertRedirect()->assertSessionHas('status', fn ($message) => str_contains($message, 'Marked 1 employee present') && str_contains($message, 'Skipped 1'));
        $this->actingAs($operator)->post(route('attendance.present.store'), ['work_date' => '2026-12-07', 'entries' => [$entries[0]]])
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'Marked 0 employees present'));

        $this->assertSame(1, AttendanceRecord::query()->count());
        $record = AttendanceRecord::query()->firstOrFail();
        $this->assertSame($north['employee']->id, $record->employee_id);
        $this->assertSame('entered', $record->workflow_state);
        $this->assertDatabaseHas('attendance_record_versions', ['attendance_record_id' => $record->id, 'action' => 'created']);

        $viewer = User::factory()->create();
        $this->actingAs($viewer)->post(route('attendance.present.store'), ['work_date' => '2026-12-07', 'entries' => [$entries[0]]])
            ->assertForbidden();
    }

    public function test_bulk_submit_and_review_cover_only_the_shown_day_and_visible_branches(): void
    {
        $north = $this->createOrganization('NORTH');
        $south = $this->createOrganization('SOUTH');
        $operator = $this->userWithRole('attendance-operator', $north['branch']);
        $manager = $this->userWithRole('branch-manager', $north['branch']);
        $shift = $this->createShift($north);
        $this->assign($north['employee'], $shift);
        $this->createStatus($north['branch'], 'PRESENT', 'Present');
        $southShift = $this->createShift($south);
        $this->assign($south['employee'], $southShift);
        $this->createStatus($south['branch'], 'PRESENT', 'Present');

        foreach (['2026-12-07', '2026-12-08'] as $day) {
            $this->actingAs($operator)->post(route('attendance.present.store'), ['work_date' => $day, 'entries' => [$north['employee']->id.':'.$shift->id]]);
        }
        $southRecord = AttendanceRecord::query()->create([
            'employee_id' => $south['employee']->id, 'shift_id' => $southShift->id,
            'status_option_id' => AttendanceStatusOption::query()->where('branch_id', $south['branch']->id)->value('id'),
            'work_date' => '2026-12-07', 'workflow_state' => 'entered',
        ]);

        $this->actingAs($operator)->get(route('attendance.index', ['date' => '2026-12-07']))
            ->assertOk()->assertSee('Submit all 1 entered');
        $this->actingAs($operator)->post(route('attendance.bulk', 'review'), ['date' => '2026-12-07'])->assertForbidden();
        $this->actingAs($operator)->post(route('attendance.bulk', 'submit'), ['date' => '2026-12-07'])
            ->assertSessionHas('status', 'Submitted 1 record(s) for review.');

        $this->actingAs($manager)->get(route('attendance.index', ['date' => '2026-12-07']))
            ->assertOk()->assertSee('Mark all 1 submitted as reviewed');
        $this->actingAs($manager)->post(route('attendance.bulk', 'review'), ['date' => '2026-12-07'])
            ->assertSessionHas('status', 'Marked 1 record(s) as reviewed.');

        $states = AttendanceRecord::query()->where('employee_id', $north['employee']->id)->orderBy('work_date')->pluck('workflow_state')->all();
        $this->assertSame(['reviewed', 'entered'], $states);
        $this->assertSame('entered', $southRecord->fresh()->workflow_state);
        $this->assertDatabaseHas('attendance_record_versions', ['action' => 'reviewed']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'attendance.reviewed', 'actor_id' => $manager->id]);
        $this->actingAs($manager)->post(route('attendance.bulk', 'review'), ['date' => '2026-12-07', 'branch_id' => $south['branch']->id])->assertNotFound();
    }

    public function test_shift_configuration_has_no_default_statuses_and_rejects_overlapping_assignments(): void
    {
        $organization = $this->createOrganization('NORTH');
        $manager = $this->userWithRole('hr-admin', $organization['branch']);

        $this->actingAs($manager)
            ->get(route('shifts.index'))
            ->assertOk()
            ->assertSee('No attendance status categories are configured');

        $this->actingAs($manager)
            ->post(route('shifts.store'), [
                'branch_id' => $organization['branch']->id,
                'department_id' => $organization['department']->id,
                'code' => 'DAY',
                'name' => 'Day Shift',
                'starts_at' => '09:00',
                'ends_at' => '17:00',
                'ends_next_day' => '0',
                'scheduled_weekdays' => ['1', '2', '3', '4', '5'],
            ])
            ->assertRedirect(route('shifts.index'));
        $shift = Shift::query()->firstOrFail();
        $this->assertSame([1, 2, 3, 4, 5], $shift->scheduled_weekdays);

        $this->actingAs($manager)
            ->post(route('attendance.status-options.store'), [
                'branch_id' => $organization['branch']->id,
                'code' => 'PRESENT',
                'label' => 'Present',
            ])
            ->assertRedirect(route('shifts.index'));
        $this->assertDatabaseHas('attendance_status_options', ['branch_id' => $organization['branch']->id]);

        $this->actingAs($manager)
            ->post(route('shifts.assignments.store'), [
                'employee_code' => $organization['employee']->employee_code,
                'shift_id' => $shift->id,
                'effective_from' => '2024-01-15',
            ])
            ->assertRedirect(route('shifts.index'));
        $this->actingAs($manager)
            ->post(route('shifts.assignments.store'), [
                'employee_code' => $organization['employee']->employee_code,
                'shift_id' => $shift->id,
                'effective_from' => '2025-01-01',
            ])
            ->assertSessionHasErrors('employee_code');
        $assignment = EmployeeShiftAssignment::query()->firstOrFail();
        $this->actingAs($manager)
            ->patch(route('shifts.assignments.end', $assignment), ['effective_until' => '2024-12-31'])
            ->assertRedirect(route('shifts.index'));
        $this->actingAs($manager)
            ->post(route('shifts.assignments.store'), [
                'employee_code' => $organization['employee']->employee_code,
                'shift_id' => $shift->id,
                'effective_from' => '2025-01-01',
            ])
            ->assertRedirect(route('shifts.index'));
        $this->assertDatabaseCount('employee_shift_assignments', 2);
    }

    /**
     * @return array{branch: Branch, department: Department, designation: Designation, employee: Employee}
     */
    private function createOrganization(string $code): array
    {
        $branch = Branch::query()->create(['code' => $code, 'name' => "{$code} Branch", 'is_active' => true]);
        $department = Department::query()->create(['branch_id' => $branch->id, 'name' => 'Operations', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => "{$code} Officer", 'is_active' => true]);
        $employee = Employee::query()->create([
            'employee_code' => "{$code}-001",
            'full_name' => $code === 'NORTH' ? 'North Employee' : 'South Employee',
            'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]);

        return compact('branch', 'department', 'designation', 'employee');
    }

    private function userWithRole(string $roleName, Branch $branch): User
    {
        $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->firstOrFail();
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($branch);

        return $user;
    }

    private function createShift(array $organization): Shift
    {
        return Shift::query()->create([
            'branch_id' => $organization['branch']->id,
            'department_id' => $organization['department']->id,
            'code' => 'DAY',
            'name' => 'Day Shift',
            'starts_at' => '09:00',
            'ends_at' => '17:00',
            'ends_next_day' => false,
            'scheduled_weekdays' => [1, 2, 3, 4, 5],
            'is_active' => true,
        ]);
    }

    private function assign(Employee $employee, Shift $shift): void
    {
        EmployeeShiftAssignment::query()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => '2024-01-15',
        ]);
    }

    private function createStatus(Branch $branch, string $code, string $label): AttendanceStatusOption
    {
        return AttendanceStatusOption::query()->create([
            'branch_id' => $branch->id,
            'code' => $code,
            'label' => $label,
            'is_active' => true,
        ]);
    }
}
