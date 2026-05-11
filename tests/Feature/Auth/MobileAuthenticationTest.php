<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_login_returns_login_id_or_password_error_for_unknown_identifier(): void
    {
        $response = $this->postJson('/api/mobile/login', [
            'email' => 'missing-user@example.com',
            'password' => 'password',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('email');
        $response->assertJsonPath('errors.email.0', 'Your login ID or password is incorrect.');
    }

    public function test_mobile_login_returns_password_error_for_wrong_password(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/mobile/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('password');
        $response->assertJsonPath('errors.password.0', 'The password you entered is incorrect.');
    }
}
