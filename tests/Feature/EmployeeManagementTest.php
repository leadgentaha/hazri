<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeEmploymentEvent;
use App\Models\EmployeeShiftAssignment;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_can_create_audited_branch_department_and_designation(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin)->get(route('organization.index'))->assertOk();

        $this->actingAs($admin)
            ->post(route('organization.branches.store'), [
                'code' => '  north-01 ',
                'name' => 'North Office',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $branch = Branch::query()->where('code', 'NORTH-01')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('organization.departments.store'), [
                'branch_id' => $branch->id,
                'name' => 'People Operations',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('organization.designations.store'), ['name' => 'HR Officer'])
            ->assertRedirect();

        $this->assertDatabaseHas('departments', [
            'branch_id' => $branch->id,
            'name' => 'People Operations',
        ]);
        $this->assertDatabaseHas('designations', ['name' => 'HR Officer']);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'branch.created',
            'subject_id' => $branch->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'department.created']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'designation.created']);
    }

    public function test_hr_admin_can_create_an_employee_with_audited_changes(): void
    {
        $hrAdmin = $this->createHrAdmin();
        $organization = $this->createOrganization();
        $this->actingAs($hrAdmin)->get(route('employees.create'))->assertOk();

        $response = $this->actingAs($hrAdmin)
            ->post(route('employees.store'), $this->employeeData($organization));

        $employee = Employee::query()->where('employee_code', 'EMP-001')->firstOrFail();
        $response->assertRedirect(route('employees.show', $employee));
        $this->assertSame($organization['branch']->id, $employee->branch_id);
        $this->assertSame($hrAdmin->id, $employee->created_by);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $hrAdmin->id,
            'event' => 'employee.created',
            'subject_id' => $employee->id,
        ]);
    }

    public function test_hr_admin_can_link_an_existing_non_super_admin_account_to_an_employee(): void
    {
        $hrAdmin = $this->createHrAdmin();
        $organization = $this->createOrganization();
        $linkedUser = User::factory()->create();
        $linkedUser->assignRole('branch-manager');

        $this->actingAs($hrAdmin)
            ->get(route('employees.create'))
            ->assertOk()
            ->assertSee($linkedUser->email);

        $data = $this->employeeData($organization);
        $data['user_id'] = $linkedUser->id;

        $this->actingAs($hrAdmin)
            ->post(route('employees.store'), $data)
            ->assertRedirect();

        $employee = Employee::query()->where('employee_code', 'EMP-001')->firstOrFail();
        $this->assertSame($linkedUser->id, $employee->user_id);
    }

    public function test_sensitive_contact_fields_are_encrypted_at_rest(): void
    {
        $hrAdmin = $this->createHrAdmin();
        $organization = $this->createOrganization();
        $this->actingAs($hrAdmin)->post(route('employees.store'), $this->employeeData($organization));

        $storedEmail = DB::table('employees')->value('email');
        $employee = Employee::query()->firstOrFail();

        $this->assertNotSame('employee@example.test', $storedEmail);
        $this->assertSame('employee@example.test', $employee->email);
        $this->assertSame('Private address', $employee->address);
    }

    public function test_employee_code_is_normalized_and_duplicate_codes_are_rejected(): void
    {
        $hrAdmin = $this->createHrAdmin();
        $organization = $this->createOrganization();
        $data = $this->employeeData($organization);
        $data['employee_code'] = ' emp-001 ';

        $this->actingAs($hrAdmin)->post(route('employees.store'), $data)->assertRedirect();

        $data['employee_code'] = 'EMP-001';
        $this->actingAs($hrAdmin)->post(route('employees.store'), $data)
            ->assertSessionHasErrors('employee_code');

        $this->assertSame(1, Employee::query()->where('employee_code', 'EMP-001')->count());
    }

    public function test_employee_department_must_belong_to_the_selected_branch(): void
    {
        $hrAdmin = $this->createHrAdmin();
        $organization = $this->createOrganization();
        $otherBranch = Branch::query()->create([
            'code' => 'SOUTH',
            'name' => 'South Branch',
            'is_active' => true,
        ]);
        $otherDepartment = Department::query()->create([
            'branch_id' => $otherBranch->id,
            'name' => 'Sales',
            'is_active' => true,
        ]);

        $data = $this->employeeData($organization);
        $data['department_id'] = $otherDepartment->id;

        $this->actingAs($hrAdmin)->post(route('employees.store'), $data)
            ->assertSessionHasErrors('department_id');

        $this->assertDatabaseCount('employees', 0);
    }

    public function test_branch_scoped_user_only_sees_employees_in_assigned_branches(): void
    {
        $structureA = $this->createOrganization('NORTH');
        $structureB = $this->createOrganization('SOUTH');
        $employeeA = Employee::query()->create($this->employeeData($structureA));
        $employeeB = Employee::query()->create($this->employeeData($structureB, 'EMP-002', 'Private South Employee'));
        $manager = User::factory()->create();
        $manager->assignRole('branch-manager');
        $manager->branches()->attach($structureA['branch']);

        $this->actingAs($manager)
            ->get(route('employees.index'))
            ->assertOk()
            ->assertSee($employeeA->full_name)
            ->assertDontSee($employeeB->full_name);

        $this->actingAs($manager)
            ->get(route('employees.show', $employeeB))
            ->assertNotFound();
    }

    public function test_branch_manager_cannot_manage_organization_structure(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('branch-manager');
        $branch = Branch::query()->create([
            'code' => 'NORTH',
            'name' => 'North Branch',
            'is_active' => true,
        ]);

        $this->actingAs($manager)->get(route('organization.index'))->assertForbidden();
        $this->actingAs($manager)->post(route('organization.branches.store'), [
            'code' => 'UNAUTH',
            'name' => 'Unauthorized Branch',
        ])->assertForbidden();
        $this->actingAs($manager)
            ->patch(route('organization.branches.status', $branch), ['is_active' => false])
            ->assertForbidden();

        $this->assertDatabaseMissing('branches', ['code' => 'UNAUTH']);
        $this->assertDatabaseHas('branches', ['id' => $branch->id, 'is_active' => true]);
    }

    public function test_organization_records_can_be_edited_and_deactivated_without_losing_employee_history(): void
    {
        $hrAdmin = $this->createHrAdmin();
        $organization = $this->createOrganization();
        $employee = Employee::query()->create($this->employeeData($organization));

        $this->actingAs($hrAdmin)
            ->get(route('organization.index'))
            ->assertOk()
            ->assertSee('Save branch')
            ->assertSee('Deactivate department')
            ->assertSee('Deactivate designation');

        $this->actingAs($hrAdmin)
            ->patch(route('organization.branches.update', $organization['branch']), [
                'code' => ' north-east ',
                'name' => 'North East Office',
                'phone' => '03001112222',
                'address' => 'Updated branch address',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Branch updated.');

        $this->actingAs($hrAdmin)
            ->patch(route('organization.departments.update', $organization['department']), [
                'name' => 'People and Culture',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Department updated.');

        $this->actingAs($hrAdmin)
            ->patch(route('organization.designations.update', $organization['designation']), [
                'name' => 'People Operations Officer',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Designation updated.');

        $this->assertDatabaseHas('branches', [
            'id' => $organization['branch']->id,
            'code' => 'NORTH-EAST',
            'name' => 'North East Office',
        ]);
        $this->assertDatabaseHas('departments', [
            'id' => $organization['department']->id,
            'name' => 'People and Culture',
        ]);
        $this->assertDatabaseHas('designations', [
            'id' => $organization['designation']->id,
            'name' => 'People Operations Officer',
        ]);

        foreach ([
            ['organization.branches.status', $organization['branch'], 'branch.status_changed'],
            ['organization.departments.status', $organization['department'], 'department.status_changed'],
            ['organization.designations.status', $organization['designation'], 'designation.status_changed'],
        ] as [$route, $subject, $event]) {
            $this->actingAs($hrAdmin)
                ->patch(route($route, $subject), ['is_active' => false])
                ->assertRedirect();
            $this->assertDatabaseHas('audit_logs', [
                'actor_id' => $hrAdmin->id,
                'event' => $event,
                'subject_id' => $subject->id,
            ]);
        }

        $this->actingAs($hrAdmin)
            ->patch(route('organization.branches.status', $organization['branch']), ['is_active' => false])
            ->assertSessionHas('status', 'Branch status unchanged.');

        $this->assertSame(1, AuditLog::query()->where([
            'event' => 'branch.status_changed',
            'subject_id' => $organization['branch']->id,
        ])->count());
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'branch_id' => $organization['branch']->id,
            'department_id' => $organization['department']->id,
            'designation_id' => $organization['designation']->id,
        ]);

        $this->actingAs($hrAdmin)
            ->post(route('employees.store'), $this->employeeData($organization, 'EMP-002', 'Blocked Employee'))
            ->assertSessionHasErrors('branch_id');
        $this->assertDatabaseCount('employees', 1);
    }

    public function test_organization_updates_reject_duplicate_codes_and_names(): void
    {
        $hrAdmin = $this->createHrAdmin();
        $first = $this->createOrganization('NORTH');
        $second = $this->createOrganization('SOUTH');
        $secondDepartment = Department::query()->create([
            'branch_id' => $second['branch']->id,
            'name' => 'Sales',
            'is_active' => true,
        ]);

        $this->actingAs($hrAdmin)
            ->patch(route('organization.branches.update', $second['branch']), [
                'code' => 'NORTH',
                'name' => 'South Branch',
                'phone' => null,
                'address' => null,
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($hrAdmin)
            ->patch(route('organization.departments.update', $secondDepartment), [
                'name' => 'People Operations',
            ])
            ->assertSessionHasErrors('name');

        $this->actingAs($hrAdmin)
            ->patch(route('organization.designations.update', $second['designation']), [
                'name' => $first['designation']->name,
            ])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('branches', ['id' => $second['branch']->id, 'code' => 'SOUTH']);
        $this->assertDatabaseHas('departments', ['id' => $secondDepartment->id, 'name' => 'Sales']);
        $this->assertDatabaseHas('designations', ['id' => $second['designation']->id, 'name' => 'SOUTH HR Officer']);
    }

    public function test_employee_create_permission_cannot_write_into_an_unassigned_branch(): void
    {
        $ownBranch = $this->createOrganization('NORTH');
        $otherBranch = $this->createOrganization('SOUTH');
        $role = Role::query()->create(['name' => 'branch-employee-creator', 'guard_name' => 'web']);
        $role->givePermissionTo('employees.view', 'employees.create');
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($ownBranch['branch']);

        $this->actingAs($user)
            ->post(route('employees.store'), $this->employeeData($otherBranch))
            ->assertNotFound();

        $this->assertDatabaseCount('employees', 0);
    }

    public function test_employee_editor_without_sensitive_permission_cannot_read_or_change_contact_fields(): void
    {
        $organization = $this->createOrganization();
        $employee = Employee::query()->create($this->employeeData($organization));
        $role = Role::query()->create(['name' => 'limited-employee-editor', 'guard_name' => 'web']);
        $role->givePermissionTo('employees.view', 'employees.update');
        $editor = User::factory()->create();
        $editor->assignRole($role);
        $editor->branches()->attach($organization['branch']);

        $this->actingAs($editor)
            ->get(route('employees.edit', $employee))
            ->assertOk()
            ->assertSee('Personal contact fields are restricted.')
            ->assertDontSee('employee@example.test')
            ->assertDontSee('03001234567');

        $data = $this->employeeData($organization);
        $data['phone'] = 'attacker-controlled';
        $data['email'] = 'attacker@example.test';
        $data['status'] = 'inactive';

        $this->actingAs($editor)->put(route('employees.update', $employee), $data)->assertRedirect();

        $this->assertSame('employee@example.test', $employee->fresh()->email);
        $this->assertSame('03001234567', $employee->fresh()->phone);
        $this->assertSame('active', $employee->fresh()->status);
    }

    public function test_sensitive_personal_data_is_hidden_from_branch_manager_and_sensitive_views_are_audited(): void
    {
        $organization = $this->createOrganization();
        $employee = Employee::query()->create($this->employeeData($organization));
        $manager = User::factory()->create();
        $manager->assignRole('branch-manager');
        $manager->branches()->attach($organization['branch']);

        $this->actingAs($manager)
            ->get(route('employees.show', $employee))
            ->assertOk()
            ->assertSee('Personal contact and emergency details are restricted.')
            ->assertDontSee('employee@example.test')
            ->assertDontSee('03001234567');

        $admin = $this->createSuperAdmin();
        $this->actingAs($admin)->get(route('employees.show', $employee))->assertOk()
            ->assertSee('employee@example.test')
            ->assertSee('03001234567');

        $this->actingAs($admin)->get(route('employees.edit', $employee))->assertOk();

        $this->assertSame(2, AuditLog::query()->where([
            'actor_id' => $admin->id,
            'event' => 'employee.sensitive_viewed',
            'subject_id' => $employee->id,
        ])->count());
    }

    public function test_reporting_manager_updates_cannot_create_cycles(): void
    {
        $hrAdmin = $this->createHrAdmin();
        $organization = $this->createOrganization();
        $manager = Employee::query()->create($this->employeeData($organization, 'EMP-001', 'Manager'));
        $report = Employee::query()->create([
            ...$this->employeeData($organization, 'EMP-002', 'Report'),
            'reporting_manager_id' => $manager->id,
        ]);
        $data = $this->employeeData($organization, 'EMP-001', 'Manager');
        $data['reporting_manager_id'] = $report->id;

        $this->actingAs($hrAdmin)
            ->put(route('employees.update', $manager), $data)
            ->assertSessionHasErrors('reporting_manager_id');

        $this->assertNull($manager->fresh()->reporting_manager_id);
    }

    public function test_archiving_retains_employee_history_and_hides_it_from_default_directory(): void
    {
        $hrAdmin = $this->createHrAdmin();
        $organization = $this->createOrganization();
        $employee = Employee::query()->create($this->employeeData($organization));

        $this->actingAs($hrAdmin)
            ->patch(route('employees.archive', $employee))
            ->assertRedirect(route('employees.index'));

        $this->assertNotNull($employee->fresh()->archived_at);
        $this->assertDatabaseHas('employees', ['id' => $employee->id]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.archived',
            'subject_id' => $employee->id,
        ]);

        $this->actingAs($hrAdmin)->get(route('employees.index'))->assertDontSee('EMP-001');
        $this->actingAs($hrAdmin)->get(route('employees.index', ['include_archived' => 1]))->assertSee('EMP-001');
    }

    public function test_offboarding_records_encrypted_history_and_revokes_a_linked_account(): void
    {
        $hrAdmin = $this->createHrAdmin();
        $organization = $this->createOrganization();
        $linkedUser = User::factory()->create();
        $linkedUser->assignRole('branch-manager');
        $linkedUser->branches()->attach($organization['branch']);
        $employee = Employee::query()->create([
            ...$this->employeeData($organization),
            'user_id' => $linkedUser->id,
        ]);
        $shift = Shift::query()->create([
            'branch_id' => $organization['branch']->id,
            'department_id' => $organization['department']->id,
            'code' => 'DAY',
            'name' => 'Day Shift',
            'starts_at' => '09:00',
            'ends_at' => '17:00',
            'ends_next_day' => false,
            'is_active' => true,
        ]);
        $assignment = EmployeeShiftAssignment::query()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'effective_from' => '2024-01-15',
        ]);
        Password::broker()->createToken($linkedUser);

        $this->actingAs($hrAdmin)
            ->post(route('employees.offboard', $employee), [
                'exit_type' => 'resignation',
                'reason' => 'Personal reasons',
                'last_working_day' => '2025-01-31',
            ])
            ->assertRedirect(route('employees.show', $employee))
            ->assertSessionHas('status');

        $employee->refresh();
        $linkedUser->refresh();
        $event = EmployeeEmploymentEvent::query()->where('event_type', 'offboarded')->firstOrFail();

        $this->assertSame('inactive', $employee->status);
        $this->assertFalse($linkedUser->is_active);
        $this->assertCount(0, $linkedUser->branches);
        $this->assertSame('Personal reasons', $event->details['reason']);
        $this->assertSame('2025-01-31', $assignment->fresh()->effective_until->format('Y-m-d'));
        $this->assertNull($assignment->fresh()->cancelled_at);
        $storedDetails = DB::table('employee_employment_events')->where('id', $event->id)->value('details');
        $this->assertIsString($storedDetails);
        $this->assertStringNotContainsString('Personal reasons', $storedDetails);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $linkedUser->email]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.offboarded',
            'subject_id' => $employee->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'shift.assignment_ended',
            'subject_id' => $employee->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user.deactivated',
            'subject_id' => $linkedUser->id,
        ]);
    }

    public function test_rehire_reuses_the_original_employee_and_preserves_exit_history(): void
    {
        $hrAdmin = $this->createHrAdmin();
        $organization = $this->createOrganization();
        $linkedUser = User::factory()->create();
        $linkedUser->assignRole('branch-manager');
        $linkedUser->branches()->attach($organization['branch']);
        $employee = Employee::query()->create([
            ...$this->employeeData($organization),
            'user_id' => $linkedUser->id,
        ]);

        $this->actingAs($hrAdmin)->post(route('employees.offboard', $employee), [
            'exit_type' => 'retirement',
            'reason' => 'Retirement',
            'last_working_day' => '2025-01-31',
        ])->assertRedirect();

        $this->actingAs($hrAdmin)->post(route('employees.rehire', $employee), [
            'joining_date' => '2025-02-01',
            'employment_type' => 'Part-time',
            'branch_id' => $organization['branch']->id,
            'department_id' => $organization['department']->id,
            'designation_id' => $organization['designation']->id,
            'reporting_manager_id' => null,
        ])->assertRedirect(route('employees.show', $employee));

        $employee->refresh();
        $this->assertSame('active', $employee->status);
        $this->assertFalse($linkedUser->fresh()->is_active);
        $this->assertSame('2025-02-01', $employee->joining_date->format('Y-m-d'));
        $this->assertSame('Part-time', $employee->employment_type);
        $this->assertSame(1, Employee::query()->where('employee_code', 'EMP-001')->count());
        $this->assertSame(
            '2025-01-31',
            EmployeeEmploymentEvent::query()->where('event_type', 'offboarded')->firstOrFail()->effective_date->format('Y-m-d'),
        );
        $this->assertSame(
            '2025-02-01',
            EmployeeEmploymentEvent::query()->where('event_type', 'rehired')->firstOrFail()->effective_date->format('Y-m-d'),
        );
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.rehired',
            'subject_id' => $employee->id,
        ]);
    }

    public function test_inactive_accounts_are_forced_to_sign_out_on_their_next_request(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $user->assignRole('branch-manager');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    private function createSuperAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');

        return $admin;
    }

    private function createHrAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('hr-admin');

        return $admin;
    }

    /**
     * @return array{branch: Branch, department: Department, designation: Designation}
     */
    private function createOrganization(string $code = 'NORTH'): array
    {
        $branch = Branch::query()->create([
            'code' => $code,
            'name' => "{$code} Branch",
            'is_active' => true,
        ]);
        $department = Department::query()->create([
            'branch_id' => $branch->id,
            'name' => 'People Operations',
            'is_active' => true,
        ]);
        $designation = Designation::query()->create([
            'name' => "{$code} HR Officer",
            'is_active' => true,
        ]);

        return compact('branch', 'department', 'designation');
    }

    /**
     * @param  array{branch: Branch, department: Department, designation: Designation}  $organization
     * @return array<string, mixed>
     */
    private function employeeData(array $organization, string $code = 'EMP-001', string $name = 'Test Employee'): array
    {
        return [
            'employee_code' => $code,
            'full_name' => $name,
            'email' => 'employee@example.test',
            'phone' => '03001234567',
            'address' => 'Private address',
            'emergency_contact_name' => 'Emergency Contact',
            'emergency_contact_phone' => '03007654321',
            'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $organization['branch']->id,
            'department_id' => $organization['department']->id,
            'designation_id' => $organization['designation']->id,
        ];
    }
}
