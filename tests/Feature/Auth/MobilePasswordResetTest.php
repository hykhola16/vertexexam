<?php

namespace Tests\Feature\Auth;

use App\Mail\PasswordResetOtpMail;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MobilePasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_password_reset_can_be_requested_with_mobile_number(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.PASSWORDRESET1'],
                ],
            ], 200),
        ]);

        Mail::fake();
        $this->configureMetaWhatsapp();

        $user = User::factory()->create([
            'phone' => '9876543210',
        ]);

        $response = $this->postJson('/api/mobile/password/forgot', [
            'identifier' => $user->phone,
        ]);

        $response
            ->assertStatus(202)
            ->assertJsonPath('status', 'otp_sent')
            ->assertJsonPath('verification.destinations.email', $user->email);

        Mail::assertSent(PasswordResetOtpMail::class);
        $this->assertDatabaseHas('password_reset_verifications', [
            'user_id' => $user->id,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => 'pending',
        ]);
    }

    public function test_mobile_password_reset_continues_when_email_delivery_fails_but_whatsapp_succeeds(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.PASSWORDRESET2'],
                ],
            ], 200),
        ]);
        $this->configureMetaWhatsapp();

        Mail::shouldReceive('to')->once()->andReturnSelf();
        Mail::shouldReceive('send')->once()->andThrow(new \RuntimeException('SMTP offline'));

        $user = User::factory()->create([
            'phone' => '9876543210',
        ]);

        $response = $this->postJson('/api/mobile/password/forgot', [
            'identifier' => $user->phone,
        ]);

        $response
            ->assertStatus(202)
            ->assertJsonPath('status', 'otp_sent')
            ->assertJsonPath('verification.destinations.whatsapp', '+91 9876543210')
            ->assertJsonPath('verification.destinations.email', null);

        $this->assertDatabaseHas('password_reset_verifications', [
            'user_id' => $user->id,
            'status' => 'pending',
        ]);
    }

    protected function configureMetaWhatsapp(): void
    {
        SystemSetting::query()->create([
            'group' => 'platform_settings',
            'key' => 'platform_settings.whatsapp',
            'value' => [
                'active_provider' => 'meta',
                'meta_enabled' => true,
                'meta_access_token' => 'meta-token',
                'meta_phone_number_id' => '123456789',
                'meta_business_account_id' => '987654321',
                'meta_verify_token' => 'verify-token',
                'meta_graph_version' => 'v23.0',
                'template_language' => 'en_US',
                'meta_template_namespace' => '',
                'msg91_enabled' => false,
                'msg91_auth_key' => '',
                'msg91_sender_id' => '',
                'msg91_template_id' => '',
                'msg91_endpoint' => 'https://control.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
                'msg91_template_ids' => [
                    'vertex_otp_register' => '',
                    'vertex_result_ready' => '',
                    'vertex_trial_ending' => '',
                    'vertex_plan_expiry' => '',
                    'vertex_payment_success' => '',
                    'vertex_admin_notice' => '',
                ],
            ],
        ]);
    }
}
