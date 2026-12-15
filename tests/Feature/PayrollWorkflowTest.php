<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PayrollWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_manual_components_require_balanced_totals_and_payroll_uses_separate_approvals(): void
    {
        [$branch, $employee] = $this->createOrganization('NORTH');
        $creator = $this->payrollUser($branch);
        $reviewer = $this->payrollUser($branch);
        $approver = $this->payrollUser($branch);
        $finalizer = $this->payrollUser($branch);
        $payer = $this->payrollUser($branch);

        $this->actingAs($creator)->post(route('payroll.runs.store'), [
            'branch_id' => $branch->id,
            'period_starts_on' => '2026-12-01',
            'period_ends_on' => '2026-12-31',
        ])->assertRedirect();
        $run = PayrollRun::query()->firstOrFail();
        $auditor = User::factory()->create();
        $auditor->assignRole('read-only-auditor');
        $auditor->branches()->attach($branch);
        $this->actingAs($auditor)->get(route('payroll.runs.show', $run))->assertForbidden();

        $this->actingAs($creator)->post(route('payroll.items.store', $run), [
            'employee_code' => $employee->employee_code,
            'currency_code' => 'PKR',
        ])->assertRedirect();
        $this->actingAs($creator)->get(route('payroll.runs.show', $run))
            ->assertOk()->assertSee($employee->employee_code);
        $item = PayrollItem::query()->firstOrFail();
        $storedEmployeeSnapshot = DB::table('payroll_items')->where('id', $item->id)->value('employee_snapshot');
        $this->assertIsString($storedEmployeeSnapshot);
        $this->assertStringNotContainsString($employee->full_name, $storedEmployeeSnapshot);
        $employee->update(['full_name' => 'Renamed North Employee']);
        $this->actingAs($creator)->get(route('payroll.runs.show', $run))
            ->assertOk()->assertSee('NORTH Employee')->assertDontSee('Renamed North Employee');
        $this->actingAs($creator)->post(route('payroll.items.store', $run), [
            'employee_code' => $employee->employee_code,
            'currency_code' => 'PKR',
        ])->assertSessionHasErrors('employee_code');

        $this->actingAs($creator)->post(route('payroll.components.store', [$run, $item]), [
            'component_type' => 'earning',
            'name' => 'Manually entered base pay',
            'amount' => '100000.25',
        ])->assertRedirect();
        $this->actingAs($creator)->post(route('payroll.components.store', [$run, $item]), [
            'component_type' => 'deduction',
            'name' => 'Manually verified deduction',
            'amount' => '100000.26',
        ])->assertSessionHasErrors('amount', null, 'item'.$item->id);
        $this->assertSame('100000.25', $item->fresh()->earnings_total);
        $this->assertSame('0.00', $item->fresh()->deductions_total);

        $this->actingAs($creator)->post(route('payroll.runs.transition', [$run, 'review']))
            ->assertForbidden();
        $this->actingAs($reviewer)->post(route('payroll.runs.transition', [$run, 'review']))
            ->assertRedirect();
        $this->actingAs($reviewer)->post(route('payroll.runs.transition', [$run, 'approve']))
            ->assertForbidden();
        $this->actingAs($approver)->post(route('payroll.runs.transition', [$run, 'approve']))
            ->assertRedirect();
        $this->actingAs($finalizer)->post(route('payroll.runs.transition', [$run, 'finalize']))
            ->assertRedirect();
        $this->assertSame('finalized', $run->fresh()->status);

        $this->actingAs($creator)->post(route('payroll.adjustments.store', [$run, $item]), [
            'amount' => '250.00',
            'reason' => 'Manual correction after finalization.',
        ])->assertRedirect();
        $this->assertSame('100000.25', $item->fresh()->net_total);
        $this->assertDatabaseHas('payroll_adjustments', [
            'payroll_item_id' => $item->id,
            'amount' => '250.00',
        ]);

        $this->actingAs($creator)->get(route('payroll.slip', [$run, $item]))
            ->assertOk()
            ->assertDownload('payslip-NORTH-001-2026-12-01.pdf');
        $this->actingAs($payer)->post(route('payroll.runs.transition', [$run, 'paid']), [
            'paid_on' => '2027-01-05',
        ])->assertRedirect();
        $this->assertSame('paid', $run->fresh()->status);
    }

    public function test_payroll_is_branch_scoped_and_duplicate_periods_are_rejected(): void
    {
        [$north] = $this->createOrganization('NORTH');
        [$south] = $this->createOrganization('SOUTH');
        $manager = $this->payrollUser($north);

        $this->actingAs($manager)->post(route('payroll.runs.store'), [
            'branch_id' => $south->id,
            'period_starts_on' => '2026-12-01',
            'period_ends_on' => '2026-12-31',
        ])->assertNotFound();
        $this->actingAs($manager)->post(route('payroll.runs.store'), [
            'branch_id' => $north->id,
            'period_starts_on' => '2026-12-01',
            'period_ends_on' => '2026-12-31',
        ])->assertRedirect();
        $this->actingAs($manager)->post(route('payroll.runs.store'), [
            'branch_id' => $north->id,
            'period_starts_on' => '2026-12-01',
            'period_ends_on' => '2026-12-31',
        ])->assertSessionHasErrors('period_starts_on');
        $this->assertDatabaseCount('payroll_runs', 1);
    }

    /**
     * @return array{Branch, Employee}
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

        return [$branch, $employee];
    }

    private function payrollUser(Branch $branch): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::query()->where('name', 'payroll-officer')->firstOrFail());
        $user->branches()->attach($branch);

        return $user;
    }
}
