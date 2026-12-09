<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_request_uses_the_same_response_for_known_and_unknown_accounts(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'employee@example.com']);

        $knownResponse = $this->from(route('password.request'))->post(route('password.email'), [
            'email' => 'EMPLOYEE@example.com',
        ]);

        $knownResponse->assertRedirect(route('password.request'));
        $knownResponse->assertSessionHas('status', $this->genericResetStatus());
        Notification::assertSentTo($user, ResetPassword::class);

        Notification::fake();

        $unknownResponse = $this->from(route('password.request'))->post(route('password.email'), [
            'email' => 'unknown@example.com',
        ]);

        $unknownResponse->assertRedirect(route('password.request'));
        $unknownResponse->assertSessionHas('status', $this->genericResetStatus());
        Notification::assertNothingSent();
    }

    public function test_active_user_can_reset_password_with_a_valid_token(): void
    {
        $user = User::factory()->create(['email' => 'employee@example.com']);
        $token = Password::createToken($user);

        $response = $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ]);

        $response->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('new-secure-password', $user->fresh()->password));
    }

    public function test_inactive_accounts_do_not_receive_password_reset_notifications(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'email' => 'inactive@example.com',
            'is_active' => false,
        ]);

        $response = $this->from(route('password.request'))->post(route('password.email'), [
            'email' => $user->email,
        ]);

        $response->assertSessionHas('status', $this->genericResetStatus());
        Notification::assertNothingSent();
    }

    private function genericResetStatus(): string
    {
        return 'If an active account exists for that email, password reset instructions have been sent.';
    }
}
