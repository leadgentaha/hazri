<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeQueryPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_branch_scoped_employee_query_uses_the_composite_index_with_synthetic_records(): void
    {
        $branches = collect(range(1, 5))->map(fn (int $number) => Branch::query()->create([
            'code' => 'BRANCH-'.$number,
            'name' => 'Branch '.$number,
            'is_active' => true,
        ]));
        $designation = Designation::query()->create(['name' => 'Staff member', 'is_active' => true]);
        $manager = User::factory()->create();
        $manager->assignRole(Role::query()->where('name', 'branch-manager')->firstOrFail());
        $manager->branches()->attach($branches->first());

        $now = now()->toDateTimeString();
        foreach (range(0, 19) as $batch) {
            $rows = [];
            foreach (range(0, 499) as $offset) {
                $number = ($batch * 500) + $offset;
                $rows[] = [
                    'employee_code' => sprintf('EMP-%05d', $number),
                    'full_name' => 'Synthetic Employee '.$number,
                    'joining_date' => '2024-01-01',
                    'employment_type' => 'Full-time',
                    'status' => 'active',
                    'branch_id' => $branches[$number % $branches->count()]->id,
                    'designation_id' => $designation->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::table('employees')->insert($rows);
        }

        $query = Employee::query()->visibleTo($manager)
            ->where('status', 'active')->whereNull('archived_at');
        $plan = DB::select('EXPLAIN QUERY PLAN '.$query->toSql(), $query->getBindings());
        $details = collect($plan)->pluck('detail')->implode("\n");

        $this->assertSame(2000, $query->count());
        $this->assertStringContainsString('employees_branch_id_status_archived_at_index', $details);

        $this->actingAs($manager)->get(route('employees.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('EMP-00100')
            ->assertDontSee('EMP-00000')
            ->assertDontSee('EMP-09999');
    }
}
