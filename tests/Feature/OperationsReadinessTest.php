<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

class OperationsReadinessTest extends TestCase
{
    use RefreshDatabase;

    private string $backupRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupRoot = sys_get_temp_dir().'/hazri-backup-test-'.bin2hex(random_bytes(4));
        config(['hazri.backup.path' => $this->backupRoot, 'hazri.backup.keep' => 2]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->backupRoot);
        parent::tearDown();
    }

    public function test_backup_dump_restores_into_an_empty_database_and_old_sets_are_pruned(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Branch::query()->create(['code' => 'LHR', 'name' => "Lahore 'Main'", 'is_active' => true]);

        foreach (range(1, 3) as $run) {
            $this->travel($run)->seconds();
            $this->artisan('hazri:backup', ['--no-files' => true])->assertSuccessful();
        }

        $sets = File::directories($this->backupRoot);
        $this->assertCount(2, $sets);
        $this->assertNotNull(Cache::get('hazri:backup:last_success'));

        $sql = gzdecode(File::get(end($sets).'/database.sql.gz'));
        $restored = new PDO('sqlite::memory:');
        $restored->exec($sql);
        $this->assertSame("Lahore 'Main'", $restored->query("SELECT name FROM branches WHERE code = 'LHR'")->fetchColumn());
        $this->assertSame(
            (int) \DB::table('permissions')->count(),
            (int) $restored->query('SELECT COUNT(*) FROM permissions')->fetchColumn(),
        );
    }

    public function test_system_status_is_limited_to_settings_managers_and_lists_checks(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');
        $hrAdmin = User::factory()->create();
        $hrAdmin->assignRole('hr-admin');

        $this->actingAs($admin)->get(route('admin.system.index'))->assertOk()
            ->assertSee('Production readiness')->assertSee('Extension pdo_mysql')->assertSee('Scheduler (cron)');
        $this->actingAs($hrAdmin)->get(route('admin.system.index'))->assertForbidden();

        $this->artisan('hazri:preflight')->expectsOutputToContain('Last backup');
    }

    public function test_heavy_endpoints_are_rate_limited_per_user(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');

        foreach (range(1, 30) as $attempt) {
            $this->actingAs($admin)->get(route('employees.export'))->assertOk();
        }
        $this->actingAs($admin)->get(route('employees.export'))->assertStatus(429);

        $other = User::factory()->create();
        $other->assignRole('super-admin');
        $this->actingAs($other)->get(route('employees.export'))->assertOk();
    }
}
