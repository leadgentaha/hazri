<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_read_only_attendance_updater_can_only_change_attendance(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('read-only-attendance-updater');

        $this->assertTrue($user->can('dashboard.view'));
        $this->assertTrue($user->can('employees.view'));
        $this->assertTrue($user->can('attendance.create'));
        $this->assertTrue($user->can('attendance.update'));
        $this->assertFalse($user->can('employees.update'));
        $this->assertFalse($user->can('payroll.approve'));
        $this->assertFalse($user->can('roles.manage'));
    }

    public function test_super_admin_has_all_permissions(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('super-admin');

        $this->assertTrue($user->can('settings.manage'));
        $this->assertTrue($user->can('unseeded.future.permission'));
    }
}
