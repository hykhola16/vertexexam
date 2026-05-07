<?php

namespace Tests\Feature;

use App\Models\ProfileUpdateVerification;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileUpdateVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_api_requests_profile_update_otp_without_updating_user_immediately(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.MOBILEOTP1'],
                ],
            ], 200),
        ]);

        $this->configureMetaWhatsapp();

        $user = User::factory()->create([
            'role' => 'student',
            'phone' => '9999999999',
        ]);
        $originalName = $user->name;

        Sanctum::actingAs($user);

        $response = $this->putJson('/api/student/profile', [
            'name' => 'Mobile Updated',
            'email' => $user->email,
            'phone' => '9876543210',
            'preferred_language' => 'english',
        ]);

        $response
            ->assertStatus(202)
            ->assertJsonPath('status', 'otp_sent')
            ->assertJsonPath('verification.channel', 'whatsapp');

        $this->assertSame($originalName, $user->fresh()->name);
        $this->assertDatabaseHas('profile_update_verifications', [
            'user_id' => $user->id,
            'status' => 'pending',
            'requested_phone' => '9876543210',
        ]);
    }

    public function test_mobile_api_verifies_profile_update_otp_and_applies_changes(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.MOBILEOTP2'],
                ],
            ], 200),
        ]);

        $this->configureMetaWhatsapp();

        $user = User::factory()->create([
            'role' => 'student',
            'phone' => '9999999999',
        ]);

        Sanctum::actingAs($user);

        $this->putJson('/api/student/profile', [
            'name' => 'Verified User',
            'email' => $user->email,
            'phone' => '9876543210',
            'preferred_language' => 'english',
        ]);

        $verification = ProfileUpdateVerification::query()->latest('id')->first();

        $this->assertNotNull($verification);

        $verification->forceFill([
            'otp_hash' => Hash::make('123456'),
        ])->save();

        $response = $this->postJson('/api/student/profile/verify', [
            'verification_token' => $verification->public_token,
            'otp' => '123456',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'verified')
            ->assertJsonPath('user.name', 'Verified User');

        $user->refresh();

        $this->assertSame('Verified User', $user->name);
        $this->assertSame('9876543210', $user->phone);
        $this->assertDatabaseHas('profile_update_verifications', [
            'id' => $verification->id,
            'status' => 'verified',
        ]);
    }

    public function test_mobile_api_resends_profile_update_otp_for_pending_request(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.MOBILEOTP3'],
                ],
            ], 200),
        ]);

        $this->configureMetaWhatsapp();

        $user = User::factory()->create([
            'role' => 'student',
            'phone' => '9999999999',
        ]);

        $verification = ProfileUpdateVerification::query()->create([
            'user_id' => $user->id,
            'public_token' => 'profile-token-1',
            'status' => 'pending',
            'requested_from' => 'android_app',
            'requested_phone' => '9876543210',
            'requested_phone_country_code' => '+91',
            'requested_normalized_phone' => '919876543210',
            'pending_payload' => [
                'name' => 'Pending User',
                'phone' => '9876543210',
                'phone_country_code' => '+91',
                'normalized_phone' => '919876543210',
                'preferred_language' => 'english',
            ],
            'resend_available_at' => now()->subMinute(),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/student/profile/resend', [
            'verification_token' => $verification->public_token,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'otp_sent')
            ->assertJsonPath('verification.channel', 'whatsapp');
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
