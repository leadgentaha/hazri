<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_a_user_with_view_permission_can_list_accounts_but_cannot_manage_them(): void
    {
        $viewer = User::factory()->create();
        $viewer->assignRole('read-only-auditor');

        $this->actingAs($viewer)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('User management');

        $this->actingAs($viewer)
            ->get(route('admin.users.create'))
            ->assertForbidden();
    }

    public function test_super_admin_can_create_an_account_and_send_a_password_setup_link(): void
    {
        Notification::fake();
        $admin = $this->createSuperAdmin();
        $branch = $this->createBranch('OPS');
        $role = Role::findByName('attendance-operator', 'web');

        $this->actingAs($admin)->get(route('admin.users.create'))->assertOk();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'New Operator',
                'email' => '  OPERATOR@EXAMPLE.COM ',
                'role_ids' => [$role->id],
                'branch_ids' => [$branch->id],
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('status');

        $user = User::query()->where('email', 'operator@example.com')->firstOrFail();
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->hasRole('attendance-operator'));
        $this->assertFalse(Hash::check('password', $user->password));
        Notification::assertSentTo($user, ResetPassword::class);

        $audit = AuditLog::query()->where('event', 'user.created')->firstOrFail();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($user->id, $audit->subject_id);
        $this->assertSame(['attendance-operator'], $audit->properties['roles']);
        $this->assertSame([$branch->id], $audit->properties['branch_ids']);
        $this->assertTrue($user->branches->contains('id', $branch->id));
    }

    public function test_employee_access_roles_require_a_branch_assignment(): void
    {
        Notification::fake();
        $admin = $this->createSuperAdmin();
        $role = Role::findByName('attendance-operator', 'web');

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Unscoped User',
                'email' => 'unscoped@example.com',
                'role_ids' => [$role->id],
            ])
            ->assertSessionHasErrors('branch_ids');

        $this->assertDatabaseMissing('users', ['email' => 'unscoped@example.com']);
    }

    public function test_super_admin_can_update_roles_and_the_change_is_audited(): void
    {
        $admin = $this->createSuperAdmin();
        $user = User::factory()->create();
        $user->assignRole('read-only-auditor');
        $branch = $this->createBranch('OPS');
        $role = Role::findByName('attendance-operator', 'web');

        $this->actingAs($admin)
            ->patch(route('admin.users.roles.update', $user), [
                'role_ids' => [$role->id],
                'branch_ids' => [$branch->id],
            ])
            ->assertRedirect();

        $this->assertTrue($user->fresh()->hasRole('attendance-operator'));
        $this->assertFalse($user->fresh()->hasRole('read-only-auditor'));

        $audit = AuditLog::query()->where('event', 'user.roles.updated')->firstOrFail();
        $this->assertSame(['read-only-auditor'], $audit->properties['before']);
        $this->assertSame(['attendance-operator'], $audit->properties['after']);
        $this->assertSame([$branch->id], $audit->properties['branch_ids_after']);
    }

    public function test_admin_cannot_deactivate_their_own_account(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->patch(route('admin.users.status.update', $admin), ['is_active' => '0'])
            ->assertUnprocessable();

        $this->assertTrue($admin->fresh()->is_active);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'user.deactivated']);
    }

    public function test_last_active_super_admin_cannot_be_demoted_or_deactivated(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo('users.manage', 'roles.manage');
        $admin = $this->createSuperAdmin();
        $branch = $this->createBranch('OPS');
        $role = Role::findByName('attendance-operator', 'web');

        $this->actingAs($manager)
            ->patch(route('admin.users.roles.update', $admin), [
                'role_ids' => [$role->id],
                'branch_ids' => [$branch->id],
            ])
            ->assertUnprocessable();

        $this->actingAs($manager)
            ->patch(route('admin.users.status.update', $admin), ['is_active' => '0'])
            ->assertUnprocessable();

        $this->assertTrue($admin->fresh()->is_active);
        $this->assertTrue($admin->fresh()->hasRole('super-admin'));
        $this->assertDatabaseMissing('audit_logs', ['event' => 'user.deactivated']);
    }

    public function test_deactivating_a_user_revokes_existing_password_setup_tokens_and_is_audited(): void
    {
        $admin = $this->createSuperAdmin();
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $this->assertTrue(Password::getRepository()->exists($user, $token));

        $this->actingAs($admin)
            ->patch(route('admin.users.status.update', $user), ['is_active' => '0'])
            ->assertRedirect();

        $this->assertFalse($user->fresh()->is_active);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'event' => 'user.deactivated',
            'subject_id' => $user->id,
        ]);
        $this->assertFalse(Password::getRepository()->exists($user->fresh(), $token));
    }

    public function test_a_reset_token_created_before_deactivation_cannot_change_the_password(): void
    {
        $user = User::factory()->create();
        $originalPassword = $user->password;
        $token = Password::createToken($user);
        $user->update(['is_active' => false]);

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertForbidden();

        $this->assertSame($originalPassword, $user->fresh()->password);
    }

    public function test_admin_can_create_user_with_specific_permissions_and_manual_password(): void
    {
        $admin = $this->createSuperAdmin();
        $branch = $this->createBranch('LHR');
        $lettersView = Permission::findByName('letters.view', 'web');
        $lettersIssue = Permission::findByName('letters.issue', 'web');

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Custom Access User',
                'email' => 'custom@example.com',
                'password_mode' => 'manual',
                'password' => 'CustomPass@123',
                'password_confirmation' => 'CustomPass@123',
                'permission_ids' => [$lettersView->id, $lettersIssue->id],
                'branch_ids' => [$branch->id],
            ])
            ->assertRedirect(route('admin.users.index'));

        $user = User::query()->where('email', 'custom@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('CustomPass@123', $user->password));
        $this->assertTrue($user->can('letters.view'));
        $this->assertTrue($user->can('letters.issue'));
        $this->assertFalse($user->can('payroll.view'));

        // Update specific permissions on existing user
        $auditView = Permission::findByName('audit.view', 'web');
        $this->actingAs($admin)
            ->patch(route('admin.users.roles.update', $user), [
                'permission_ids' => [$lettersView->id, $auditView->id],
                'branch_ids' => [$branch->id],
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertTrue($user->can('audit.view'));
        $this->assertFalse($user->can('letters.issue'));
    }

    private function createSuperAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');

        return $admin;
    }

    private function createBranch(string $code): Branch
    {
        return Branch::query()->create([
            'code' => $code,
            'name' => "{$code} Branch",
            'is_active' => true,
        ]);
    }
}
