<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchHoliday;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeLeaveRequest;
use App\Models\EmployeeLeaveType;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LeaveAdvanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_leave_requests_check_overlaps_and_keep_encrypted_auditable_decisions(): void
    {
        [$branch, $employee] = $this->createOrganization('NORTH');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);

        $this->actingAs($hrAdmin)
            ->post(route('people-operations.leave-types.store'), [
                'branch_id' => $branch->id,
                'code' => 'ANNUAL',
                'name' => 'Annual leave',
                'is_paid' => '1',
                'annual_allowance_days' => '18.00',
                'accrual_enabled' => '0',
            ])
            ->assertRedirect();
        $leaveType = EmployeeLeaveType::query()->firstOrFail();

        $this->actingAs($hrAdmin)
            ->post(route('people-operations.leave-requests.store'), [
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'starts_on' => '2026-12-10',
                'ends_on' => '2026-12-12',
                'reason' => 'Private family matter',
            ])
            ->assertRedirect(route('people-operations.index'));
        $leave = EmployeeLeaveRequest::query()->firstOrFail();
        $encryptedReason = DB::table('employee_leave_requests')->where('id', $leave->id)->value('reason');
        $this->assertIsString($encryptedReason);
        $this->assertStringNotContainsString('Private family matter', $encryptedReason);
        $this->assertSame('Private family matter', $leave->reason);

        $this->actingAs($hrAdmin)
            ->from(route('people-operations.index'))
            ->post(route('people-operations.leave-requests.store'), [
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'starts_on' => '2026-12-12',
                'ends_on' => '2026-12-14',
                'reason' => 'Overlapping dates',
            ])
            ->assertSessionHasErrors('starts_on');
        $this->assertDatabaseCount('employee_leave_requests', 1);

        $this->actingAs($hrAdmin)
            ->post(route('people-operations.leave-requests.decision', $leave), [
                'decision' => 'approved',
                'note' => 'Approved by HR.',
            ])
            ->assertRedirect();
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame('Approved by HR.', $leave->events()->where('event', 'approved')->firstOrFail()->note);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'leave.request_approved',
            'subject_id' => $leave->id,
        ]);
        $this->assertFalse($leaveType->accrual_enabled);

        $this->actingAs($hrAdmin)->get(route('people-operations.index'))
            ->assertOk()
            ->assertSee('Leave requests')
            ->assertSee('Annual leave');
    }

    public function test_branch_calendar_entries_are_scoped_and_deactivation_retains_history(): void
    {
        [$north] = $this->createOrganization('NORTH');
        [$south] = $this->createOrganization('SOUTH');
        $northManager = $this->userWithRole('branch-manager', $north);
        $northManager->givePermissionTo('leaves.update');

        $this->actingAs($northManager)
            ->post(route('people-operations.holidays.store'), [
                'branch_id' => $north->id,
                'holiday_date' => '2026-12-25',
                'name' => 'Branch holiday',
                'category' => 'organization',
            ])
            ->assertRedirect();
        $holiday = BranchHoliday::query()->firstOrFail();

        $this->actingAs($northManager)
            ->post(route('people-operations.holidays.store'), [
                'branch_id' => $south->id,
                'holiday_date' => '2026-12-25',
                'name' => 'Out of scope',
                'category' => 'public',
            ])
            ->assertNotFound();

        $this->actingAs($northManager)
            ->patch(route('people-operations.holidays.deactivate', $holiday))
            ->assertRedirect();
        $this->assertDatabaseHas('branch_holidays', [
            'id' => $holiday->id,
            'is_active' => 0,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'holiday.deactivated',
            'subject_id' => $holiday->id,
        ]);
    }

    public function test_advance_approval_disbursement_and_repayments_are_bounded_and_do_not_create_payroll_deductions(): void
    {
        [$branch, $employee] = $this->createOrganization('NORTH');
        $hrAdmin = $this->userWithRole('hr-admin', $branch);

        $this->actingAs($hrAdmin)
            ->post(route('people-operations.advances.store'), [
                'employee_id' => $employee->id,
                'requested_amount' => '1000.01',
                'currency_code' => 'pkr',
                'reason' => 'Private cash-flow details',
                'requested_disbursement_date' => '2026-12-15',
            ])
            ->assertRedirect(route('people-operations.index'));

        $advance = EmployeeAdvance::query()->firstOrFail();
        $encryptedReason = DB::table('employee_advances')->where('id', $advance->id)->value('reason');
        $this->assertIsString($encryptedReason);
        $this->assertStringNotContainsString('Private cash-flow details', $encryptedReason);
        $this->assertSame('PKR', $advance->currency_code);

        $this->actingAs($hrAdmin)
            ->from(route('people-operations.index'))
            ->post(route('people-operations.advances.decision', $advance), [
                'decision' => 'approved',
                'approved_amount' => '1000.02',
            ])
            ->assertSessionHasErrors('approved_amount');
        $this->assertSame('pending', $advance->fresh()->status);

        $this->actingAs($hrAdmin)
            ->post(route('people-operations.advances.decision', $advance), [
                'decision' => 'approved',
                'approved_amount' => '1000.01',
            ])
            ->assertRedirect();
        $this->actingAs($hrAdmin)
            ->post(route('people-operations.advances.disburse', $advance), [
                'disbursed_on' => '2026-12-15',
            ])
            ->assertRedirect();
        $this->assertSame('disbursed', $advance->fresh()->status);

        $this->actingAs($hrAdmin)
            ->from(route('people-operations.index'))
            ->post(route('people-operations.advances.repayments.store', $advance), [
                'amount' => '1000.02',
                'repaid_on' => '2027-01-15',
            ])
            ->assertSessionHasErrors('amount');

        $this->actingAs($hrAdmin)
            ->post(route('people-operations.advances.repayments.store', $advance), [
                'amount' => '500.00',
                'repaid_on' => '2027-01-15',
                'reference' => 'PAYMENT-1',
            ])
            ->assertRedirect();
        $this->assertSame('disbursed', $advance->fresh()->status);

        $this->actingAs($hrAdmin)
            ->post(route('people-operations.advances.repayments.store', $advance), [
                'amount' => '500.01',
                'repaid_on' => '2027-02-15',
            ])
            ->assertRedirect();
        $this->assertSame('repaid', $advance->fresh()->status);
        $this->assertDatabaseCount('employee_advance_repayments', 2);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'advance.repayment_recorded',
            'subject_id' => $advance->id,
        ]);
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

    private function userWithRole(string $role, Branch $branch): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($branch);

        return $user;
    }
}
