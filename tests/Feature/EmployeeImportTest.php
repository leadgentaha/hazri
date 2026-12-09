<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeImportBatch;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_import_previews_validates_branch_scope_and_commits_only_valid_rows_once(): void
    {
        $north = $this->createOrganization('NORTH');
        $this->createOrganization('SOUTH');
        $role = Role::query()->create(['name' => 'employee-importer', 'guard_name' => 'web']);
        $role->givePermissionTo('employees.import');
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($north['branch']);
        $contents = implode("\n", [
            'employee_code,full_name,branch_code,branch,department,designation,joining_date,employment_type,status,email',
            'N-001,North Employee,NORTH,North Branch,People Operations,Officer,2024-01-15,Full-time,inactive,private@example.test',
            'N-001,Duplicate Code,NORTH,North Branch,People Operations,Officer,2024-01-15,Full-time,active,duplicate@example.test',
            'S-001,Outside Branch,SOUTH,South Branch,People Operations,Officer,2024-01-15,Full-time,active,south@example.test',
        ]);

        $this->actingAs($user)
            ->post(route('employees.imports.preview'), [
                'file' => UploadedFile::fake()->createWithContent('employees.csv', $contents),
            ])
            ->assertRedirect();

        $batch = EmployeeImportBatch::query()->latest('id')->firstOrFail();
        $this->assertSame(1, $batch->valid_row_count);
        $this->assertSame(2, $batch->error_row_count);
        $this->assertDatabaseMissing('employees', ['employee_code' => 'N-001']);

        $this->actingAs($user)
            ->get(route('employees.imports.show', $batch))
            ->assertOk()
            ->assertSee('North Employee')
            ->assertSee('This employee code is repeated in the uploaded file.')
            ->assertSee('Branch code is unknown, inactive, or outside your assigned branches.')
            ->assertDontSee('private@example.test');

        $errors = $this->actingAs($user)
            ->get(route('employees.imports.errors', $batch))
            ->assertOk()
            ->assertDownload('employee-import-errors.csv')
            ->streamedContent();
        $this->assertStringContainsString('row_number,errors', $errors);
        $this->assertStringNotContainsString('south@example.test', $errors);

        $this->actingAs($user)
            ->post(route('employees.imports.commit', $batch))
            ->assertRedirect(route('employees.imports.show', $batch));

        $employee = Employee::query()->where('employee_code', 'N-001')->firstOrFail();
        $this->assertSame('active', $employee->status);
        $this->assertNull($employee->email);
        $this->assertDatabaseHas('employee_employment_events', [
            'employee_id' => $employee->id,
            'event_type' => 'hired',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.imported',
            'subject_id' => $batch->id,
        ]);
        $this->assertSame('completed', $batch->fresh()->status);

        $this->actingAs($user)
            ->post(route('employees.imports.commit', $batch))
            ->assertStatus(409);
        $this->assertDatabaseCount('employees', 1);
    }

    public function test_import_rejects_csv_with_missing_required_headers(): void
    {
        $role = Role::query()->create(['name' => 'header-check-importer', 'guard_name' => 'web']);
        $role->givePermissionTo('employees.import');
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)
            ->from(route('employees.imports.create'))
            ->post(route('employees.imports.preview'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'employees.csv',
                    "employee_code,full_name\nE-001,Employee",
                ),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('employee_import_batches', 0);
    }

    /**
     * @return array{branch: Branch, department: Department, designation: Designation}
     */
    private function createOrganization(string $code): array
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
        $designation = Designation::query()->firstOrCreate(
            ['name' => 'Officer'],
            ['is_active' => true],
        );

        return compact('branch', 'department', 'designation');
    }
}
