<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceStatusOption;
use App\Models\Branch;
use App\Models\BranchHoliday;
use App\Models\BranchPayrollPolicy;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeCompensationRecord;
use App\Models\EmployeeLeaveRequest;
use App\Models\EmployeeLeaveType;
use App\Models\EmployeeShiftAssignment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Shift;
use App\Models\User;
use App\Services\Payroll\AttendancePayrollCalculator;
use App\Support\Toast;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollCalculationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Employee $employee;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        // The December 2026 scenario is calculated after the month has ended.
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00:00'));
        $this->seed(RolePermissionSeeder::class);
        $this->buildDecemberScenario();
    }

    public function test_salary_covers_30_days_with_4_allowed_off_days(): void
    {
        $run = $this->draftRunWithEmployee();
        $item = PayrollItem::query()->firstOrFail();

        $this->actingAs($this->officer)->post(route('payroll.items.calculate', [$run, $item]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $item->refresh();
        $summary = $item->calculation_snapshot;
        // December 2026: 31 days, 1 paid holiday, 4 Sundays with no entry, 3 Dec no entry,
        // 4 Dec marked absent, 14-15 Dec approved leave = 8 off days, 22 worked.
        $this->assertSame(31, $summary['days_in_period']);
        $this->assertSame(22, $summary['worked_days']);
        $this->assertSame(1, $summary['holiday_days']);
        $this->assertSame(8, $summary['off_days']);
        $this->assertSame(1, $summary['marked_off_days']);
        $this->assertSame(2, $summary['leave_days']);
        $this->assertSame(5, $summary['unmarked_off_days']);
        $this->assertSame('4', $summary['allowed_off_days']);
        $this->assertSame('4', $summary['extra_off_days']);
        $this->assertSame(4, $summary['late_count']);
        $this->assertSame(1, $summary['late_deducted_days']);

        // Earnings 30,000 + 3,000. Day rate 30,000 / 30 = 1,000.
        // 4 off days beyond the 4 allowed = 4,000; 4 lates = 1 day = 1,000.
        $this->assertSame('33000.00', $item->earnings_total);
        $this->assertSame('5000.00', $item->deductions_total);
        $this->assertSame('28000.00', $item->net_total);
        $this->assertSame(4, $item->components()->where('source', 'calculated')->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'payroll.calculated', 'subject_id' => $run->id]);

        $this->actingAs($this->officer)->get(route('payroll.runs.show', $run))
            ->assertOk()->assertSee('Recalculate')->assertSee('Off days beyond allowance (4 day(s))')
            ->assertSee('Add manual adjustment');
    }

    public function test_full_month_with_only_the_allowed_sundays_off_has_no_deduction(): void
    {
        AttendanceRecord::query()->whereDate('work_date', '2026-12-04')->delete();
        EmployeeLeaveRequest::query()->delete();
        $status = AttendanceStatusOption::query()->where('code', 'present')->firstOrFail();
        $shift = Shift::query()->firstOrFail();
        foreach (['2026-12-03', '2026-12-04', '2026-12-14', '2026-12-15'] as $date) {
            AttendanceRecord::query()->create([
                'employee_id' => $this->employee->id, 'shift_id' => $shift->id, 'status_option_id' => $status->id,
                'work_date' => $date, 'check_in' => '08:50:00', 'check_out' => '17:00:00', 'workflow_state' => 'reviewed',
            ]);
        }
        $result = app(AttendancePayrollCalculator::class)->calculate(
            $this->employee, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'),
            BranchPayrollPolicy::forBranch($this->branch->id),
        );

        $this->assertSame(4, $result['summary']['off_days']);
        $this->assertSame([], array_values(array_filter(
            $result['deductions'], fn ($line) => str_starts_with($line['name'], 'Off days')
        )));
    }

    public function test_recalculation_keeps_manual_adjustments_and_respects_late_toggle(): void
    {
        $run = $this->draftRunWithEmployee();
        $item = PayrollItem::query()->firstOrFail();
        $this->actingAs($this->officer)->post(route('payroll.components.store', [$run, $item]), [
            'component_type' => 'earning',
            'name' => 'Eid bonus',
            'amount' => '500',
        ])->assertRedirect();

        BranchPayrollPolicy::query()->create([
            ...BranchPayrollPolicy::DEFAULTS,
            'branch_id' => $this->branch->id,
            'late_deduction_enabled' => false,
        ]);
        $this->actingAs($this->officer)->post(route('payroll.runs.calculate', $run))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('payroll.runs.calculate', $run))
            ->assertRedirect()->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame('33500.00', $item->earnings_total);
        $this->assertSame('4000.00', $item->deductions_total);
        $this->assertSame(1, $item->components()->where('source', 'manual')->count());
        $this->assertSame(0, $item->components()->where('name', 'like', 'Late%')->count());
        $this->assertSame(0, $item->calculation_snapshot['late_deducted_days']);
    }

    public function test_days_without_entry_are_only_flagged_when_auto_absent_is_off(): void
    {
        $policy = BranchPayrollPolicy::forBranch($this->branch->id);
        $policy->auto_absent_enabled = false;
        $outcome = app(AttendancePayrollCalculator::class)->attendanceOutcome(
            $this->employee, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'), $policy,
        );

        $this->assertSame(3, $outcome['off_days']);
        $this->assertSame(5, $outcome['unmarked_days']);
    }

    public function test_weekly_off_entries_count_as_off_days_and_days_before_joining_are_unpaid(): void
    {
        foreach (['2026-12-06', '2026-12-13', '2026-12-20', '2026-12-27'] as $sunday) {
            BranchHoliday::query()->create([
                'branch_id' => $this->branch->id, 'holiday_date' => $sunday, 'name' => 'Sunday',
                'category' => 'weekly_off', 'is_active' => true,
            ]);
        }
        $this->employee->update(['joining_date' => '2026-12-10']);

        $outcome = app(AttendancePayrollCalculator::class)->attendanceOutcome(
            $this->employee->refresh(), CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'),
            BranchPayrollPolicy::forBranch($this->branch->id),
        );

        // 1-9 Dec are before joining; from 10 Dec: Sundays 13, 20, 27 and leave 14-15.
        $this->assertSame(9, $outcome['pre_joining_days']);
        $this->assertSame(3, $outcome['weekly_off_days']);
        $this->assertSame(2, $outcome['leave_days']);
        $this->assertSame(5, $outcome['off_days']);
        $this->assertSame(1, $outcome['holiday_days']);
    }

    public function test_calculation_requires_a_full_calendar_month(): void
    {
        $this->actingAs($this->officer)->post(route('payroll.runs.store'), [
            'branch_id' => $this->branch->id,
            'period_starts_on' => '2026-12-01',
            'period_ends_on' => '2026-12-15',
        ])->assertRedirect();
        $run = PayrollRun::query()->firstOrFail();
        $this->actingAs($this->officer)->post(route('payroll.items.store', $run), [
            'employee_code' => $this->employee->employee_code,
            'currency_code' => 'PKR',
        ])->assertRedirect();
        $item = PayrollItem::query()->firstOrFail();

        $this->actingAs($this->officer)->post(route('payroll.items.calculate', [$run, $item]))
            ->assertSessionHasErrors('calculation', null, 'item'.$item->id);
        $this->assertSame(0, $item->components()->count());
    }

    public function test_calculate_all_names_each_failed_employee_with_a_link_and_shows_the_error_on_that_line(): void
    {
        $this->actingAs($this->officer)->post(route('payroll.runs.store'), [
            'branch_id' => $this->branch->id,
            'period_starts_on' => '2026-12-01',
            'period_ends_on' => '2026-12-15',
        ]);
        $run = PayrollRun::query()->firstOrFail();
        $this->actingAs($this->officer)->post(route('payroll.items.store', $run), [
            'employee_code' => $this->employee->employee_code,
            'currency_code' => 'PKR',
        ]);
        $item = PayrollItem::query()->firstOrFail();

        $this->actingAs($this->officer)->from(route('payroll.runs.show', $run))
            ->post(route('payroll.runs.calculate', $run))
            ->assertSessionHas('toast.tone', 'warning')
            ->assertSessionHas('toast.title', '0 calculated · 1 need attention')
            ->assertSessionHasErrors('calculation', null, 'item'.$item->id);
        $this->assertSame(
            route('payroll.runs.show', ['run' => $run, 'page' => 1]).'#item-'.$item->id,
            session('toast.items.0.url'),
        );

        // The error is shown on that employee's line, not in a page-wide list.
        $this->actingAs($this->officer)
            ->withSession($this->storedErrors('item'.$item->id, ['calculation' => ['Calculation needs a full calendar month.']]))
            ->get(route('payroll.runs.show', $run))
            ->assertOk()
            ->assertSeeInOrder(['id="item-'.$item->id.'"', 'role="alert"', 'Calculation needs a full calendar month.'], false);
    }

    public function test_unknown_employee_code_is_a_field_error_not_a_missing_page(): void
    {
        $run = $this->draftRunWithEmployee();

        $this->actingAs($this->officer)->from(route('payroll.runs.show', $run))
            ->post(route('payroll.items.store', $run), ['employee_code' => 'NOPE-404', 'currency_code' => 'PKR'])
            ->assertRedirect(route('payroll.runs.show', $run))
            ->assertSessionHasErrors(['employee_code' => 'No employee with code "NOPE-404" in '.$this->branch->name.'.']);

        $this->actingAs($this->officer)
            ->withSession($this->storedErrors('default', ['employee_code' => ['No employee with code "NOPE-404" in '.$this->branch->name.'.']]))
            ->get(route('payroll.runs.show', $run))
            ->assertOk()
            ->assertSee('aria-invalid="true" aria-describedby="default-employee_code-error"', false)
            ->assertSee('No employee with code &quot;NOPE-404&quot;', false);
    }

    public function test_employee_line_actions_return_to_that_employee(): void
    {
        $run = $this->draftRunWithEmployee();
        $item = PayrollItem::query()->firstOrFail();
        $page = route('payroll.runs.show', ['run' => $run, 'page' => 1]);

        $this->actingAs($this->officer)->from($page)->post(route('payroll.components.store', [$run, $item]), [
            'component_type' => 'earning', 'name' => 'Bonus', 'amount' => '0',
        ])->assertRedirect($page.'#item-'.$item->id)
            ->assertSessionHasErrors('amount', null, 'item'.$item->id);

        $this->actingAs($this->officer)->from($page.'#item-'.$item->id)->post(route('payroll.components.store', [$run, $item]), [
            'component_type' => 'earning', 'name' => 'Bonus', 'amount' => '500',
        ])->assertRedirect($page.'#item-'.$item->id)
            ->assertSessionHas('toast.title', 'Earning added');
    }

    public function test_payroll_pages_explain_rules_from_saved_values_not_fixed_text(): void
    {
        BranchPayrollPolicy::forBranch($this->branch->id)->fill(['daily_rate_divisor' => 26, 'allowed_off_days_per_month' => 2])->save();
        $run = $this->draftRunWithEmployee();

        $this->actingAs($this->officer)->get(route('payroll.index'))->assertOk()
            ->assertDontSee('salary covers 30 days')
            ->assertDontSee('Check the lines before approval');
        $this->actingAs($this->officer)->get(route('payroll.runs.show', $run))->assertOk()
            ->assertDontSee('at basic ÷ 30')
            ->assertSee('day rate = basic ÷ 26')
            ->assertSee('2 off day(s) a month allowed');
    }

    public function test_success_messages_render_as_toasts(): void
    {
        $this->actingAs($this->officer)->post(route('payroll.runs.store'), [
            'branch_id' => $this->branch->id,
            'period_starts_on' => '2026-12-01',
            'period_ends_on' => '2026-12-31',
        ])->assertSessionHas('toast.title', 'Draft period created');

        $this->actingAs($this->officer)->withSession(['toast' => Toast::success('Draft period created', 'Add employees to continue.')])
            ->get(route('payroll.runs.show', PayrollRun::query()->firstOrFail()))
            ->assertOk()
            ->assertSee('data-toast', false)
            ->assertSee('data-autohide', false)
            ->assertSee('Add employees to continue.');
    }

    public function test_calculation_is_blocked_after_the_draft_stage(): void
    {
        $run = $this->draftRunWithEmployee();
        $item = PayrollItem::query()->firstOrFail();
        $run->update(['status' => 'reviewed']);

        $this->actingAs($this->officer)->post(route('payroll.items.calculate', [$run, $item]))->assertNotFound();
        $this->actingAs($this->officer)->from(route('payroll.runs.show', $run))->post(route('payroll.runs.calculate', $run))
            ->assertRedirect(route('payroll.runs.show', $run))
            ->assertSessionHas('toast.tone', 'error')
            ->assertSessionHas('toast.title', 'Not applied: this payroll has changed');
    }

    public function test_only_policy_managers_can_change_payroll_rules(): void
    {
        $payload = [
            'auto_absent_enabled' => '1',
            'off_status_codes' => 'Absent, OFF',
            'lates_per_deducted_day' => 3,
            'allowed_off_days_per_month' => '4',
            'daily_rate_divisor' => 30,
        ];
        $this->actingAs($this->officer)->put(route('payroll.policies.update', $this->branch), $payload)->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('super-admin');
        $this->actingAs($admin)->put(route('payroll.policies.update', $this->branch), [
            ...$payload,
            'allowed_off_days_per_month' => '2.5',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $policy = BranchPayrollPolicy::query()->where('branch_id', $this->branch->id)->firstOrFail();
        $this->assertTrue($policy->auto_absent_enabled);
        $this->assertFalse($policy->late_deduction_enabled);
        $this->assertSame('2.50', $policy->allowed_off_days_per_month);
        $this->assertSame('absent,off', $policy->off_status_codes);
        $this->assertDatabaseHas('audit_logs', ['event' => 'payroll.policy_updated', 'subject_id' => $policy->id]);

        $this->actingAs($admin)->get(route('payroll.rules'))->assertOk()->assertSee('Save rules');
        $this->actingAs($this->officer)->get(route('payroll.rules'))->assertOk()->assertDontSee('Save rules');
    }

    public function test_advance_deduction_is_recorded_as_a_repayment_when_payroll_is_finalized(): void
    {
        $advance = EmployeeAdvance::query()->create([
            'employee_id' => $this->employee->id,
            'branch_id' => $this->branch->id,
            'requested_amount' => '10000.00',
            'approved_amount' => '10000.00',
            'currency_code' => 'PKR',
            'reason' => 'Medical bills',
            'status' => 'disbursed',
            'disbursed_on' => '2026-11-20',
            'submitted_by' => $this->officer->id,
        ]);
        $advance->repayments()->create(['amount' => '2000.00', 'repaid_on' => '2026-11-30', 'recorded_by' => $this->officer->id]);
        $run = $this->draftRunWithEmployee();
        $item = PayrollItem::query()->firstOrFail();
        $this->actingAs($this->officer)->post(route('payroll.items.calculate', [$run, $item]))->assertSessionHasNoErrors();

        $this->actingAs($this->officer)->get(route('payroll.runs.show', $run))
            ->assertOk()->assertSee('PKR 8,000.00 still owed');
        $this->actingAs($this->officer)->post(route('payroll.items.advance-deductions.store', [$run, $item]), [
            'advance_id' => $advance->id, 'amount' => '9000',
        ])->assertSessionHasErrors('amount', null, 'advance'.$advance->id);
        $this->actingAs($this->officer)->post(route('payroll.items.advance-deductions.store', [$run, $item]), [
            'advance_id' => $advance->id, 'amount' => '8000',
        ])->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame('13000.00', $item->deductions_total);
        $this->assertSame(0, $advance->repayments()->where('reference', 'Payroll run #'.$run->id)->count());

        // Review, approve and finalize by three different people.
        $reviewer = User::factory()->create();
        $reviewer->assignRole('payroll-officer');
        $reviewer->branches()->attach($this->branch);
        $approver = User::factory()->create();
        $approver->assignRole('payroll-officer');
        $approver->branches()->attach($this->branch);
        $this->actingAs($reviewer)->post(route('payroll.runs.transition', [$run, 'review']))->assertRedirect();
        $this->actingAs($approver)->post(route('payroll.runs.transition', [$run, 'approve']))->assertRedirect();
        $this->actingAs($this->officer)->post(route('payroll.runs.transition', [$run, 'finalize']))->assertRedirect();

        $this->assertSame('finalized', $run->refresh()->status);
        $repayment = $advance->repayments()->where('reference', 'Payroll run #'.$run->id)->firstOrFail();
        $this->assertSame('8000.00', $repayment->amount);
        $this->assertSame('2026-12-31', $repayment->repaid_on->toDateString());
        $this->assertSame('repaid', $advance->refresh()->status);
    }

    public function test_minutes_late_uses_grace_period(): void
    {
        $calculator = app(AttendancePayrollCalculator::class);

        $this->assertSame(0, $calculator->minutesLate('09:10:00', '09:00:00', 10));
        $this->assertSame(11, $calculator->minutesLate('09:11:00', '09:00:00', 10));
        $this->assertSame(0, $calculator->minutesLate(null, '09:00:00', 10));
    }

    public function test_add_all_branch_employees_skips_those_without_salary_or_not_yet_joined(): void
    {
        $department = Department::query()->firstOrFail();
        $designation = Designation::query()->firstOrFail();
        $make = fn (string $code, array $extra = []) => Employee::query()->create([
            'employee_code' => $code, 'full_name' => $code.' Name', 'joining_date' => '2025-01-01',
            'employment_type' => 'Full-time', 'status' => 'active', 'branch_id' => $this->branch->id,
            'department_id' => $department->id, 'designation_id' => $designation->id, ...$extra,
        ]);
        $make('MAIN-002'); // no salary record: skipped
        $joinsLater = $make('MAIN-003', ['joining_date' => '2027-02-01']);
        EmployeeCompensationRecord::query()->create([
            'employee_id' => $joinsLater->id, 'basic_salary' => '20000.00', 'currency_code' => 'PKR', 'allowances' => [],
            'effective_from' => '2026-01-01', 'created_by' => $this->officer->id,
        ]);
        $make('MAIN-004', ['status' => 'inactive']);
        $other = Branch::query()->create(['code' => 'SOUTH', 'name' => 'South Branch', 'is_active' => true]);
        $make('SOUTH-001', ['branch_id' => $other->id, 'department_id' => Department::query()->create(['branch_id' => $other->id, 'name' => 'Sales', 'is_active' => true])->id]);

        $this->actingAs($this->officer)->post(route('payroll.runs.store'), [
            'branch_id' => $this->branch->id, 'period_starts_on' => '2026-12-01', 'period_ends_on' => '2026-12-31',
        ])->assertRedirect(route('payroll.runs.show', PayrollRun::query()->firstOrFail()));
        $run = PayrollRun::query()->firstOrFail();

        $this->actingAs($this->officer)->post(route('payroll.items.store-all', $run))
            ->assertSessionHas('toast.tone', 'warning')
            ->assertSessionHas('toast.title', '1 employee added · 1 skipped')
            ->assertSessionHas('toast.body', 'No salary record for this period: MAIN-002.');
        $this->assertSame([$this->employee->id], $run->items()->pluck('employee_id')->all());
        $this->assertSame('PKR', $run->items()->value('currency_code'));

        // Running it again adds nobody twice.
        $this->actingAs($this->officer)->post(route('payroll.items.store-all', $run));
        $this->assertSame(1, $run->items()->count());

        // The creator is told another user must review, instead of getting a review button.
        $this->actingAs($this->officer)->get(route('payroll.runs.show', $run))
            ->assertOk()->assertSee('The person who created a payroll cannot review it.')->assertDontSee('Mark as reviewed');
    }

    public function test_picking_employees_adds_only_the_ticked_ones_with_a_salary_record(): void
    {
        $department = Department::query()->firstOrFail();
        $designation = Designation::query()->firstOrFail();
        $make = function (string $code, bool $salary = true) use ($department, $designation): Employee {
            $employee = Employee::query()->create([
                'employee_code' => $code, 'full_name' => $code.' Name', 'joining_date' => '2025-01-01',
                'employment_type' => 'Full-time', 'status' => 'active', 'branch_id' => $this->branch->id,
                'department_id' => $department->id, 'designation_id' => $designation->id,
            ]);
            if ($salary) {
                EmployeeCompensationRecord::query()->create([
                    'employee_id' => $employee->id, 'basic_salary' => '40000.00', 'currency_code' => 'PKR', 'allowances' => [],
                    'effective_from' => '2026-01-01', 'created_by' => $this->officer->id,
                ]);
            }

            return $employee;
        };
        $picked = $make('MAIN-010');
        $notPicked = $make('MAIN-011');
        $noSalary = $make('MAIN-012', false);
        $this->actingAs($this->officer)->post(route('payroll.runs.store'), [
            'branch_id' => $this->branch->id, 'range' => 'month', 'period_month' => '2026-12',
        ]);
        $run = PayrollRun::query()->firstOrFail();

        // The picker lists everyone eligible; people without a salary record cannot be ticked.
        $this->actingAs($this->officer)->get(route('payroll.runs.show', $run))->assertOk()
            ->assertSee('MAIN-010 · MAIN-010 Name')
            ->assertSee('value="'.$noSalary->id.'" disabled', false)
            ->assertSee('3 active employees with a salary record, not yet added');

        $this->actingAs($this->officer)->post(route('payroll.items.store-selected', $run), [])
            ->assertSessionHasErrors(['employee_ids' => 'Tick at least one employee to add.']);

        $this->actingAs($this->officer)->post(route('payroll.items.store-selected', $run), [
            'employee_ids' => [$picked->id, $noSalary->id],
        ])->assertSessionHas('toast.title', '1 employee added · 1 skipped');
        $this->assertEqualsCanonicalizing([$picked->id], $run->items()->pluck('employee_id')->all());
        $this->assertFalse($run->items()->where('employee_id', $notPicked->id)->exists());
    }

    public function test_period_page_shows_progress_totals_checks_and_filters_employee_lines(): void
    {
        $run = $this->draftRunWithEmployee();
        $first = PayrollItem::query()->firstOrFail();
        $this->actingAs($this->officer)->post(route('payroll.items.calculate', [$run, $first]))->assertSessionHasNoErrors();
        $second = Employee::query()->create([
            'employee_code' => 'MAIN-020', 'full_name' => 'Zeta Person', 'joining_date' => '2025-01-01',
            'employment_type' => 'Full-time', 'status' => 'active', 'branch_id' => $this->branch->id,
            'department_id' => Department::query()->firstOrFail()->id, 'designation_id' => Designation::query()->firstOrFail()->id,
        ]);
        $this->actingAs($this->officer)->post(route('payroll.items.store', $run), ['employee_code' => 'MAIN-020', 'currency_code' => 'PKR']);
        $first->refresh();

        $this->actingAs($this->officer)->get(route('payroll.runs.show', $run))->assertOk()
            ->assertSeeInOrder(['Draft', 'Reviewed', 'Approved', 'Finalized', 'Paid'])
            ->assertSee($this->officer->name)
            ->assertSee('aria-current="step"', false)
            ->assertSee(number_format((float) $first->net_total, 2))
            ->assertSee('Check before review:')
            ->assertSee('1 not calculated')
            ->assertSee('1 have no salary record')
            ->assertSee('id="item-'.$first->id.'-panel"', false);

        $this->actingAs($this->officer)->get(route('payroll.runs.show', [$run, 'state' => 'uncalculated']))->assertOk()
            ->assertSee('Zeta Person')->assertDontSee('Main Employee')
            ->assertSee('1 of 2 shown');
        $this->actingAs($this->officer)->get(route('payroll.runs.show', [$run, 'search' => 'zeta']))->assertOk()
            ->assertSee('Zeta Person')->assertDontSee('MAIN-001 · Main Employee');
        $this->actingAs($this->officer)->get(route('payroll.runs.show', [$run, 'sort' => 'off_days']))->assertOk()
            ->assertSeeInOrder(['MAIN-001 · Main Employee', 'MAIN-020 · Zeta Person']);
        $this->actingAs($this->officer)->get(route('payroll.runs.show', [$run, 'sort' => 'name']))->assertOk()
            ->assertSeeInOrder(['MAIN-001 · Main Employee', 'MAIN-020 · Zeta Person']);
        $this->actingAs($this->officer)->get(route('payroll.runs.show', [$run, 'state' => 'nonsense']))->assertSessionHasErrors('state');

        // A line with a saved error opens its panel on load.
        $this->actingAs($this->officer)
            ->withSession($this->storedErrors('item'.$first->id, ['calculation' => ['Check this employee.']]))
            ->get(route('payroll.runs.show', $run))
            ->assertSee('data-dialog-hash="item-'.$first->id.'"  data-open-on-load', false);
    }

    public function test_dashboard_lists_leave_this_week_and_upcoming_holidays_for_visible_branches(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00'));
        $manager = User::factory()->create();
        $manager->assignRole('branch-manager');
        $manager->branches()->attach($this->branch);
        $other = Branch::query()->create(['code' => 'SOUTH', 'name' => 'South Branch', 'is_active' => true]);
        BranchHoliday::query()->create(['branch_id' => $other->id, 'holiday_date' => '2026-12-20', 'name' => 'South only day', 'category' => 'public', 'is_active' => true]);
        BranchHoliday::query()->create(['branch_id' => $this->branch->id, 'holiday_date' => '2026-12-19', 'name' => 'Weekly off entry', 'category' => 'weekly_off', 'is_active' => true]);

        $this->actingAs($manager)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('On leave in the next 7 days')
            ->assertSeeInOrder(['Main Employee', 'Casual leave · 14 Dec–15 Dec'])
            ->assertSee('Quaid Day')
            ->assertDontSee('South only day')
            ->assertDontSee('Weekly off entry');

        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
        $this->actingAs($manager)->get(route('dashboard'))
            ->assertOk()->assertSee('No approved leave in the next 7 days.');
    }

    public function test_days_that_have_not_happened_yet_are_not_off_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
        $policy = BranchPayrollPolicy::forBranch($this->branch->id);
        $outcome = app(AttendancePayrollCalculator::class)->attendanceOutcome(
            $this->employee, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'), $policy,
        );

        // Up to 16 Dec: no entry on 3, 6, 13 and leave 14-15 = 5 off days.
        // 17-31 Dec already have entries in the scenario except 20, 27 (future, no entry) and 25 (holiday).
        $this->assertSame(2, $outcome['future_days']);
        $this->assertSame(1, $outcome['holiday_days']);
        $this->assertSame(6, $outcome['off_days']);
        $this->assertNotContains('2026-12-20', $outcome['off_dates']);
        $this->assertNotContains('2026-12-27', $outcome['off_dates']);
    }

    public function test_monthly_attendance_report_shows_off_day_and_late_counts(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('branch-manager');
        $manager->branches()->attach($this->branch);

        $other = Branch::query()->create(['code' => 'SOUTH', 'name' => 'South Branch', 'is_active' => true]);
        Employee::query()->create([
            'employee_code' => 'SOUTH-001',
            'full_name' => 'Hidden Employee',
            'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $other->id,
            'department_id' => Department::query()->create(['branch_id' => $other->id, 'name' => 'Sales', 'is_active' => true])->id,
            'designation_id' => Designation::query()->firstOrFail()->id,
        ]);

        // Same scenario as the payroll test: 22 worked, 8 off (4 beyond the 4 allowed), 4 late = 1 day.
        $this->actingAs($manager)->get(route('attendance.reports.monthly', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('Off days and late arrivals')
            ->assertSee('MAIN-001 · Main Employee')
            ->assertSeeInOrder(['MAIN-001 · Main Employee', 'Main Branch', '22', '8', 'of 4 allowed', '4', '4', '(60 min)', '1'])
            ->assertDontSee('Hidden Employee');

        $this->actingAs($manager)->get(route('attendance.reports.monthly.print', ['month' => '2026-12']))
            ->assertOk()
            ->assertSeeInOrder(['MAIN-001', 'Main Employee', 'Main Branch', '22', '8', '4', '4', '4', '60', '1', '0'])
            ->assertDontSee('Hidden Employee');

        BranchPayrollPolicy::query()->create([...BranchPayrollPolicy::DEFAULTS, 'branch_id' => $this->branch->id, 'late_deduction_enabled' => false]);
        $this->actingAs($manager)->get(route('attendance.reports.monthly', ['month' => '2026-12']))
            ->assertOk()->assertSee('>Off</td>', false);
    }

    /**
     * Validation errors in the shape the JSON session driver stores them, so
     * the next request rebuilds them exactly as it does after a real redirect.
     *
     * @param  array<string, list<string>>  $messages
     * @return array<string, mixed>
     */
    private function storedErrors(string $bag, array $messages): array
    {
        return ['errors' => [$bag => ['format' => ':message', 'messages' => $messages]]];
    }

    private function draftRunWithEmployee(): PayrollRun
    {
        $this->actingAs($this->officer)->post(route('payroll.runs.store'), [
            'branch_id' => $this->branch->id,
            'period_starts_on' => '2026-12-01',
            'period_ends_on' => '2026-12-31',
        ])->assertRedirect();
        $run = PayrollRun::query()->firstOrFail();
        $this->actingAs($this->officer)->post(route('payroll.items.store', $run), [
            'employee_code' => $this->employee->employee_code,
            'currency_code' => 'PKR',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return $run;
    }

    private function buildDecemberScenario(): void
    {
        $this->branch = Branch::query()->create(['code' => 'MAIN', 'name' => 'Main Branch', 'is_active' => true]);
        $department = Department::query()->create(['branch_id' => $this->branch->id, 'name' => 'Operations', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Officer', 'is_active' => true]);
        $this->employee = Employee::query()->create([
            'employee_code' => 'MAIN-001',
            'full_name' => 'Main Employee',
            'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $this->branch->id,
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]);
        $this->officer = User::factory()->create();
        $this->officer->assignRole('payroll-officer');
        $this->officer->branches()->attach($this->branch);

        EmployeeCompensationRecord::query()->create([
            'employee_id' => $this->employee->id,
            'basic_salary' => '30000.00',
            'currency_code' => 'PKR',
            'allowances' => [['name' => 'Transport', 'amount' => '3000']],
            'effective_from' => '2026-01-01',
            'created_by' => $this->officer->id,
        ]);
        $shift = Shift::query()->create([
            'branch_id' => $this->branch->id,
            'code' => 'DAY',
            'name' => 'Day shift',
            'starts_at' => '09:00:00',
            'ends_at' => '17:00:00',
            'grace_period_minutes' => 10,
            'scheduled_weekdays' => [1, 2, 3, 4, 5, 6],
            'is_active' => true,
        ]);
        EmployeeShiftAssignment::query()->create([
            'employee_id' => $this->employee->id,
            'shift_id' => $shift->id,
            'effective_from' => '2026-11-01',
        ]);
        BranchHoliday::query()->create([
            'branch_id' => $this->branch->id,
            'holiday_date' => '2026-12-25',
            'name' => 'Quaid Day',
            'category' => 'public',
            'is_active' => true,
        ]);
        $leaveType = EmployeeLeaveType::query()->create([
            'branch_id' => $this->branch->id,
            'code' => 'CASUAL',
            'name' => 'Casual leave',
            'is_paid' => true,
            'is_active' => true,
        ]);
        EmployeeLeaveRequest::query()->create([
            'employee_id' => $this->employee->id,
            'branch_id' => $this->branch->id,
            'leave_type_id' => $leaveType->id,
            'starts_on' => '2026-12-14',
            'ends_on' => '2026-12-15',
            'reason' => 'Family event',
            'status' => 'approved',
            'submitted_by' => $this->officer->id,
        ]);
        $present = AttendanceStatusOption::query()->create(['branch_id' => $this->branch->id, 'code' => 'present', 'label' => 'Present', 'is_active' => true]);
        $absent = AttendanceStatusOption::query()->create(['branch_id' => $this->branch->id, 'code' => 'absent', 'label' => 'Absent', 'is_active' => true]);

        // No entry: Sundays 6, 13, 20, 27 and 3 Dec. Leave 14-15. Holiday 25.
        $noRecord = [3, 6, 13, 14, 15, 20, 25, 27];
        $late = [7, 8, 9, 10];
        for ($day = 1; $day <= 31; $day++) {
            if (in_array($day, $noRecord, true)) {
                continue;
            }
            AttendanceRecord::query()->create([
                'employee_id' => $this->employee->id,
                'shift_id' => $shift->id,
                'status_option_id' => $day === 4 ? $absent->id : $present->id,
                'work_date' => sprintf('2026-12-%02d', $day),
                'check_in' => $day === 4 ? null : (in_array($day, $late, true) ? '09:15:00' : ($day === 11 ? '09:10:00' : '08:55:00')),
                'check_out' => $day === 4 ? null : '17:00:00',
                'workflow_state' => 'reviewed',
            ]);
        }
    }
}
