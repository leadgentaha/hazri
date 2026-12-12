<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeCompensationRecord;
use App\Models\EmployeeLetter;
use App\Models\HiringBudget;
use App\Models\HiringBudgetExpense;
use App\Models\HrLetterTemplate;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HiringAndLettersWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('employee_private');
    }

    public function test_candidate_data_documents_interviews_and_employee_conversion_keep_private_history(): void
    {
        [$branch, $department, $designation] = $this->createOrganization('NORTH');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);

        $this->actingAs($hrAdmin)
            ->post(route('hiring.candidates.store'), [
                'branch_id' => $branch->id,
                'department_id' => $department->id,
                'designation_id' => $designation->id,
                'full_name' => 'Candidate North',
                'email' => 'candidate@example.test',
                'phone' => '03001234567',
                'applied_on' => '2026-12-01',
                'source' => 'Referral',
                'experience_years' => '4.50',
                'expected_salary' => '125000.00',
                'currency_code' => 'pkr',
                'notes' => 'Private hiring notes',
            ])
            ->assertRedirect();
        $candidate = Candidate::query()->firstOrFail();
        $storedCandidate = DB::table('candidates')->where('id', $candidate->id)->first();
        $this->assertStringNotContainsString('candidate@example.test', $storedCandidate->email);
        $this->assertStringNotContainsString('03001234567', $storedCandidate->phone);
        $this->assertStringNotContainsString('125000.00', $storedCandidate->expected_salary);
        $this->assertStringNotContainsString('Private hiring notes', $storedCandidate->notes);

        $this->actingAs($hrAdmin)
            ->post(route('hiring.candidates.interviews.store', $candidate), [
                'stage' => 'Technical interview',
                'scheduled_at' => '2026-12-05 10:00',
                'rating' => '4',
                'outcome' => 'pass',
                'notes' => 'Interview notes remain private.',
            ])
            ->assertRedirect();
        $interview = $candidate->interviews()->firstOrFail();
        $storedInterviewNotes = DB::table('candidate_interviews')->where('id', $interview->id)->value('notes');
        $this->assertIsString($storedInterviewNotes);
        $this->assertStringNotContainsString('Interview notes remain private.', $storedInterviewNotes);

        $this->actingAs($hrAdmin)
            ->post(route('hiring.candidates.documents.store', $candidate), [
                'category' => 'CV',
                'file' => UploadedFile::fake()->createWithContent('candidate-cv.pdf', '%PDF-1.7 candidate CV'),
            ])
            ->assertRedirect();
        $document = $candidate->documents()->firstOrFail();
        Storage::disk('employee_private')->assertExists($document->storage_path);
        $this->assertStringStartsWith('hiring/'.$candidate->id.'/', $document->storage_path);

        $this->actingAs($hrAdmin)
            ->patch(route('hiring.candidates.status', $candidate), ['status' => 'offer'])
            ->assertRedirect();
        $this->actingAs($hrAdmin)
            ->post(route('hiring.candidates.convert', $candidate), [
                'employee_code' => 'H-001',
                'joining_date' => '2027-01-01',
                'employment_type' => 'Full-time',
            ])
            ->assertRedirect();
        $employee = Employee::query()->where('employee_code', 'H-001')->firstOrFail();
        $this->assertSame($employee->id, $candidate->fresh()->converted_employee_id);
        $this->assertSame('hired', $candidate->fresh()->status);
        $this->assertSame('candidate@example.test', $employee->email);
        $this->assertDatabaseHas('employee_employment_events', [
            'employee_id' => $employee->id,
            'event_type' => 'hired',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'hiring.candidate_converted',
            'subject_id' => $candidate->id,
        ]);
    }

    public function test_candidates_are_branch_scoped_and_sensitive_fields_require_their_permission(): void
    {
        [$north, $northDepartment, $northDesignation] = $this->createOrganization('NORTH');
        [$south] = $this->createOrganization('SOUTH');
        $manager = $this->userWithRole('branch-manager', $north);
        $role = Role::query()->where('name', 'branch-manager')->firstOrFail();
        $role->givePermissionTo('hiring.manage');
        $manager->unsetRelation('roles');

        $this->actingAs($manager)
            ->post(route('hiring.candidates.store'), [
                'branch_id' => $south->id,
                'designation_id' => $northDesignation->id,
                'full_name' => 'Out of scope candidate',
                'applied_on' => '2026-12-01',
            ])
            ->assertNotFound();

        $this->actingAs($manager)
            ->post(route('hiring.candidates.store'), [
                'branch_id' => $north->id,
                'department_id' => $northDepartment->id,
                'designation_id' => $northDesignation->id,
                'full_name' => 'North Candidate',
                'email' => 'should-not-be-saved@example.test',
                'applied_on' => '2026-12-01',
            ])
            ->assertForbidden();
        $this->assertDatabaseCount('candidates', 0);
    }

    public function test_hiring_budget_approval_and_expense_ledger_track_committed_and_actual_values(): void
    {
        [$branch, $department] = $this->createOrganization('NORTH');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);

        $this->actingAs($hrAdmin)
            ->post(route('hiring.budgets.store'), [
                'branch_id' => $branch->id,
                'department_id' => $department->id,
                'period_starts_on' => '2027-01-01',
                'period_ends_on' => '2027-03-31',
                'requested_amount' => '50000.00',
                'currency_code' => 'PKR',
                'notes' => 'Quarterly recruitment budget.',
            ])
            ->assertRedirect();
        $budget = HiringBudget::query()->firstOrFail();

        $this->actingAs($hrAdmin)
            ->post(route('hiring.budgets.decision', $budget), [
                'decision' => 'approved',
                'approved_amount' => '45000.00',
            ])
            ->assertRedirect();
        $this->assertSame('approved', $budget->fresh()->status);

        $this->actingAs($hrAdmin)
            ->post(route('hiring.budgets.expenses.store', $budget), [
                'entry_type' => 'committed',
                'category' => 'Job advertisement',
                'amount' => '5000.00',
                'incurred_on' => '2027-01-05',
                'notes' => 'Vendor quote.',
            ])
            ->assertRedirect();
        $expense = HiringBudgetExpense::query()->firstOrFail();
        $this->actingAs($hrAdmin)
            ->post(route('hiring.budgets.expenses.decision', [$budget, $expense]), ['decision' => 'approved'])
            ->assertRedirect();

        $this->actingAs($hrAdmin)
            ->get(route('hiring.index'))
            ->assertOk()
            ->assertSee('45,000.00 budget')
            ->assertSee('5,000.00 committed');
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'hiring_budget.expense_approved',
            'subject_id' => $expense->id,
        ]);
    }

    public function test_letter_template_index_renders_supported_placeholders_literally(): void
    {
        [$branch] = $this->createOrganization('NORTH');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);

        $this->actingAs($hrAdmin)
            ->get(route('letters.index'))
            ->assertOk()
            ->assertSee('<code>{{employee_name}}</code>', false)
            ->assertSee('<code>{{salary}}</code>', false);
    }

    public function test_letter_templates_are_versioned_snapshotted_encrypted_and_revocable(): void
    {
        [$branch, , , $employee] = $this->createOrganization('NORTH');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);

        $this->actingAs($hrAdmin)
            ->post(route('letters.templates.store'), [
                'name' => 'Experience confirmation',
                'letter_type' => 'experience',
                'body' => "To whom it may concern,\n{{employee_name}} ({{employee_code}}) worked as {{designation}}.",
                'signatory_name' => 'Taha Faisal',
                'signatory_title' => 'HR Manager',
            ])
            ->assertRedirect();
        $template = HrLetterTemplate::query()->firstOrFail();

        $this->actingAs($hrAdmin)
            ->post(route('letters.issue'), [
                'employee_id' => $employee->id,
                'template_id' => $template->id,
                'document_number' => 'EXP-2026-001',
                'issued_on' => '2026-12-08',
            ])
            ->assertRedirect();
        $letter = EmployeeLetter::query()->firstOrFail();
        $storedBody = DB::table('employee_letters')->where('id', $letter->id)->value('rendered_body');
        $this->assertIsString($storedBody);
        $this->assertStringNotContainsString('NORTH Employee', $storedBody);
        $this->assertStringContainsString('NORTH Employee', $letter->rendered_body);
        $this->assertSame(1, $letter->template_version);

        $this->actingAs($hrAdmin)
            ->get(route('letters.print', $letter))
            ->assertOk()
            ->assertSee('NORTH Employee');
        $this->actingAs($hrAdmin)
            ->get(route('letters.pdf', $letter))
            ->assertOk()
            ->assertDownload('EXP-2026-001.pdf');
        $this->actingAs($hrAdmin)
            ->post(route('letters.revoke', $letter), ['reason' => 'Issued in error.'])
            ->assertRedirect();
        $this->assertSame('revoked', $letter->fresh()->status);
        $this->assertSame('Issued in error.', $letter->fresh()->revocation_reason);
        $this->actingAs($hrAdmin)->get(route('letters.print', $letter))->assertNotFound();
    }

    public function test_salary_letter_print_and_pdf_require_salary_view_and_print_permissions(): void
    {
        [$branch, , , $employee] = $this->createOrganization('NORTH');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);
        EmployeeCompensationRecord::query()->create([
            'employee_id' => $employee->id,
            'basic_salary' => '125000.00',
            'currency_code' => 'PKR',
            'allowances' => [],
            'effective_from' => '2026-01-01',
            'created_by' => $hrAdmin->id,
        ]);
        $this->actingAs($hrAdmin)->post(route('letters.templates.store'), [
            'name' => 'Salary confirmation',
            'letter_type' => 'salary',
            'body' => 'Current salary: {{salary}} {{currency_code}}',
            'signatory_name' => 'Taha Faisal',
            'signatory_title' => 'HR Manager',
        ])->assertRedirect();
        $template = HrLetterTemplate::query()->firstOrFail();
        $this->actingAs($hrAdmin)->post(route('letters.issue'), [
            'employee_id' => $employee->id,
            'template_id' => $template->id,
            'document_number' => 'SAL-2026-001',
            'issued_on' => '2026-12-08',
        ])->assertRedirect();
        $letter = EmployeeLetter::query()->firstOrFail();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['letters.download']);
        $viewer->branches()->attach($branch);

        $this->actingAs($viewer)->get(route('letters.print', $letter))->assertForbidden();
        $this->actingAs($viewer)->get(route('letters.pdf', $letter))->assertForbidden();
    }

    /**
     * @return array{Branch, Department, Designation, Employee}
     */
    private function createOrganization(string $code): array
    {
        $branch = Branch::query()->create(['code' => $code, 'name' => "{$code} Branch", 'is_active' => true]);
        $department = Department::query()->create([
            'branch_id' => $branch->id,
            'name' => 'Operations',
            'is_active' => true,
        ]);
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
