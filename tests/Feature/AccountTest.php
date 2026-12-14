<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_change_own_password_with_current_password(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['password' => 'old-password-123']);

        $this->actingAs($user)->get(route('account.show'))->assertOk()->assertSee('Change password');

        $this->actingAs($user)->put(route('account.password.update'), [
            'current_password' => 'old-password-123',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertRedirect(route('account.show'));

        $this->assertTrue(Hash::check('brand-new-password', $user->fresh()->password));
        $this->assertTrue(AuditLog::query()->where('event', 'account.password_changed')->where('subject_id', $user->id)->exists());
    }

    public function test_wrong_current_password_or_short_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'old-password-123']);

        $this->actingAs($user)->from(route('account.show'))->put(route('account.password.update'), [
            'current_password' => 'not-my-password',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertSessionHasErrorsIn('password', 'current_password');

        $this->actingAs($user)->from(route('account.show'))->put(route('account.password.update'), [
            'current_password' => 'old-password-123',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrorsIn('password', 'password');

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));
    }
}
