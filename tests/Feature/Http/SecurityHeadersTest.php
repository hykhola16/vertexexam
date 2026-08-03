<?php

namespace Tests\Feature\Http;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_attached_to_web_responses(): void
    {
        $response = $this->get(route('health'));

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Permissions-Policy');
        $response->assertHeader('Content-Security-Policy-Report-Only');
        $response->assertHeaderMissing('Content-Security-Policy');
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_only_for_secure_requests_when_enabled(): void
    {
        config()->set('security_headers.hsts.enabled', true);

        $insecureResponse = $this->get(route('health'));
        $insecureResponse->assertHeaderMissing('Strict-Transport-Security');

        $secureResponse = $this->withServerVariables([
            'HTTPS' => 'on',
            'REQUEST_SCHEME' => 'https',
            'SERVER_PORT' => 443,
        ])->get('https://localhost/health');

        $secureResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}
