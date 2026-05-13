<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;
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

    public function test_mobile_login_revokes_previous_student_tokens_and_keeps_only_latest_token(): void
    {
        $user = User::factory()->create([
            'student_active_login_uuid' => 'old-session-uuid',
        ]);

        $oldPlainTextToken = $user->createToken('mobile-app', ['student-session:old-session-uuid'])->plainTextToken;

        $loginResponse = $this->postJson('/api/mobile/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $loginResponse->assertOk()
            ->assertJsonStructure(['token']);

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $oldTokenResponse = $this->withHeader('Authorization', 'Bearer '.$oldPlainTextToken)
            ->getJson('/api/user/profile');

        $oldTokenResponse->assertUnauthorized();

        $newToken = $loginResponse->json('token');
        $currentToken = PersonalAccessToken::findToken($newToken);

        $this->assertNotNull($currentToken);
        $this->assertSame($user->fresh()->id, $currentToken->tokenable_id);
        $this->assertStringContainsString(
            'student-session:',
            implode(',', (array) $currentToken->abilities)
        );
    }

    public function test_student_api_returns_single_device_logout_response_for_stale_mobile_token(): void
    {
        $user = User::factory()->create([
            'student_active_login_uuid' => 'expected-session-uuid',
        ]);

        $staleToken = $user->createToken('mobile-app', ['student-session:stale-session-uuid'])->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$staleToken)
            ->getJson('/api/user/profile');

        $response->assertUnauthorized()
            ->assertJsonPath('reason', 'single_device_login')
            ->assertJsonPath('redirect', route('login'));

        $this->assertNull(PersonalAccessToken::findToken($staleToken));
    }
}
