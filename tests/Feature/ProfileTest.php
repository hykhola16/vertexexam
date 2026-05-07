<?php

namespace Tests\Feature;

use App\Models\AccountDeletionRequest;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_update_request_requires_otp_verification_before_changes_are_saved(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.PROFILE123'],
                ],
            ], 200),
        ]);

        $this->configureMetaWhatsapp();

        $user = User::factory()->create();

        $originalName = $user->name;

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
                'phone' => '9876543210',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame($originalName, $user->name);
        $this->assertDatabaseHas('profile_update_verifications', [
            'user_id' => $user->id,
            'status' => 'pending',
            'delivery_channel' => 'whatsapp',
        ]);
    }

    public function test_profile_changes_are_applied_after_correct_otp_verification(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.PROFILE456'],
                ],
            ], 200),
        ]);

        $this->configureMetaWhatsapp();

        $user = User::factory()->create([
            'phone' => '9999999999',
        ]);

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Updated User',
            'email' => $user->email,
            'phone' => '9876543210',
        ]);

        $verification = \App\Models\ProfileUpdateVerification::query()->latest('id')->first();

        $this->assertNotNull($verification);
        $verification->forceFill([
            'otp_hash' => \Illuminate\Support\Facades\Hash::make('123456'),
        ])->save();

        $response = $this
            ->actingAs($user)
            ->post('/profile/verify', [
                'verification_token' => $verification->public_token,
                'otp' => '123456',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Updated User', $user->name);
        $this->assertSame('9876543210', $user->phone);
        $this->assertDatabaseHas('profile_update_verifications', [
            'id' => $verification->id,
            'status' => 'verified',
        ]);
    }

    public function test_user_can_schedule_their_account_for_deletion(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
                'confirmation' => 'DELETE',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh());
        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->id,
            'status' => 'pending',
            'source' => 'website',
        ]);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
                'confirmation' => 'DELETE',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_user_can_withdraw_their_account_deletion_request(): void
    {
        $user = User::factory()->create();

        AccountDeletionRequest::query()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'source' => 'website',
            'user_name' => $user->name,
            'user_email' => $user->email,
            'user_phone' => $user->phone,
            'requested_at' => now(),
            'scheduled_for' => now()->addDays(7),
        ]);

        $response = $this
            ->actingAs($user)
            ->post('/profile/delete-request/withdraw');

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->id,
            'status' => 'withdrawn',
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
