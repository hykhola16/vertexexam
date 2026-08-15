<?php

namespace Tests\Unit;

use App\Services\Payments\CashfreeService;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class CashfreeServiceTest extends TestCase
{
    public function test_gateway_failure_does_not_expose_raw_response_body(): void
    {
        config()->set('services.cashfree.enabled', true);
        config()->set('services.cashfree.app_id', 'test-app');
        config()->set('services.cashfree.secret_key', 'test-secret');
        config()->set('services.cashfree.environment', 'sandbox');

        Http::fake([
            '*' => Http::response([
                'code' => 'order_not_found',
                'message' => 'Sensitive customer data: 8059175514',
            ], 404, ['x-request-id' => 'cf-request-123']),
        ]);

        try {
            app(CashfreeService::class)->fetchOrder('missing-order');
            $this->fail('Expected a gateway exception.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('HTTP 404', $exception->getMessage());
            $this->assertStringContainsString('order_not_found', $exception->getMessage());
            $this->assertStringContainsString('cf-request-123', $exception->getMessage());
            $this->assertStringNotContainsString('8059175514', $exception->getMessage());
            $this->assertStringNotContainsString('Sensitive customer data', $exception->getMessage());
        }
    }
}
