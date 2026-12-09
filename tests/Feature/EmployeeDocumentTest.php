<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('employee_private');
    }

    public function test_hr_admin_can_upload_view_download_and_archive_a_private_employee_document(): void
    {
        $admin = $this->createHrAdmin();
        $employee = $this->createEmployee();
        $file = $this->pdfUpload();

        $this->actingAs($admin)
            ->post(route('employees.documents.store', $employee), [
                'category' => ' Employment contract ',
                'file' => $file,
            ])
            ->assertRedirect(route('employees.show', $employee))
            ->assertSessionHas('status', 'Employee document uploaded.');

        $document = EmployeeDocument::query()->firstOrFail();
        $this->assertSame('Employment contract', $document->category);
        $this->assertSame('offer.pdf', $document->original_name);
        $this->assertSame($admin->id, $document->uploaded_by);
        $this->assertMatchesRegularExpression(
            '#^'.$employee->id.'/[a-f0-9-]{36}\.pdf$#',
            $document->storage_path,
        );
        Storage::disk('employee_private')->assertExists($document->storage_path);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.document.uploaded',
            'subject_type' => EmployeeDocument::class,
            'subject_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->get(route('employees.show', $employee))
            ->assertOk()
            ->assertSee('Employee documents')
            ->assertSee('offer.pdf')
            ->assertDontSee($document->storage_path);

        $downloadResponse = $this->actingAs($admin)
            ->get(route('employees.documents.download', [$employee, $document]));
        $downloadResponse
            ->assertOk()
            ->assertDownload('offer.pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $downloadResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $downloadResponse->headers->get('Cache-Control'));

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.document.downloaded',
            'subject_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->patch(route('employees.documents.archive', [$employee, $document]))
            ->assertRedirect(route('employees.show', $employee));

        $this->assertNotNull($document->fresh()->archived_at);
        Storage::disk('employee_private')->assertExists($document->storage_path);
        $this->actingAs($admin)
            ->get(route('employees.documents.download', [$employee, $document]))
            ->assertNotFound();
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.document.archived',
            'subject_id' => $document->id,
        ]);
    }

    public function test_upload_rejects_mismatched_extensions_and_unapproved_file_types(): void
    {
        $admin = $this->createHrAdmin();
        $employee = $this->createEmployee();

        $this->actingAs($admin)
            ->post(route('employees.documents.store', $employee), [
                'category' => 'Other',
                'file' => UploadedFile::fake()->createWithContent(
                    'oversized.pdf',
                    "%PDF-1.4\n".str_repeat('x', 10 * 1024 * 1024),
                ),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($admin)
            ->post(route('employees.documents.store', $employee), [
                'category' => 'Other',
                'file' => $this->pdfUpload('contract.php'),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($admin)
            ->post(route('employees.documents.store', $employee), [
                'category' => 'Other',
                'file' => UploadedFile::fake()->createWithContent('script.php', '<?php echo "no";'),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('employee_documents', 0);
    }

    public function test_document_download_requires_permission_and_employee_branch_scope(): void
    {
        $employee = $this->createEmployee('SOUTH');
        $northEmployee = $this->createEmployee('NORTH');
        $document = EmployeeDocument::query()->create([
            'employee_id' => $employee->id,
            'category' => 'Other',
            'original_name' => 'private.pdf',
            'storage_path' => $employee->id.'/private.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 12,
        ]);
        Storage::disk('employee_private')->put($document->storage_path, '%PDF-private');

        $manager = User::factory()->create();
        $manager->assignRole('branch-manager');
        $manager->branches()->attach($employee->branch);

        $this->actingAs($manager)
            ->get(route('employees.documents.download', [$employee, $document]))
            ->assertForbidden();
        $this->actingAs($manager)
            ->get(route('employees.show', $employee))
            ->assertOk()
            ->assertDontSee('Employee documents');

        $auditor = User::factory()->create();
        $auditor->assignRole('read-only-auditor');
        $auditor->branches()->attach($employee->branch);

        $this->actingAs($auditor)
            ->get(route('employees.documents.download', [$employee, $document]))
            ->assertForbidden();
        $this->actingAs($auditor)
            ->get(route('employees.show', $employee))
            ->assertOk()
            ->assertDontSee('Employee documents');

        $role = Role::query()->create(['name' => 'scoped-document-viewer', 'guard_name' => 'web']);
        $role->givePermissionTo('employees.documents.view');
        $viewer = User::factory()->create();
        $viewer->assignRole($role);
        $viewer->branches()->attach($northEmployee->branch);

        $this->actingAs($viewer)
            ->get(route('employees.documents.download', [$employee, $document]))
            ->assertNotFound();
    }

    public function test_employee_documents_cannot_be_uploaded_for_an_unassigned_branch(): void
    {
        $employee = $this->createEmployee('SOUTH');
        $northEmployee = $this->createEmployee('NORTH');
        $role = Role::query()->create(['name' => 'scoped-document-manager', 'guard_name' => 'web']);
        $role->givePermissionTo('employees.documents.manage');
        $manager = User::factory()->create();
        $manager->assignRole($role);
        $manager->branches()->attach($northEmployee->branch);

        $this->actingAs($manager)
            ->post(route('employees.documents.store', $employee), [
                'category' => 'Other',
                'file' => $this->pdfUpload(),
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('employee_documents', 0);
    }

    private function createHrAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('hr-admin');

        return $admin;
    }

    private function createEmployee(string $branchCode = 'NORTH'): Employee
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
            'full_name' => 'Document Test Employee',
            'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]);
    }

    private function pdfUpload(string $name = 'offer.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF",
        );
    }
}
