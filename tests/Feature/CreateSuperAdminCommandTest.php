<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateSuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_first_super_admin_with_a_confirmed_password(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->artisan('hazri:admin', [
            '--name' => 'Initial Administrator',
            '--email' => 'Admin@Example.com',
        ])
            ->expectsQuestion('Password (minimum 12 characters)', 'long-local-test-password')
            ->expectsQuestion('Confirm password', 'long-local-test-password')
            ->assertSuccessful();

        $user = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertTrue($user->hasRole('super-admin'));
        $this->assertTrue(Hash::check('long-local-test-password', $user->password));
    }

    public function test_it_refuses_to_create_a_second_super_admin(): void
    {
        $this->seed(RolePermissionSeeder::class);

        User::factory()->create()->assignRole('super-admin');

        $this->artisan('hazri:admin')
            ->expectsOutput('A super administrator already exists.')
            ->assertFailed();
    }
}
