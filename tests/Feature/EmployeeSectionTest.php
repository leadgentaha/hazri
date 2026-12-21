<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeCompensationRecord;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeSectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_index_supports_filters_sorting_and_csv_guide(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('hr-admin');

        $branch = Branch::query()->create(['code' => 'LHR', 'name' => 'Lahore', 'is_active' => true]);
        $dept = Department::query()->create(['branch_id' => $branch->id, 'name' => 'Operations', 'is_active' => true]);
        $lead = Designation::query()->create(['name' => 'Shift Lead', 'is_active' => true]);
        $clerk = Designation::query()->create(['name' => 'Clerk', 'is_active' => true]);

        Employee::query()->create([
            'employee_code' => 'LHR-001',
            'full_name' => 'Zainab Ali',
            'joining_date' => '2025-01-10',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'designation_id' => $lead->id,
        ]);
        Employee::query()->create([
            'employee_code' => 'LHR-002',
            'full_name' => 'Bilal Raza',
            'joining_date' => '2026-02-01',
            'employment_type' => 'Contract',
            'status' => 'inactive',
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'designation_id' => $clerk->id,
        ]);

        $this->actingAs($admin)
            ->get(route('employees.index', ['designation_id' => $lead->id, 'employment_type' => 'Full-time']))
            ->assertOk()
            ->assertSee('Zainab Ali')
            ->assertDontSee('Bilal Raza')
            ->assertSee('CSV guide')
            ->assertSee('Employee CSV format guide');

        $this->actingAs($admin)
            ->get(route('employees.index', ['sort' => 'name_asc']))
            ->assertOk()
            ->assertSeeInOrder(['Bilal Raza', 'Zainab Ali']);

        $this->actingAs($admin)
            ->get(route('employees.imports.create'))
            ->assertOk()
            ->assertSee('CSV guide')
            ->assertSee('Employee CSV format guide');
    }

    public function test_drawer_endpoint_respects_branch_scope_and_sensitive_permissions(): void
    {
        $north = Branch::query()->create(['code' => 'NTH', 'name' => 'North', 'is_active' => true]);
        $south = Branch::query()->create(['code' => 'STH', 'name' => 'South', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Officer', 'is_active' => true]);

        $northEmp = Employee::query()->create([
            'employee_code' => 'NTH-001',
            'full_name' => 'North Staff',
            'email' => 'north@example.test',
            'phone' => '03001112222',
            'joining_date' => '2025-05-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $north->id,
            'designation_id' => $designation->id,
        ]);
        $southEmp = Employee::query()->create([
            'employee_code' => 'STH-001',
            'full_name' => 'South Staff',
            'joining_date' => '2025-05-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $south->id,
            'designation_id' => $designation->id,
        ]);

        $role = Role::query()->create(['name' => 'drawer-viewer', 'guard_name' => 'web']);
        $role->givePermissionTo('employees.view');
        $viewer = User::factory()->create();
        $viewer->assignRole($role);
        $viewer->branches()->attach($north);

        $this->actingAs($viewer)
            ->get(route('employees.drawer', $northEmp))
            ->assertOk()
            ->assertSee('North Staff')
            ->assertSee('Personal contact and emergency details are restricted.')
            ->assertDontSee('north@example.test');

        $this->actingAs($viewer)
            ->get(route('employees.drawer', $southEmp))
            ->assertNotFound();

        $admin = User::factory()->create();
        $admin->assignRole('hr-admin');

        $this->actingAs($admin)
            ->get(route('employees.drawer', $northEmp))
            ->assertOk()
            ->assertSee('north@example.test');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.sensitive_viewed',
            'subject_id' => $northEmp->id,
            'actor_id' => $admin->id,
        ]);
    }

    public function test_bulk_actions_and_selected_export_respect_permissions_and_branch_scope(): void
    {
        $north = Branch::query()->create(['code' => 'NTH', 'name' => 'North', 'is_active' => true]);
        $south = Branch::query()->create(['code' => 'STH', 'name' => 'South', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Officer', 'is_active' => true]);

        $n1 = Employee::query()->create([
            'employee_code' => 'NTH-001',
            'full_name' => 'North One',
            'joining_date' => '2025-05-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $north->id,
            'designation_id' => $designation->id,
        ]);
        $s1 = Employee::query()->create([
            'employee_code' => 'STH-001',
            'full_name' => 'South One',
            'joining_date' => '2025-05-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $south->id,
            'designation_id' => $designation->id,
        ]);

        $role = Role::query()->create(['name' => 'bulk-editor', 'guard_name' => 'web']);
        $role->givePermissionTo('employees.view', 'employees.update', 'employees.export');
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($north);

        // Cannot archive without employees.archive
        $this->actingAs($user)
            ->post(route('employees.bulk-action'), [
                'action' => 'archive',
                'employee_ids' => [$n1->id],
            ])
            ->assertForbidden();

        // Can deactivate visible branch employee; outside branch is ignored
        $this->actingAs($user)
            ->from(route('employees.index'))
            ->post(route('employees.bulk-action'), [
                'action' => 'deactivate',
                'employee_ids' => [$n1->id, $s1->id],
            ])
            ->assertRedirect(route('employees.index'));

        $this->assertSame('inactive', $n1->fresh()->status);
        $this->assertSame('active', $s1->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.bulk_action',
            'actor_id' => $user->id,
        ]);

        // Selected export only includes visible selected IDs
        $csv = $this->actingAs($user)
            ->get(route('employees.export', ['ids' => [$n1->id, $s1->id]]))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('North One', $csv);
        $this->assertStringNotContainsString('South One', $csv);
    }

    public function test_restore_and_safe_delete_enforce_archive_and_dependency_rules(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('hr-admin');

        $branch = Branch::query()->create(['code' => 'LHR', 'name' => 'Lahore', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Officer', 'is_active' => true]);

        $employee = Employee::query()->create([
            'employee_code' => 'LHR-010',
            'full_name' => 'Disposable Record',
            'joining_date' => '2025-05-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'designation_id' => $designation->id,
        ]);

        // Cannot delete before archiving
        $this->actingAs($admin)
            ->from(route('employees.show', $employee))
            ->delete(route('employees.destroy', $employee))
            ->assertSessionHasErrors('employee');
        $this->assertDatabaseHas('employees', ['id' => $employee->id]);

        // Archive then restore
        $this->actingAs($admin)->patch(route('employees.archive', $employee))->assertRedirect();
        $this->assertNotNull($employee->fresh()->archived_at);

        $this->actingAs($admin)->patch(route('employees.restore', $employee))->assertRedirect();
        $this->assertNull($employee->fresh()->archived_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'employee.restored', 'subject_id' => $employee->id]);

        // Archive with dependent compensation record -> cannot delete
        $this->actingAs($admin)->patch(route('employees.archive', $employee))->assertRedirect();
        $comp = EmployeeCompensationRecord::query()->create([
            'employee_id' => $employee->id,
            'effective_from' => '2025-05-01',
            'currency_code' => 'PKR',
            'basic_salary' => 50000,
            'allowances' => ['housing' => 5000],
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->from(route('employees.show', $employee))
            ->delete(route('employees.destroy', $employee))
            ->assertSessionHasErrors('employee');
        $this->assertDatabaseHas('employees', ['id' => $employee->id]);

        // Remove dependent record -> safe delete succeeds
        $comp->delete();
        $this->actingAs($admin)
            ->delete(route('employees.destroy', $employee))
            ->assertRedirect(route('employees.index'));
        $this->assertDatabaseMissing('employees', ['id' => $employee->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'employee.deleted', 'subject_id' => $employee->id]);
    }

    public function test_employee_registration_can_set_initial_salary_when_authorized(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('hr-admin');

        $branch = Branch::query()->create(['code' => 'KHI', 'name' => 'Karachi', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Developer', 'is_active' => true]);

        $this->actingAs($admin)->get(route('employees.create'))
            ->assertOk()
            ->assertSee('name="basic_salary"', false);

        $this->actingAs($admin)
            ->post(route('employees.store'), [
                'employee_code' => 'KHI-100',
                'full_name' => 'Sana Tariq',
                'joining_date' => '2026-01-15',
                'employment_type' => 'Full-time',
                'branch_id' => $branch->id,
                'designation_id' => $designation->id,
                'basic_salary' => '95000.00',
                'currency_code' => 'pkr',
                'salary_effective_from' => '2026-02-01',
            ])
            ->assertRedirect();

        $employee = Employee::query()->where('employee_code', 'KHI-100')->firstOrFail();
        $comp = EmployeeCompensationRecord::query()->where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame('PKR', $comp->currency_code);
        $this->assertSame('95000.00', number_format((float) $comp->basic_salary, 2, '.', ''));
        $this->assertSame('2026-02-01', $comp->effective_from->format('Y-m-d'));
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.compensation_created',
            'subject_id' => $employee->id,
        ]);
    }

    public function test_employee_registration_ignores_initial_salary_without_salary_permission(): void
    {
        $branch = Branch::query()->create(['code' => 'ISB', 'name' => 'Islamabad', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Coordinator', 'is_active' => true]);

        $clerk = User::factory()->create();
        $clerk->branches()->attach($branch);
        $clerk->givePermissionTo(['employees.view', 'employees.create']);

        $this->actingAs($clerk)
            ->post(route('employees.store'), [
                'employee_code' => 'ISB-200',
                'full_name' => 'Bilal Raza',
                'joining_date' => '2026-01-15',
                'employment_type' => 'Full-time',
                'branch_id' => $branch->id,
                'designation_id' => $designation->id,
                'basic_salary' => '80000',
            ])
            ->assertRedirect();

        $employee = Employee::query()->where('employee_code', 'ISB-200')->firstOrFail();
        $this->assertDatabaseMissing('employee_compensation_records', ['employee_id' => $employee->id]);
    }
}
