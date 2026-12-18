<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogViewerTest extends TestCase
{
    use RefreshDatabase;

    public function test_auditor_sees_filtered_entries_and_others_are_refused(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $auditor = User::factory()->create(['name' => 'Audit Person']);
        $auditor->assignRole('read-only-auditor');
        $operator = User::factory()->create();
        $operator->assignRole('attendance-operator');

        AuditLog::query()->create(['actor_id' => $auditor->id, 'event' => 'payroll.run.created', 'subject_type' => 'App\\Models\\PayrollRun', 'subject_id' => 7, 'created_at' => now()]);
        AuditLog::query()->create(['actor_id' => $operator->id, 'event' => 'attendance.submitted', 'subject_type' => 'App\\Models\\AttendanceRecord', 'subject_id' => 9, 'properties' => ['bulk' => true], 'created_at' => now()]);

        $this->actingAs($auditor)->get(route('admin.audit.index'))
            ->assertOk()->assertSee('payroll.run.created')->assertSee('attendance.submitted')->assertSee('PayrollRun #7');

        $this->actingAs($auditor)->get(route('admin.audit.index', ['event' => 'payroll.']))
            ->assertOk()->assertSee('payroll.run.created')->assertDontSee('attendance.submitted');

        $this->actingAs($auditor)->get(route('admin.audit.index', ['actor_id' => $operator->id]))
            ->assertOk()->assertSee('attendance.submitted')->assertDontSee('payroll.run.created');

        $this->actingAs($operator)->get(route('admin.audit.index'))->assertForbidden();
    }

    public function test_audit_log_pagination_and_clear_enforce_permissions(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $auditor = User::factory()->create();
        $auditor->assignRole('read-only-auditor');
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');

        AuditLog::query()->create(['actor_id' => $admin->id, 'event' => 'old.event', 'subject_type' => User::class, 'subject_id' => 1, 'created_at' => now()->subDays(60)]);
        AuditLog::query()->create(['actor_id' => $admin->id, 'event' => 'recent.event', 'subject_type' => User::class, 'subject_id' => 1, 'created_at' => now()]);

        // Read-only auditor cannot clear logs
        $this->actingAs($auditor)
            ->delete(route('admin.audit.clear'), ['older_than_days' => 30])
            ->assertForbidden();

        // Admin can paginate and clear logs older than 30 days
        $this->actingAs($admin)
            ->get(route('admin.audit.index', ['per_page' => 15]))
            ->assertOk()
            ->assertSee('Showing 1');

        $this->actingAs($admin)
            ->delete(route('admin.audit.clear'), ['older_than_days' => 30])
            ->assertRedirect(route('admin.audit.index'));

        $this->assertDatabaseMissing('audit_logs', ['event' => 'old.event']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'recent.event']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'audit.cleared']);
    }
}
