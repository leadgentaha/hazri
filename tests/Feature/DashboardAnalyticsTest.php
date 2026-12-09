<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_dashboard_analytics_are_branch_scoped_and_do_not_infer_absences(): void
    {
        [$north, $northEmployee, $northShift] = $this->createBranch('NORTH');
        [$south, $southEmployee, $southShift] = $this->createBranch('SOUTH');
        Employee::query()->create([
            'employee_code' => 'NORTH-002',
            'full_name' => 'Former North Employee',
            'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time',
            'status' => 'inactive',
            'branch_id' => $north->id,
            'department_id' => $northEmployee->department_id,
            'designation_id' => $northEmployee->designation_id,
        ]);
        $onSite = $this->createStatus($north, 'ONSITE', 'On-site');
        $outsideStatus = $this->createStatus($south, 'REMOTE', 'Out of scope');
        AttendanceRecord::query()->create([
            'employee_id' => $northEmployee->id,
            'shift_id' => $northShift,
            'status_option_id' => $onSite,
            'work_date' => today()->toDateString(),
            'workflow_state' => 'reviewed',
        ]);
        AttendanceRecord::query()->create([
            'employee_id' => $southEmployee->id,
            'shift_id' => $southShift,
            'status_option_id' => $outsideStatus,
            'work_date' => today()->toDateString(),
            'workflow_state' => 'reviewed',
        ]);
        $manager = User::factory()->create();
        $manager->assignRole(Role::query()->where('name', 'branch-manager')->firstOrFail());
        $manager->branches()->attach($north);

        $response = $this->actingAs($manager)->get(route('dashboard'));
        $response
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertSee('href="#main-content"', false)
            ->assertSee('<main id="main-content" tabindex="-1"', false)
            ->assertSee('Active employees')
            ->assertSee('1', false)
            ->assertSee('Former or archived employees')
            ->assertSee('On-site')
            ->assertSee('reviewed')
            ->assertDontSee('Out of scope')
            ->assertDontSee('Absent');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));

    }

    /**
     * @return array{Branch, Employee, int}
     */
    private function createBranch(string $code): array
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
        $shift = DB::table('shifts')->insertGetId([
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'code' => 'DAY',
            'name' => 'Day shift',
            'starts_at' => '09:00:00',
            'ends_at' => '17:00:00',
            'ends_next_day' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$branch, $employee, $shift];
    }

    private function createStatus(Branch $branch, string $code, string $label): int
    {
        return DB::table('attendance_status_options')->insertGetId([
            'branch_id' => $branch->id,
            'code' => $code,
            'label' => $label,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
