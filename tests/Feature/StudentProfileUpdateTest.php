<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\TaxonomyExam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_profile_can_be_updated_with_multipart_method_spoofing(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.PROFILEFORM1'],
                ],
            ], 200),
        ]);

        $this->configureMetaWhatsapp();

        $exam = TaxonomyExam::query()->create([
            'name' => 'Profile Update Exam',
            'slug' => 'profile-update-exam',
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'name' => 'Old Name',
            'preferred_language' => 'english',
        ]);

        Sanctum::actingAs($user);

        $response = $this->post('/api/student/profile', [
            '_method' => 'PUT',
            'name' => 'New Name',
            'phone' => '9999999999',
            'state' => 'Uttar Pradesh',
            'district' => 'Lucknow',
            'preferred_language' => 'english',
            'selected_exam_id' => (string) $exam->id,
        ]);

        $response
            ->assertStatus(202)
            ->assertJsonPath('status', 'otp_sent')
            ->assertJsonPath('verification.channel', 'whatsapp');

        $user->refresh();

        $this->assertSame('Old Name', $user->name);
        $this->assertDatabaseHas('profile_update_verifications', [
            'user_id' => $user->id,
            'status' => 'pending',
            'requested_phone' => '9999999999',
        ]);
    }

    public function test_student_profile_multipart_update_saves_directly_when_phone_is_unchanged(): void
    {
        $exam = TaxonomyExam::query()->create([
            'name' => 'Direct Save Exam',
            'slug' => 'direct-save-exam',
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'name' => 'Old Name',
            'phone' => '9999999999',
            'state' => 'Haryana',
            'district' => 'Hisar',
            'preferred_language' => 'english',
        ]);

        Sanctum::actingAs($user);

        $response = $this->post('/api/student/profile', [
            '_method' => 'PUT',
            'name' => 'Saved Name',
            'phone' => '9999999999',
            'state' => 'Rajasthan',
            'district' => 'Ajmer',
            'preferred_language' => 'english',
            'selected_exam_id' => (string) $exam->id,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'saved')
            ->assertJsonPath('user.name', 'Saved Name');

        $user->refresh();

        $this->assertSame('Saved Name', $user->name);
        $this->assertSame('9999999999', $user->phone);
        $this->assertSame('Rajasthan', $user->state);
        $this->assertSame('Ajmer', $user->district);
        $this->assertDatabaseCount('profile_update_verifications', 0);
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
