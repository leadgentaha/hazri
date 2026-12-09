<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeExportPrintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_sensitive_employee_export_is_audited_and_csv_formula_cells_are_neutralized(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('hr-admin');
        $employee = $this->createEmployee('NORTH', '=HYPERLINK("https://example.test","Click")');

        $response = $this->actingAs($admin)
            ->get(route('employees.export'))
            ->assertOk()
            ->assertDownload('employees.csv');
        $csv = $response->streamedContent();

        $this->assertStringContainsString('email,phone', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('employee@example.test', $csv);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.exported',
            'subject_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.sensitive_exported',
            'subject_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('employees.print', $employee))
            ->assertOk()
            ->assertSee('Personal contact')
            ->assertSee('employee@example.test');
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.sensitive_printed',
            'subject_id' => $employee->id,
        ]);
    }

    public function test_employee_export_and_print_respect_branch_scope_and_sensitive_permissions(): void
    {
        $north = $this->createEmployee('NORTH', 'North Employee');
        $south = $this->createEmployee('SOUTH', 'South Employee');
        $role = Role::query()->create(['name' => 'scoped-employee-exporter', 'guard_name' => 'web']);
        $role->givePermissionTo('employees.view', 'employees.export', 'employees.print');
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($north->branch);

        $response = $this->actingAs($user)
            ->get(route('employees.export'))
            ->assertOk()
            ->assertDownload('employees.csv');
        $csv = $response->streamedContent();

        $this->assertStringContainsString('North Employee', $csv);
        $this->assertStringNotContainsString('South Employee', $csv);
        $this->assertStringNotContainsString('employee@example.test', $csv);

        $this->actingAs($user)
            ->get(route('employees.print', $north))
            ->assertOk()
            ->assertSee('Personal and emergency contact fields are restricted from print view.')
            ->assertDontSee('employee@example.test');
        $this->actingAs($user)
            ->get(route('employees.print', $south))
            ->assertNotFound();
    }

    private function createEmployee(string $branchCode, string $name): Employee
    {
        $branch = Branch::query()->create([
            'code' => $branchCode,
            'name' => "{$branchCode} Branch",
            'is_active' => true,
        ]);
        $department = Department::query()->create([
            'branch_id' => $branch->id,
            'name' => 'People Operations',
            'is_active' => true,
        ]);
        $designation = Designation::query()->create([
            'name' => "{$branchCode} HR Officer",
            'is_active' => true,
        ]);

        return Employee::query()->create([
            'employee_code' => "{$branchCode}-EMP-001",
            'full_name' => $name,
            'email' => 'employee@example.test',
            'phone' => '03001234567',
            'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]);
    }
}
