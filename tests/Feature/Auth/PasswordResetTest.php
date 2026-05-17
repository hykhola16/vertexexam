<?php

namespace Tests\Feature\Auth;

use App\Mail\PasswordResetOtpMail;
use App\Models\PasswordResetVerification;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_otp_can_be_requested(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.PASSWORDRESETWEB1'],
                ],
            ], 200),
        ]);
        Mail::fake();
        $this->configureMetaWhatsapp();

        $user = User::factory()->create();

        $response = $this->post('/forgot-password', ['identifier' => $user->email]);
        $verification = PasswordResetVerification::query()->latest('id')->firstOrFail();

        $response->assertRedirect(route('password.reset', $verification->public_token));
        Mail::assertSent(PasswordResetOtpMail::class);
    }

    public function test_reset_password_otp_can_be_requested_with_mobile_number(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.PASSWORDRESETWEB2'],
                ],
            ], 200),
        ]);
        Mail::fake();
        $this->configureMetaWhatsapp();

        $user = User::factory()->create([
            'phone' => '9876543210',
        ]);

        $response = $this->post('/forgot-password', ['identifier' => $user->phone]);
        $verification = PasswordResetVerification::query()->latest('id')->firstOrFail();

        $response->assertRedirect(route('password.reset', $verification->public_token));
        Mail::assertSent(PasswordResetOtpMail::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.PASSWORDRESETWEB3'],
                ],
            ], 200),
        ]);
        Mail::fake();
        $this->configureMetaWhatsapp();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['identifier' => $user->email]);
        $verification = PasswordResetVerification::query()->latest('id')->firstOrFail();

        $response = $this->get('/reset-password/'.$verification->public_token);

        $response->assertStatus(200);
    }

    public function test_password_can_be_reset_with_verified_otp(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.PASSWORDRESETWEB4'],
                ],
            ], 200),
        ]);
        Mail::fake();
        $this->configureMetaWhatsapp();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['identifier' => $user->email]);
        $verification = PasswordResetVerification::query()->latest('id')->firstOrFail();
        $verification->forceFill([
            'otp_hash' => Hash::make('123456'),
            'otp_expires_at' => now()->addMinutes(10),
        ])->save();

        $verifyResponse = $this->post(route('password.verify'), [
            'verification_token' => $verification->public_token,
            'otp' => '123456',
        ]);

        $verifyResponse->assertRedirect(route('password.reset', $verification->public_token));

        $response = $this->post('/reset-password', [
            'verification_token' => $verification->public_token,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));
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
