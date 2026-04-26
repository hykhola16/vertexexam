<?php

namespace Tests\Feature\Admin;

use App\Services\WhatsApp\WhatsAppDiagnosticsService;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class WhatsAppDiagnosticsCommandTest extends TestCase
{
    public function test_whatsapp_diagnostics_command_prints_expected_sections(): void
    {
        $fake = new class extends WhatsAppDiagnosticsService
        {
            public function diagnose(string $provider = 'msg91'): array
            {
                return [
                    'provider_argument' => $provider,
                    'active_provider' => 'msg91',
                    'endpoint' => 'https://control.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
                    'sender_id' => '919466496664',
                    'auth_key' => 'abcd****wxyz',
                    'curl' => [
                        'pass' => true,
                        'version' => '8.0.0',
                        'ssl_version' => 'OpenSSL/3.0.0',
                        'error' => null,
                    ],
                    'openssl' => [
                        'pass' => true,
                        'version_text' => 'OpenSSL 3.0.0',
                        'error' => null,
                    ],
                    'dns' => [
                        'pass' => true,
                        'records' => ['172.66.144.10'],
                        'error' => null,
                    ],
                    'timeouts' => [
                        'connect_timeout_seconds' => 5,
                        'timeout_seconds' => 8,
                    ],
                    'targets' => [
                        'control_root' => [
                            'url' => 'https://control.msg91.com',
                            'tcp' => ['pass' => true, 'elapsed_ms' => 12, 'error' => null],
                            'https' => ['pass' => true, 'http_status' => 200, 'elapsed_ms' => 18, 'error' => null, 'exception_class' => null, 'curl_errno' => 0, 'response_body_preview' => 'ok'],
                        ],
                        'api_root' => [
                            'url' => 'https://api.msg91.com',
                            'tcp' => ['pass' => true, 'elapsed_ms' => 15, 'error' => null],
                            'https' => ['pass' => true, 'http_status' => 200, 'elapsed_ms' => 20, 'error' => null, 'exception_class' => null, 'curl_errno' => 0, 'response_body_preview' => 'ok'],
                        ],
                        'configured_endpoint' => [
                            'url' => 'https://control.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
                            'tcp' => ['pass' => true, 'elapsed_ms' => 16, 'error' => null],
                            'https' => ['pass' => true, 'http_status' => 405, 'elapsed_ms' => 22, 'error' => null, 'exception_class' => null, 'curl_errno' => 0, 'response_body_preview' => 'method not allowed'],
                        ],
                    ],
                    'final_verdict' => 'ok',
                ];
            }
        };

        $this->app->instance(WhatsAppDiagnosticsService::class, $fake);

        Artisan::call('whatsapp:diagnose', ['provider' => 'msg91']);
        $output = Artisan::output();

        $this->assertStringContainsString('Provider: msg91', $output);
        $this->assertStringContainsString('DNS (control.msg91.com): PASS', $output);
        $this->assertStringContainsString('TCP 443: PASS', $output);
        $this->assertStringContainsString('HTTPS GET: PASS', $output);
        $this->assertStringContainsString('Final verdict: ok', $output);
    }
}
