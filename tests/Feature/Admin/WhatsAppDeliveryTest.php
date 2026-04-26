<?php

namespace Tests\Feature\Admin;

use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WhatsAppLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_send_a_meta_whatsapp_test_template(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.TEST123'],
                ],
            ], 200),
        ]);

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

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.settings.whatsapp.test-send'), [
            'test_phone' => '9876543210',
            'template_name' => 'vertex_result_ready',
            'template_bindings' => '{"1":"Aman","2":"142","3":"200"}',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'WhatsApp test template sent successfully.');

        $this->assertDatabaseHas('whats_app_logs', [
            'provider' => 'meta',
            'template_name' => 'vertex_result_ready',
            'status' => 'sent',
            'normalized_phone' => '919876543210',
        ]);

        Http::assertSent(function ($request) {
            return str_contains((string) $request->url(), '/123456789/messages')
                && data_get($request->data(), 'template.name') === 'vertex_result_ready'
                && data_get($request->data(), 'template.components.0.parameters.0.text') === 'Aman';
        });
    }

    public function test_admin_can_send_whatsapp_notice_to_student(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [
                    ['id' => 'wamid.NOTICE456'],
                ],
            ], 200),
        ]);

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

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'phone' => '9999999999',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.students.whatsapp-notice', $student), [
            'notice_title' => 'Mock center maintenance tonight',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'WhatsApp notice sent to student.');

        $log = WhatsAppLog::query()->latest('id')->first();

        $this->assertNotNull($log);
        $this->assertSame('vertex_admin_notice', $log->template_name);
        $this->assertSame('sent', $log->status);
        $this->assertSame($student->id, $log->user_id);
    }
}
