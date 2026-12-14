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
}
