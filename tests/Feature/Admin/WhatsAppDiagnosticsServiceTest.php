<?php

namespace Tests\Feature\Admin;

use App\Services\WhatsApp\WhatsAppDiagnosticsService;
use Tests\TestCase;

class WhatsAppDiagnosticsServiceTest extends TestCase
{
    public function test_determine_verdict_returns_network_blocked_when_endpoint_tcp_and_https_fail(): void
    {
        $service = new WhatsAppDiagnosticsService();

        $verdict = $service->determineVerdict(
            'https://control.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
            ['pass' => true],
            ['pass' => true],
            ['pass' => true],
            [
                'configured_endpoint' => [
                    'tcp' => ['pass' => false],
                    'https' => ['pass' => false, 'curl_errno' => 7],
                ],
            ],
        );

        $this->assertSame('network_blocked', $verdict);
    }

    public function test_determine_verdict_returns_endpoint_wrong_for_invalid_endpoint_url(): void
    {
        $service = new WhatsAppDiagnosticsService();

        $verdict = $service->determineVerdict(
            'not-a-valid-url',
            ['pass' => true],
            ['pass' => true],
            ['pass' => true],
            []
        );

        $this->assertSame('endpoint_wrong', $verdict);
    }
}
