<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_additional_super_admin_with_a_hidden_confirmed_password(): void
    {
        $this->seed(RolePermissionSeeder::class);
        User::factory()->create()->assignRole('super-admin');

        $this->artisan('hazri:user', [
            '--name' => 'Taha Faisal',
            '--email' => 'TahaFaisal@gmail.com',
            '--role' => 'super-admin',
        ])
            ->expectsQuestion('Password (minimum 12 characters)', 'local-test-password')
            ->expectsQuestion('Confirm password', 'local-test-password')
            ->expectsOutput('User created. The password was not displayed or emailed.')
            ->assertSuccessful();

        $user = User::query()->where('email', 'tahafaisal@gmail.com')->firstOrFail();
        $this->assertTrue($user->hasRole('super-admin'));
        $this->assertTrue(Hash::check('local-test-password', $user->password));
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user.created',
            'subject_id' => $user->id,
        ]);
        $this->assertSame('artisan', AuditLog::query()->where('subject_id', $user->id)->firstOrFail()->properties['created_via']);
    }

    public function test_employee_access_roles_require_a_branch_selection(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Branch::query()->create([
            'code' => 'NORTH',
            'name' => 'North Branch',
            'is_active' => true,
        ]);

        $this->artisan('hazri:user', [
            '--name' => 'Branch Operator',
            '--email' => 'operator@example.com',
            '--role' => 'attendance-operator',
        ])
            ->expectsChoice(
                'Assign access to which branches?',
                ['NORTH — North Branch'],
                ['NORTH — North Branch']
            )
            ->expectsQuestion('Password (minimum 12 characters)', 'local-test-password')
            ->expectsQuestion('Confirm password', 'local-test-password')
            ->assertSuccessful();

        $user = User::query()->where('email', 'operator@example.com')->firstOrFail();
        $this->assertSame(['NORTH'], $user->branches()->pluck('branches.code')->all());
    }
}
