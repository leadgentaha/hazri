<?php

namespace Tests\Feature;

use App\Models\AttendanceStatusOption;
use App\Models\Branch;
use App\Models\BranchPayrollPolicy;
use App\Models\PayrollRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollPeriodsAndRulesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $north;

    private Branch $south;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-02 10:00:00'));
        $this->seed(RolePermissionSeeder::class);
        $this->north = Branch::query()->create(['code' => 'NORTH', 'name' => 'North Branch', 'is_active' => true]);
        $this->south = Branch::query()->create(['code' => 'SOUTH', 'name' => 'South Branch', 'is_active' => true]);
        $this->officer = User::factory()->create();
        $this->officer->assignRole('payroll-officer');
        $this->officer->branches()->attach([$this->north->id, $this->south->id]);
    }

    public function test_a_whole_month_period_is_created_from_the_month_alone(): void
    {
        $this->actingAs($this->officer)->post(route('payroll.runs.store'), [
            'branch_id' => $this->north->id, 'range' => 'month', 'period_month' => '2026-11',
        ])->assertRedirect()->assertSessionHas('toast.title', 'Draft period created');

        $run = PayrollRun::query()->firstOrFail();
        $this->assertSame('2026-11-01', $run->period_starts_on->toDateString());
        $this->assertSame('2026-11-30', $run->period_ends_on->toDateString());

        // The same month again is refused on the month field, so the drawer shows it there.
        $this->actingAs($this->officer)->post(route('payroll.runs.store'), [
            'branch_id' => $this->north->id, 'range' => 'month', 'period_month' => '2026-11',
        ])->assertSessionHasErrors(['period_month' => 'A payroll period with these dates already exists for this branch.']);

        $this->actingAs($this->officer)->post(route('payroll.runs.store'), [
            'branch_id' => $this->north->id, 'range' => 'custom',
        ])->assertSessionHasErrors(['period_starts_on' => 'Choose the first day of the period.']);
        $this->assertSame(1, PayrollRun::query()->count());
    }

    public function test_periods_table_filters_searches_and_shows_the_next_step(): void
    {
        $this->makeRun($this->north, '2026-11-01', '2026-11-30', 'paid');
        $this->makeRun($this->north, '2026-12-01', '2026-12-31', 'draft');
        $this->makeRun($this->south, '2025-12-01', '2025-12-31', 'reviewed', User::factory()->create()->id);

        $this->actingAs($this->officer)->get(route('payroll.index'))->assertOk()
            ->assertSeeInOrder(['December 2026', 'November 2026', 'December 2025'])
            ->assertSee('Add employees')
            ->assertSee('Complete');

        $this->actingAs($this->officer)->get(route('payroll.index', ['status' => 'paid']))->assertOk()
            ->assertSee('November 2026')->assertDontSee('December 2026')
            ->assertSee('1 period match');

        $this->actingAs($this->officer)->get(route('payroll.index', ['search' => 'south']))->assertOk()
            ->assertSee('December 2025')->assertDontSee('November 2026');

        $this->actingAs($this->officer)->get(route('payroll.index', ['year' => 2025, 'sort' => 'oldest']))->assertOk()
            ->assertSee('December 2025')->assertDontSee('December 2026');

        // Reviewed by someone else and created by someone else: this officer can approve.
        $this->actingAs($this->officer)->get(route('payroll.index', ['branch_id' => $this->south->id]))->assertOk()
            ->assertSee('Approve');

        $this->actingAs($this->officer)->get(route('payroll.index', ['status' => 'bogus']))->assertSessionHasErrors('status');
    }

    public function test_net_pay_is_hidden_from_users_without_salary_access(): void
    {
        $this->makeRun($this->north, '2026-11-01', '2026-11-30', 'draft');
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('payroll.view');
        $viewer->branches()->attach($this->north);

        $this->actingAs($viewer)->get(route('payroll.index'))->assertOk()
            ->assertSee('November 2026')
            ->assertDontSee('Net pay')
            ->assertDontSee('New period')
            ->assertSee('Add employees');
        $this->actingAs($viewer)->get(route('payroll.index', ['sort' => 'net']))->assertOk();
        $this->actingAs($this->officer)->get(route('payroll.index'))->assertSee('Net pay')->assertSee('New period');
    }

    public function test_rules_page_saves_status_checkboxes_and_keeps_codes_no_longer_in_use(): void
    {
        AttendanceStatusOption::query()->create(['branch_id' => $this->north->id, 'code' => 'absent', 'label' => 'Absent', 'is_active' => true]);
        AttendanceStatusOption::query()->create(['branch_id' => $this->north->id, 'code' => 'leave', 'label' => 'On leave', 'is_active' => true]);
        BranchPayrollPolicy::query()->create([...BranchPayrollPolicy::DEFAULTS, 'branch_id' => $this->north->id, 'off_status_codes' => 'absent,legacy', 'daily_rate_divisor' => 26]);
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');

        $this->actingAs($admin)->get(route('payroll.rules'))->assertOk()
            ->assertSee('Save rules')
            ->assertSee('Day rate = basic ÷ 26')
            ->assertSee('value="absent" checked', false)
            ->assertSee('legacy')
            ->assertSee('(not in use)');

        $this->actingAs($admin)->from(route('payroll.rules'))->put(route('payroll.policies.update', $this->north), [
            'off_status_codes' => ['absent', 'leave'],
            'lates_per_deducted_day' => 3,
            'allowed_off_days_per_month' => '4',
            'daily_rate_divisor' => 30,
            'late_deduction_enabled' => '1',
        ])->assertRedirect(route('payroll.rules'))->assertSessionHasNoErrors();
        $this->assertSame('absent,leave', BranchPayrollPolicy::query()->where('branch_id', $this->north->id)->value('off_status_codes'));

        // Users without the manage permission see a read-only summary.
        $this->actingAs($this->officer)->get(route('payroll.rules'))->assertOk()
            ->assertDontSee('Save rules')
            ->assertSee('Day rate = basic ÷ 30')
            ->assertSee('off statuses: Absent, On leave');
    }

    private function makeRun(Branch $branch, string $starts, string $ends, string $status, ?int $reviewer = null): PayrollRun
    {
        return PayrollRun::query()->create([
            'branch_id' => $branch->id,
            'period_starts_on' => $starts,
            'period_ends_on' => $ends,
            'status' => $status,
            'created_by' => User::factory()->create()->id,
            'reviewed_by' => $reviewer,
        ]);
    }
}
