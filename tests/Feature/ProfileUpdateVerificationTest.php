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

    public function test_mobile_api_saves_profile_directly_when_mobile_number_is_unchanged(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'phone' => '9999999999',
            'state' => 'Haryana',
            'district' => 'Hisar',
        ]);

        Sanctum::actingAs($user);

        $response = $this->putJson('/api/student/profile', [
            'name' => 'Direct Mobile Save',
            'email' => $user->email,
            'phone' => '9999999999',
            'state' => 'Rajasthan',
            'district' => 'Ajmer',
            'preferred_language' => 'english',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'saved')
            ->assertJsonPath('user.name', 'Direct Mobile Save');

        $user->refresh();

        $this->assertSame('Direct Mobile Save', $user->name);
        $this->assertSame('9999999999', $user->phone);
        $this->assertSame('Rajasthan', $user->state);
        $this->assertSame('Ajmer', $user->district);
        $this->assertDatabaseCount('profile_update_verifications', 0);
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

    public function test_mobile_api_can_verify_using_matching_token_even_if_newer_pending_row_exists(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.MOBILEOTP4'],
                ],
            ], 200),
        ]);

        $this->configureMetaWhatsapp();

        $user = User::factory()->create([
            'role' => 'student',
            'phone' => '9999999999',
        ]);

        $older = ProfileUpdateVerification::query()->create([
            'user_id' => $user->id,
            'public_token' => 'profile-token-older',
            'status' => 'pending',
            'requested_from' => 'student_app',
            'requested_phone' => '9876543210',
            'requested_phone_country_code' => '+91',
            'requested_normalized_phone' => '919876543210',
            'pending_payload' => [
                'name' => 'Token Matched User',
                'phone' => '9876543210',
                'phone_country_code' => '+91',
                'normalized_phone' => '919876543210',
                'preferred_language' => 'english',
            ],
            'otp_hash' => Hash::make('123456'),
            'otp_expires_at' => now()->addMinutes(10),
        ]);

        ProfileUpdateVerification::query()->create([
            'user_id' => $user->id,
            'public_token' => 'profile-token-newer',
            'status' => 'pending',
            'requested_from' => 'student_app',
            'requested_phone' => '9123456789',
            'requested_phone_country_code' => '+91',
            'requested_normalized_phone' => '919123456789',
            'pending_payload' => [
                'name' => 'Newer Pending User',
                'phone' => '9123456789',
                'phone_country_code' => '+91',
                'normalized_phone' => '919123456789',
                'preferred_language' => 'english',
            ],
            'otp_hash' => Hash::make('654321'),
            'otp_expires_at' => now()->addMinutes(10),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/student/profile/verify', [
            'verification_token' => $older->public_token,
            'otp' => '123456',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'verified')
            ->assertJsonPath('user.name', 'Token Matched User');

        $user->refresh();

        $this->assertSame('Token Matched User', $user->name);
        $this->assertDatabaseHas('profile_update_verifications', [
            'id' => $older->id,
            'status' => 'verified',
        ]);
    }

    public function test_mobile_api_treats_repeat_verify_request_for_same_token_as_success(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'name' => 'Repeat Verify User',
        ]);

        $verification = ProfileUpdateVerification::query()->create([
            'user_id' => $user->id,
            'public_token' => 'profile-token-repeat-ok',
            'status' => 'verified',
            'requested_from' => 'student_app',
            'requested_phone' => '9876543210',
            'requested_phone_country_code' => '+91',
            'requested_normalized_phone' => '919876543210',
            'pending_payload' => [
                'name' => 'Repeat Verify User',
                'phone' => '9876543210',
                'phone_country_code' => '+91',
                'normalized_phone' => '919876543210',
                'preferred_language' => 'english',
            ],
            'verified_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/student/profile/verify', [
            'verification_token' => $verification->public_token,
            'otp' => '123456',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'verified')
            ->assertJsonPath('user.name', 'Repeat Verify User');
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
