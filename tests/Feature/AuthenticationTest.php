<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\TestAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_user_can_sign_in_with_case_insensitive_email(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create([
            'email' => 'operator@example.com',
            'password' => 'secret-password',
        ]);
        $user->assignRole('super-admin');

        $response = $this->post(route('login.store'), [
            'email' => 'OPERATOR@example.com',
            'password' => 'secret-password',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        $user = User::factory()->create([
            'email' => 'inactive@example.com',
            'password' => 'secret-password',
            'is_active' => false,
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'secret-password',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_is_rate_limited_by_email_and_ip(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('login'))->post(route('login.store'), [
                'email' => 'unknown@example.com',
                'password' => 'wrong-password',
            ])->assertRedirect(route('login'));
        }

        $this->post(route('login.store'), [
            'email' => 'unknown@example.com',
            'password' => 'wrong-password',
        ])->assertTooManyRequests();
    }

    public function test_sign_out_invalidates_the_authenticated_session(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('super-admin');

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_default_seed_creates_the_fixed_test_admin_who_can_sign_in(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(TestAdminSeeder::class);

        $this->assertSame(1, User::query()->where('email', TestAdminSeeder::EMAIL)->count());

        $this->post(route('login.store'), [
            'email' => TestAdminSeeder::EMAIL,
            'password' => TestAdminSeeder::PASSWORD,
        ])->assertRedirect(route('dashboard'));
        $this->assertTrue(auth()->user()->hasRole('super-admin'));
    }
}
