<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeCompensationRecord;
use App\Models\EmployeeLetter;
use App\Models\HrLetterTemplate;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrLettersSectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_letters_can_be_previewed_auto_numbered_filtered_and_exported(): void
    {
        [$branch, , , $employee] = $this->createEmployee('NORTH');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);

        $this->actingAs($hrAdmin)->post(route('letters.templates.store'), [
            'name' => 'Employment verification',
            'letter_type' => 'employment',
            'body' => 'To whom it may concern, {{employee_name}} ({{employee_code}}) works at {{branch}} ({{document_number}}).',
            'signatory_name' => 'Taha Faisal',
            'signatory_title' => 'HR Manager',
        ])->assertRedirect(route('letters.templates'));

        $template = HrLetterTemplate::query()->firstOrFail();

        $this->actingAs($hrAdmin)
            ->postJson(route('letters.preview'), [
                'employee_id' => $employee->id,
                'template_id' => $template->id,
                'issued_on' => '2026-12-18',
            ])
            ->assertOk()
            ->assertJsonPath('title', 'Employment verification')
            ->assertJsonPath('document_number', 'EMP-'.now()->year.'-0001')
            ->assertJsonPath('contains_salary', false);

        // Issue without providing document_number — should auto-number.
        $this->actingAs($hrAdmin)->post(route('letters.issue'), [
            'employee_id' => $employee->id,
            'template_id' => $template->id,
            'issued_on' => '2026-12-18',
        ])->assertRedirect();

        $letter = EmployeeLetter::query()->firstOrFail();
        $this->assertSame('EMP-'.now()->year.'-0001', $letter->document_number);
        $this->assertStringContainsString('EMP-'.now()->year.'-0001', $letter->rendered_body);

        // Filter on index
        $this->actingAs($hrAdmin)
            ->get(route('letters.index', ['search' => 'NORTH-001', 'status' => 'issued', 'type' => 'employment']))
            ->assertOk()
            ->assertSee($letter->document_number)
            ->assertSee('NORTH Employee');

        // Export CSV
        $response = $this->actingAs($hrAdmin)->get(route('letters.export'));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString($letter->document_number, $csv);
        $this->assertStringContainsString('NORTH Employee', $csv);
    }

    public function test_templates_can_be_versioned_archived_and_restored(): void
    {
        [$branch, , , $employee] = $this->createEmployee('SOUTH');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);

        $this->actingAs($hrAdmin)->post(route('letters.templates.store'), [
            'name' => 'Experience letter',
            'letter_type' => 'experience',
            'body' => 'Version 1 for {{employee_name}}.',
        ])->assertRedirect();

        $v1 = HrLetterTemplate::query()->where('version', 1)->firstOrFail();

        $this->actingAs($hrAdmin)->post(route('letters.templates.store'), [
            'name' => 'Experience letter',
            'letter_type' => 'experience',
            'body' => 'Version 2 for {{employee_name}}.',
        ])->assertRedirect();

        $v2 = HrLetterTemplate::query()->where('version', 2)->firstOrFail();
        $this->assertFalse($v1->fresh()->is_active);
        $this->assertTrue($v2->fresh()->is_active);

        // Archiving hides all versions from issuing.
        $this->actingAs($hrAdmin)
            ->post(route('letters.templates.status', $v2), ['active' => 0])
            ->assertRedirect();
        $this->assertFalse($v2->fresh()->is_active);

        $this->actingAs($hrAdmin)
            ->from(route('letters.index'))
            ->post(route('letters.issue'), [
                'employee_id' => $employee->id,
                'template_id' => $v2->id,
                'issued_on' => '2026-12-18',
            ])
            ->assertSessionHasErrorsIn('issue', ['template_id']);

        // Restoring activates only the newest version.
        $this->actingAs($hrAdmin)
            ->post(route('letters.templates.status', $v2), ['active' => 1])
            ->assertRedirect();
        $this->assertTrue($v2->fresh()->is_active);
        $this->assertFalse($v1->fresh()->is_active);
    }

    public function test_salary_template_preview_requires_salary_permissions(): void
    {
        [$branch, , , $employee] = $this->createEmployee('EAST');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);
        EmployeeCompensationRecord::query()->create([
            'employee_id' => $employee->id,
            'basic_salary' => '95000.00',
            'currency_code' => 'PKR',
            'allowances' => [],
            'effective_from' => '2026-01-01',
            'created_by' => $hrAdmin->id,
        ]);

        $this->actingAs($hrAdmin)->post(route('letters.templates.store'), [
            'name' => 'Salary cert',
            'letter_type' => 'salary',
            'body' => 'Salary: {{currency_code}} {{salary}}',
        ])->assertRedirect();
        $template = HrLetterTemplate::query()->firstOrFail();

        $issuer = User::factory()->create();
        $issuer->givePermissionTo(['letters.view', 'letters.issue']);
        $issuer->branches()->attach($branch);

        $this->actingAs($issuer)
            ->postJson(route('letters.preview'), [
                'employee_id' => $employee->id,
                'template_id' => $template->id,
                'issued_on' => '2026-12-18',
            ])
            ->assertForbidden();
    }

    /**
     * @return array{Branch, Department, Designation, Employee}
     */
    private function createEmployee(string $code): array
    {
        $branch = Branch::query()->create(['code' => $code, 'name' => "{$code} Branch", 'is_active' => true]);
        $department = Department::query()->create(['branch_id' => $branch->id, 'name' => 'Operations', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => "{$code} Officer", 'is_active' => true]);
        $employee = Employee::query()->create([
            'employee_code' => "{$code}-001",
            'full_name' => "{$code} Employee",
            'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]);

        return [$branch, $department, $designation, $employee];
    }

    private function userWithRole(string $role, Branch $branch): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($branch);

        return $user;
    }
}
