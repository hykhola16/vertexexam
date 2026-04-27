<?php

namespace Tests\Feature;

use App\Models\UpgradeLoginToken;
use App\Models\User;
use App\Services\UpgradeLoginTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UpgradeLoginTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_mobile_user_can_generate_upgrade_login_token(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/generate-login-token', [
            'source' => 'android',
            'return_url' => 'vertexexam://upgrade/complete',
        ]);

        $response->assertOk();
        $upgradeUrl = (string) $response->json('upgrade_url');

        parse_str(parse_url($upgradeUrl, PHP_URL_QUERY) ?: '', $query);
        $plainToken = (string) ($query['token'] ?? '');

        $this->assertNotSame('', $plainToken);
        $this->assertDatabaseHas('upgrade_login_tokens', [
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plainToken),
            'source' => 'android',
            'return_url' => 'vertexexam://upgrade/complete',
        ]);
    }

    public function test_upgrade_link_logs_the_user_in_and_invalidates_the_token(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
        ]);

        $payload = app(UpgradeLoginTokenService::class)->issue($user, [
            'source' => 'android',
            'return_url' => 'vertexexam://upgrade/complete',
        ]);

        $response = $this->get('/upgrade?token='.$payload['token']);

        $response->assertRedirect(route('billing.plans'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('upgrade_login_tokens', [
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $payload['token']),
        ]);
        $this->assertNotNull(UpgradeLoginToken::query()->where('token_hash', hash('sha256', $payload['token']))->value('used_at'));
    }

    public function test_expired_or_used_upgrade_token_is_rejected(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
        ]);

        UpgradeLoginToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'expired-token'),
            'source' => 'android',
            'return_url' => 'vertexexam://upgrade/complete',
            'expires_at' => now()->subMinute(),
        ]);

        $response = $this->get('/upgrade?token=expired-token');

        $response->assertForbidden();
        $response->assertSee('expire ho chuka hai', false);
        $this->assertGuest();
    }
}
