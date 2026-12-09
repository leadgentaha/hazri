<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EmployeePhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('employee_private');
    }

    public function test_hr_admin_can_upload_and_view_a_private_employee_photo(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('hr-admin');
        $employee = $this->createEmployee();

        $this->actingAs($admin)
            ->post(route('employees.photo.store', $employee), ['photo' => $this->pngUpload()])
            ->assertRedirect(route('employees.show', $employee))
            ->assertSessionHas('status', 'Employee photo updated.');

        $employee->refresh();
        $this->assertMatchesRegularExpression(
            '#^employee-photos/'.$employee->id.'/[a-f0-9-]{36}\.png$#',
            $employee->photo_path,
        );
        $this->assertSame('image/png', $employee->photo_mime_type);
        Storage::disk('employee_private')->assertExists($employee->photo_path);

        $this->actingAs($admin)
            ->get(route('employees.show', $employee))
            ->assertOk()
            ->assertSee(route('employees.photo.show', $employee), false)
            ->assertSee('Upload photo');

        $photoResponse = $this->actingAs($admin)
            ->get(route('employees.photo.show', $employee));
        $photoResponse
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $photoResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $photoResponse->headers->get('Cache-Control'));

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.photo.updated',
            'subject_id' => $employee->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.photo.viewed',
            'subject_id' => $employee->id,
        ]);
    }

    public function test_photo_upload_rejects_mismatched_extensions_and_users_without_permission_cannot_view(): void
    {
        $employee = $this->createEmployee();
        $admin = User::factory()->create();
        $admin->assignRole('hr-admin');

        $this->actingAs($admin)
            ->post(route('employees.photo.store', $employee), [
                'photo' => $this->pngUpload('photo.svg'),
            ])
            ->assertSessionHasErrors('photo');
        $this->assertNull($employee->fresh()->photo_path);

        $manager = User::factory()->create();
        $manager->assignRole('branch-manager');
        $manager->branches()->attach($employee->branch);

        $this->actingAs($manager)
            ->get(route('employees.show', $employee))
            ->assertOk()
            ->assertDontSee('photo of '.$employee->full_name);
        $this->actingAs($manager)
            ->get(route('employees.photo.show', $employee))
            ->assertForbidden();
    }

    private function createEmployee(): Employee
    {
        $branch = Branch::query()->create([
            'code' => 'NORTH',
            'name' => 'North Branch',
            'is_active' => true,
        ]);
        $department = Department::query()->create([
            'branch_id' => $branch->id,
            'name' => 'People Operations',
            'is_active' => true,
        ]);
        $designation = Designation::query()->create([
            'name' => 'HR Officer',
            'is_active' => true,
        ]);

        return Employee::query()->create([
            'employee_code' => 'EMP-001',
            'full_name' => 'Photo Test Employee',
            'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]);
    }

    private function pngUpload(string $name = 'employee.png'): UploadedFile
    {
        $contents = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScL+nAAAAABJRU5ErkJggg==',
            true,
        );

        $this->assertIsString($contents);

        return UploadedFile::fake()->createWithContent($name, $contents);
    }
}
