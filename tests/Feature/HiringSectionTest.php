<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HiringSectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_hiring_tabs_search_filter_and_sort_work_with_branch_and_sensitive_scoping(): void
    {
        [$north, $northDept, $engineer] = $this->createOrg('NORTH', 'Software Engineer');
        [$south, $southDept, $analyst] = $this->createOrg('SOUTH', 'Data Analyst');

        $hrAdmin = $this->userWithRole('hr-admin', $north);
        $hrAdmin->branches()->attach($south);

        $alice = Candidate::query()->create([
            'branch_id' => $north->id,
            'department_id' => $northDept->id,
            'designation_id' => $engineer->id,
            'full_name' => 'Alice Tariq',
            'email' => 'alice@example.test',
            'applied_on' => '2026-12-01',
            'status' => 'applied',
        ]);
        $bilal = Candidate::query()->create([
            'branch_id' => $south->id,
            'department_id' => $southDept->id,
            'designation_id' => $analyst->id,
            'full_name' => 'Bilal Raza',
            'email' => 'bilal@example.test',
            'applied_on' => '2026-12-10',
            'status' => 'offer',
        ]);

        // Search by name
        $this->actingAs($hrAdmin)
            ->get(route('hiring.index', ['tab' => 'candidates', 'search' => 'Alice']))
            ->assertOk()
            ->assertSee('Alice Tariq')
            ->assertDontSee('Bilal Raza');

        // Search by candidate code
        $code = 'CAND-'.str_pad((string) $bilal->id, 4, '0', STR_PAD_LEFT);
        $this->actingAs($hrAdmin)
            ->get(route('hiring.index', ['search' => $code]))
            ->assertOk()
            ->assertSee('Bilal Raza')
            ->assertDontSee('Alice Tariq');

        // Search by encrypted email (allowed with hiring.sensitive.view)
        $this->actingAs($hrAdmin)
            ->get(route('hiring.index', ['search' => 'alice@example.test']))
            ->assertOk()
            ->assertSee('Alice Tariq')
            ->assertDontSee('Bilal Raza');

        // Filter by branch and status
        $this->actingAs($hrAdmin)
            ->get(route('hiring.index', ['branch_id' => $south->id, 'status' => 'offer']))
            ->assertOk()
            ->assertSee('Bilal Raza')
            ->assertDontSee('Alice Tariq');

        // Sort by name A-Z
        $this->actingAs($hrAdmin)
            ->get(route('hiring.index', ['sort' => 'name']))
            ->assertOk()
            ->assertSeeInOrder(['Alice Tariq', 'Bilal Raza']);

        // Budgets tab hides candidate table
        $this->actingAs($hrAdmin)
            ->get(route('hiring.index', ['tab' => 'budgets']))
            ->assertOk()
            ->assertSee('Hiring budgets')
            ->assertDontSee('Alice Tariq');

        // User without hiring.sensitive.view cannot probe email via search
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['hiring.view']);
        $viewer->branches()->attach($north);

        $this->actingAs($viewer)
            ->get(route('hiring.index', ['search' => 'alice@example.test']))
            ->assertOk()
            ->assertDontSee('Alice Tariq');
    }

    public function test_candidate_detail_drawer_and_update_enforce_permissions_and_branch_scope(): void
    {
        [$north, $northDept, $engineer] = $this->createOrg('NORTH', 'Software Engineer');
        [$south, $southDept, $analyst] = $this->createOrg('SOUTH', 'Data Analyst');

        $northAdmin = $this->userWithRole('hr-admin', $north);
        $northManager = $this->userWithRole('branch-manager', $north);
        $northManager->givePermissionTo('hiring.manage');

        $northCandidate = Candidate::query()->create([
            'branch_id' => $north->id,
            'department_id' => $northDept->id,
            'designation_id' => $engineer->id,
            'full_name' => 'Zara Khan',
            'applied_on' => '2026-12-05',
            'status' => 'screening',
        ]);
        $southCandidate = Candidate::query()->create([
            'branch_id' => $south->id,
            'department_id' => $southDept->id,
            'designation_id' => $analyst->id,
            'full_name' => 'South Candidate',
            'applied_on' => '2026-12-05',
            'status' => 'applied',
        ]);

        $this->actingAs($northManager)
            ->get(route('hiring.candidates.show', $northCandidate))
            ->assertOk()
            ->assertSee('Zara Khan');

        $this->actingAs($northManager)
            ->get(route('hiring.candidates.show', $southCandidate))
            ->assertNotFound();

        $this->actingAs($northAdmin)
            ->patch(route('hiring.candidates.update', $northCandidate), [
                'branch_id' => $north->id,
                'department_id' => $northDept->id,
                'designation_id' => $engineer->id,
                'full_name' => 'Zara Khan Updated',
                'applied_on' => '2026-12-06',
                'source' => 'LinkedIn',
                'email' => 'zara@example.test',
            ])
            ->assertRedirect();

        $this->assertSame('Zara Khan Updated', $northCandidate->fresh()->full_name);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'hiring.candidate_updated',
            'subject_id' => $northCandidate->id,
        ]);
    }

    public function test_bulk_stage_update_is_branch_scoped_audited_and_skips_converted_candidates(): void
    {
        [$north, $northDept, $engineer] = $this->createOrg('NORTH', 'Software Engineer');
        [$south, $southDept, $analyst] = $this->createOrg('SOUTH', 'Data Analyst');

        $northAdmin = $this->userWithRole('hr-admin', $north);
        $northManager = $this->userWithRole('branch-manager', $north);
        $northManager->givePermissionTo('hiring.manage');

        $c1 = Candidate::query()->create([
            'branch_id' => $north->id,
            'department_id' => $northDept->id,
            'designation_id' => $engineer->id,
            'full_name' => 'Bulk One',
            'applied_on' => '2026-12-01',
            'status' => 'applied',
        ]);
        $c2 = Candidate::query()->create([
            'branch_id' => $north->id,
            'department_id' => $northDept->id,
            'designation_id' => $engineer->id,
            'full_name' => 'Bulk Two',
            'applied_on' => '2026-12-02',
            'status' => 'screening',
        ]);
        $employee = Employee::query()->create([
            'employee_code' => 'EMP-900',
            'full_name' => 'Already Hired',
            'joining_date' => '2026-12-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $north->id,
            'department_id' => $northDept->id,
            'designation_id' => $engineer->id,
        ]);
        $converted = Candidate::query()->create([
            'branch_id' => $north->id,
            'department_id' => $northDept->id,
            'designation_id' => $engineer->id,
            'full_name' => 'Already Hired',
            'applied_on' => '2026-11-20',
            'status' => 'hired',
            'converted_employee_id' => $employee->id,
        ]);
        $southCandidate = Candidate::query()->create([
            'branch_id' => $south->id,
            'department_id' => $southDept->id,
            'designation_id' => $analyst->id,
            'full_name' => 'Out Of Scope',
            'applied_on' => '2026-12-03',
            'status' => 'applied',
        ]);

        // Including an out-of-branch candidate returns 404 and updates nothing
        $this->actingAs($northManager)
            ->post(route('hiring.candidates.bulk'), [
                'candidate_ids' => [$c1->id, $southCandidate->id],
                'status' => 'interview',
            ])
            ->assertNotFound();
        $this->assertSame('applied', $c1->fresh()->status);

        // Bulk update valid + converted candidate skips converted and updates valid ones
        $this->actingAs($northAdmin)
            ->post(route('hiring.candidates.bulk'), [
                'candidate_ids' => [$c1->id, $c2->id, $converted->id],
                'status' => 'interview',
            ])
            ->assertRedirect()
            ->assertSessionHas('toast.tone', 'warning');

        $this->assertSame('interview', $c1->fresh()->status);
        $this->assertSame('interview', $c2->fresh()->status);
        $this->assertSame('hired', $converted->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'hiring.candidate_status_changed',
            'subject_id' => $c1->id,
        ]);
    }

    public function test_csv_export_respects_filters_selection_sensitive_permissions_and_formula_safety(): void
    {
        [$branch, $dept, $designation] = $this->createOrg('NORTH', 'Software Engineer');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);

        $formulaCand = Candidate::query()->create([
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'designation_id' => $designation->id,
            'full_name' => '=CMD("calc")',
            'email' => 'formula@example.test',
            'applied_on' => '2026-12-01',
            'status' => 'applied',
        ]);
        $normalCand = Candidate::query()->create([
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'designation_id' => $designation->id,
            'full_name' => 'Sana Malik',
            'email' => 'sana@example.test',
            'applied_on' => '2026-12-02',
            'status' => 'offer',
        ]);

        // Export with sensitive permission and selected IDs
        $response = $this->actingAs($hrAdmin)
            ->get(route('hiring.candidates.export', ['ids' => $formulaCand->id]));
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=CMD(\"\"calc\"\")", $csv);
        $this->assertStringContainsString('formula@example.test', $csv);
        $this->assertStringNotContainsString('Sana Malik', $csv);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'hiring.candidates_exported',
            'actor_id' => $hrAdmin->id,
        ]);

        // Export without sensitive permission omits email column
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['hiring.view']);
        $viewer->branches()->attach($branch);

        $viewerCsv = $this->actingAs($viewer)
            ->get(route('hiring.candidates.export', ['status' => 'offer']))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Sana Malik', $viewerCsv);
        $this->assertStringNotContainsString('sana@example.test', $viewerCsv);
        $this->assertStringNotContainsString('Email', $viewerCsv);
    }

    /**
     * @return array{Branch, Department, Designation}
     */
    private function createOrg(string $code, string $designationName): array
    {
        $branch = Branch::query()->create(['code' => $code, 'name' => "{$code} Branch", 'is_active' => true]);
        $department = Department::query()->create([
            'branch_id' => $branch->id,
            'name' => 'Operations',
            'is_active' => true,
        ]);
        $designation = Designation::query()->create(['name' => $designationName, 'is_active' => true]);

        return [$branch, $department, $designation];
    }

    private function userWithRole(string $role, Branch $branch): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($branch);

        return $user;
    }
}
