<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_users_can_log_in_with_email_and_password(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/mobile/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'token',
                'user' => ['id', 'email'],
            ]);
    }

    public function test_mobile_users_can_log_in_with_10_digit_phone_and_password(): void
    {
        $user = User::factory()->create([
            'phone' => '9876543210',
        ]);

        $response = $this->postJson('/api/mobile/login', [
            'email' => '9876543210',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }
}
