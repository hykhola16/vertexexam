<?php

namespace Tests\Feature\Admin;

use App\Mail\AdminSettingsTestMail;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppDiagnosticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PlatformSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_the_settings_workspace(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.settings.index'));

        $response->assertOk();
        $response->assertSeeText('Settings Sections');
        $response->assertSeeText('Website Preview');
        $response->assertSeeText('SMTP Mail Settings');
        $response->assertSeeText('Incoming Mail (IMAP)');
        $response->assertSeeText('vertex_otp_register');
        $response->assertSeeText('One-Click WhatsApp Diagnostics');
        $response->assertSeeText('AI Questions Model');
    }

    public function test_admin_can_save_ai_questions_provider_settings(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.settings.ai-questions.update'), [
            'active_provider' => 'gemini',
            'prompt_version' => 'v2',
            'openai_api_key' => 'openai-secret',
            'openai_model' => 'gpt-4.1-mini',
            'openai_endpoint' => 'https://api.openai.com/v1/chat/completions',
            'openai_timeout' => 45,
            'openai_temperature' => 0.4,
            'openai_max_output_tokens' => 4096,
            'gemini_api_key' => 'gemini-secret',
            'gemini_model' => 'gemini-2.5-flash-lite',
            'gemini_endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
            'gemini_timeout' => 40,
            'gemini_temperature' => 0.3,
            'gemini_max_output_tokens' => 8192,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'AI Questions provider settings saved.');

        $settings = app(\App\Services\PlatformSettingsService::class)->section('ai_questions');

        $this->assertSame('gemini', $settings['active_provider']);
        $this->assertSame('v2', $settings['prompt_version']);
        $this->assertSame('gemini-2.5-flash-lite', $settings['gemini_model']);
        $this->assertSame('gpt-4.1-mini', $settings['openai_model']);
    }

    public function test_admin_can_save_branding_assets_and_copy(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.settings.branding.update'), [
            'website_name' => 'Exam Orbit',
            'website_title' => 'Exam Orbit | Guided Prep',
            'website_tagline' => 'Guided Prep',
            'website_meta_description' => 'Adaptive exam prep for web and Android.',
            'app_name' => 'Exam Orbit App',
            'app_title' => 'Continue your prep on Android.',
            'app_tagline' => 'Sign in and keep your study flow moving.',
            'website_logo' => UploadedFile::fake()->image('website-logo.png', 512, 512),
            'app_logo' => UploadedFile::fake()->image('app-logo.png', 512, 512),
            'favicon' => UploadedFile::fake()->image('favicon.png', 512, 512),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Website and app branding saved.');

        $record = SystemSetting::query()
            ->where('key', 'platform_settings.branding')
            ->first();

        $this->assertNotNull($record);
        $this->assertSame('Exam Orbit', data_get($record->value, 'website_name'));
        $this->assertNotEmpty(data_get($record->value, 'website_logo_path'));
        $this->assertNotEmpty(data_get($record->value, 'app_logo_path'));
        $this->assertNotEmpty(data_get($record->value, 'favicon_path'));

        Storage::disk('public')->assertExists(data_get($record->value, 'website_logo_path'));
        Storage::disk('public')->assertExists(data_get($record->value, 'app_logo_path'));
        Storage::disk('public')->assertExists(data_get($record->value, 'favicon_path'));
    }

    public function test_public_platform_config_returns_saved_branding(): void
    {
        SystemSetting::query()->create([
            'group' => 'platform_settings',
            'key' => 'platform_settings.branding',
            'value' => [
                'website_name' => 'Exam Orbit',
                'website_title' => 'Exam Orbit | Guided Prep',
                'website_tagline' => 'Guided Prep',
                'website_meta_description' => 'Adaptive exam prep for web and Android.',
                'website_logo_path' => null,
                'app_name' => 'Exam Orbit App',
                'app_title' => 'Continue your prep on Android.',
                'app_tagline' => 'Sign in and keep your study flow moving.',
                'app_logo_path' => null,
                'favicon_path' => null,
            ],
        ]);

        $response = $this->getJson('/api/public/platform-config');

        $response->assertOk();
        $response->assertJsonPath('branding.website_name', 'Exam Orbit');
        $response->assertJsonPath('branding.app_name', 'Exam Orbit App');
    }

    public function test_admin_can_send_a_test_mail_from_settings(): void
    {
        Mail::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.settings.smtp.test-mail'), [
            'test_email' => 'owner@example.com',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Test mail sent to owner@example.com.');

        Mail::assertSent(AdminSettingsTestMail::class, function (AdminSettingsTestMail $mail) {
            return $mail->hasTo('owner@example.com');
        });
    }

    public function test_admin_can_save_outgoing_and_incoming_mail_settings(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.settings.smtp.update'), [
            'enabled' => '1',
            'host' => 'smtp.stackmail.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'support@vertexexam.in',
            'password' => 'smtp-secret',
            'from_name' => 'Vertex Exam',
            'from_address' => 'support@vertexexam.in',
            'timeout' => 20,
            'imap_enabled' => '1',
            'imap_host' => 'imap.stackmail.com',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'imap_username' => 'support@vertexexam.in',
            'imap_password' => 'imap-secret',
            'imap_timeout' => 25,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Mail settings saved.');

        $record = SystemSetting::query()
            ->where('key', 'platform_settings.smtp')
            ->first();

        $this->assertNotNull($record);
        $this->assertTrue((bool) data_get($record->value, 'enabled'));
        $this->assertSame('smtp.stackmail.com', data_get($record->value, 'host'));
        $this->assertSame(587, data_get($record->value, 'port'));
        $this->assertTrue((bool) data_get($record->value, 'imap_enabled'));
        $this->assertSame('imap.stackmail.com', data_get($record->value, 'imap_host'));
        $this->assertSame(993, data_get($record->value, 'imap_port'));
        $this->assertSame('ssl', data_get($record->value, 'imap_encryption'));
    }

    public function test_legacy_default_from_address_falls_back_to_smtp_username(): void
    {
        SystemSetting::query()->create([
            'group' => 'platform_settings',
            'key' => 'platform_settings.smtp',
            'value' => [
                'enabled' => true,
                'host' => 'smtp.vesbuzz.com',
                'port' => 587,
                'encryption' => 'tls',
                'username' => 'support@vertexexam.in',
                'password' => Crypt::encryptString('smtp-secret'),
                'from_name' => 'Vertex Exam',
                'from_address' => 'noreply@vertexexam.ai',
                'timeout' => 15,
                'imap_enabled' => false,
                'imap_host' => '',
                'imap_port' => 993,
                'imap_encryption' => 'ssl',
                'imap_username' => '',
                'imap_password' => '',
                'imap_timeout' => 15,
            ],
        ]);

        $service = app(\App\Services\PlatformSettingsService::class);
        $smtp = $service->section('smtp');

        $this->assertSame('support@vertexexam.in', $smtp['from_address']);

        $service->applyRuntimeConfig();

        $this->assertSame('support@vertexexam.in', config('mail.from.address'));
    }

    public function test_admin_can_save_cashfree_mobile_return_url(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.settings.payments.update'), [
            'cashfree_enabled' => 1,
            'cashfree_app_id' => 'cf-app-id',
            'cashfree_secret_key' => 'cf-secret',
            'cashfree_environment' => 'live',
            'cashfree_return_url' => 'https://vertexexam.in/payments/cashfree/return/{payment_order_id}',
            'cashfree_mobile_return_url' => 'vertexexam://cashfree-return',
            'cashfree_notify_url' => 'https://vertexexam.in/payments/cashfree/webhook',
            'cashfree_webhook_secret' => 'cf-webhook-secret',
            'upgrade_mode' => 'website_redirect',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Cashfree website payment settings saved.');

        $payments = app(\App\Services\PlatformSettingsService::class)->section('payments');

        $this->assertTrue($payments['cashfree_enabled']);
        $this->assertSame('vertexexam://cashfree-return', $payments['cashfree_mobile_return_url']);

        app(\App\Services\PlatformSettingsService::class)->applyRuntimeConfig();

        $this->assertSame('vertexexam://cashfree-return', config('services.cashfree.mobile_return_url'));
    }

    public function test_admin_can_save_vini_mock_insight_timing_settings(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.settings.vini.update'), [
            'subject_percentile_min_sample' => 50,
            'mock_subject_time_overrides' => [
                'mathematics' => ['easy' => 45, 'medium' => 65, 'hard' => 90],
                'science' => ['easy' => 15, 'medium' => 20, 'hard' => 25],
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Vini mock insight timing saved.');

        $record = SystemSetting::query()
            ->where('key', 'platform_settings.vini')
            ->first();

        $this->assertNotNull($record);
        $this->assertSame(50, data_get($record->value, 'subject_percentile_min_sample'));
        $this->assertSame(45, data_get($record->value, 'mock_subject_time_overrides.mathematics.easy'));
        $this->assertSame(25, data_get($record->value, 'mock_subject_time_overrides.science.hard'));
    }

    public function test_admin_can_toggle_ask_vini_ui_from_dashboard_control(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->patch(route('admin.settings.vini.toggle'), [
            'enabled' => 0,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Ask Vini is now disabled across the student UI.');

        $this->assertFalse(app(\App\Services\PlatformSettingsService::class)->section('vini')['enabled']);

        $response = $this->actingAs($admin)->patch(route('admin.settings.vini.toggle'), [
            'enabled' => 1,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Ask Vini is now enabled across the student UI.');

        $this->assertTrue(app(\App\Services\PlatformSettingsService::class)->section('vini')['enabled']);
    }

    public function test_smtp_certificate_mismatch_returns_a_friendly_validation_error(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        Mail::shouldReceive('to')
            ->once()
            ->andThrow(new RuntimeException(
                "Connection could not be established with host \"ssl://smtp.vertexexam.in:465\": stream_socket_client(): Peer certificate CN=`*.stackmail.com' did not match expected CN=`smtp.vertexexam.in'"
            ));

        $response = $this->from(route('admin.settings.index'))
            ->actingAs($admin)
            ->post(route('admin.settings.smtp.test-mail'), [
                'test_email' => 'owner@example.com',
            ]);

        $response->assertRedirect(route('admin.settings.index'));
        $response->assertSessionHasErrors([
            'test_email' => 'SMTP SSL certificate mismatch: the server presented certificate "*.stackmail.com" but your host is "smtp.vertexexam.in". Use the provider SMTP host that matches the certificate, or switch to TLS on port 587 if your mail provider recommends that setup.',
        ]);
    }

    public function test_admin_can_save_whatsapp_template_registry_settings(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.settings.whatsapp.update'), [
            'active_provider' => 'meta',
            'meta_enabled' => '1',
            'meta_access_token' => 'meta-token',
            'meta_phone_number_id' => '123456',
            'meta_business_account_id' => '654321',
            'meta_verify_token' => 'verify-token',
            'meta_graph_version' => 'v23.0',
            'template_language' => 'en_US',
            'meta_template_namespace' => 'vertex_exam',
            'msg91_enabled' => '1',
            'msg91_auth_key' => 'msg91-key',
            'msg91_sender_id' => 'VERTEX',
            'msg91_template_id' => 'legacy-default',
            'msg91_endpoint' => 'https://control.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
            'msg91_template_ids' => [
                'vertex_otp_register' => 'MSG91-OTP',
                'vertex_result_ready' => 'MSG91-RESULT',
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'WhatsApp integration settings saved.');

        $record = SystemSetting::query()
            ->where('key', 'platform_settings.whatsapp')
            ->first();

        $this->assertNotNull($record);
        $this->assertSame('meta', data_get($record->value, 'active_provider'));
        $this->assertSame('en_US', data_get($record->value, 'template_language'));
        $this->assertSame('vertex_exam', data_get($record->value, 'meta_template_namespace'));
        $this->assertSame('v23.0', data_get($record->value, 'meta_graph_version'));
        $this->assertSame('MSG91-OTP', data_get($record->value, 'msg91_template_ids.vertex_otp_register'));
        $this->assertSame('', data_get($record->value, 'msg91_template_ids.vertex_payment_success'));

        $page = $this->actingAs($admin)->get(route('admin.settings.index'));

        $page->assertOk();
        $page->assertSee('data-persisted-value="msg91-key"', false);
        $page->assertSee('data-persisted-value="VERTEX"', false);
    }

    public function test_admin_can_save_msg91_settings_from_current_form_payload_without_template_language(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.settings.whatsapp.update'), [
            'active_provider' => 'msg91',
            'meta_graph_version' => 'v23.0',
            'msg91_enabled' => '1',
            'msg91_auth_key' => 'server-key',
            'msg91_sender_id' => '919466496664',
            'msg91_endpoint' => 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'WhatsApp integration settings saved.');

        $record = SystemSetting::query()
            ->where('key', 'platform_settings.whatsapp')
            ->first();

        $this->assertNotNull($record);
        $this->assertSame('msg91', data_get($record->value, 'active_provider'));
        $this->assertTrue((bool) data_get($record->value, 'msg91_enabled'));
        $this->assertSame('919466496664', data_get($record->value, 'msg91_sender_id'));
        $this->assertSame('en_US', data_get($record->value, 'template_language'));
    }

    public function test_blank_msg91_auth_key_does_not_clear_existing_saved_value(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        SystemSetting::query()->create([
            'group' => 'platform_settings',
            'key' => 'platform_settings.whatsapp',
            'value' => [
                'active_provider' => 'none',
                'meta_enabled' => false,
                'meta_access_token' => '',
                'meta_phone_number_id' => '',
                'meta_business_account_id' => '',
                'meta_verify_token' => '',
                'meta_graph_version' => 'v23.0',
                'template_language' => 'en_US',
                'meta_template_namespace' => '',
                'msg91_enabled' => true,
                'msg91_auth_key' => ['encrypted' => true, 'payload' => Crypt::encryptString('saved-key')],
                'msg91_sender_id' => 'OLD-SENDER',
                'msg91_template_id' => '',
                'msg91_endpoint' => 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
                'msg91_template_ids' => [],
            ],
        ]);

        $response = $this->actingAs($admin)->put(route('admin.settings.whatsapp.update'), [
            'active_provider' => 'msg91',
            'meta_graph_version' => 'v23.0',
            'msg91_enabled' => '1',
            'msg91_auth_key' => '',
            'msg91_sender_id' => 'NEW-SENDER',
            'msg91_endpoint' => 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'WhatsApp integration settings saved.');

        $settings = app(\App\Services\PlatformSettingsService::class)->section('whatsapp');

        $this->assertSame('saved-key', $settings['msg91_auth_key']);
        $this->assertSame('NEW-SENDER', $settings['msg91_sender_id']);
    }

    public function test_admin_can_run_whatsapp_diagnostics_from_settings(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $fake = new class extends WhatsAppDiagnosticsService
        {
            public function diagnose(string $provider = 'msg91'): array
            {
                return [
                    'provider_argument' => $provider,
                    'active_provider' => 'msg91',
                    'endpoint' => 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
                    'sender_id' => '919466496664',
                    'auth_key' => 'abcd****wxyz',
                    'curl' => ['pass' => true, 'version' => '8.0.0', 'ssl_version' => 'OpenSSL/3.0.0'],
                    'openssl' => ['pass' => true, 'version_text' => 'OpenSSL 3.0.0'],
                    'dns' => ['pass' => true, 'records' => ['104.20.47.160']],
                    'timeouts' => ['connect_timeout_seconds' => 5, 'timeout_seconds' => 8],
                    'targets' => [
                        'api_root' => [
                            'url' => 'https://api.msg91.com',
                            'tcp' => ['pass' => true, 'elapsed_ms' => 10, 'errno' => 0],
                            'https' => ['pass' => true, 'http_status' => 200, 'elapsed_ms' => 25, 'curl_errno' => 0],
                        ],
                    ],
                    'final_verdict' => 'ok',
                ];
            }
        };

        $this->app->instance(WhatsAppDiagnosticsService::class, $fake);

        $response = $this->actingAs($admin)
            ->post(route('admin.settings.whatsapp.diagnose'), [
                'provider' => 'msg91',
            ]);

        $response->assertRedirect(route('admin.settings.index'));
        $response->assertSessionHas('status', 'WhatsApp diagnostics completed.');

        $page = $this->actingAs($admin)->get(route('admin.settings.index'));

        $page->assertOk();
        $page->assertSeeText('One-Click WhatsApp Diagnostics');
        $page->assertSeeText('Final verdict');
        $page->assertSeeText('api.msg91.com');
    }
}
