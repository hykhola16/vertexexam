<?php

namespace Tests\Feature;

use App\Services\Payments\CashfreeService;
use App\Services\PlatformSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformSettingsPaymentsFallbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_env_cashfree_config_survives_runtime_bootstrap_without_saved_platform_settings(): void
    {
        config()->set('services.cashfree.enabled', true);
        config()->set('services.cashfree.app_id', 'env-cashfree-app-id');
        config()->set('services.cashfree.secret_key', 'env-cashfree-secret');
        config()->set('services.cashfree.environment', 'live');
        config()->set('services.cashfree.return_url', 'https://vertexexam.in/payments/cashfree/return/{payment_order_id}');
        config()->set('services.cashfree.notify_url', 'https://vertexexam.in/payments/cashfree/webhook');
        config()->set('services.cashfree.webhook_secret', 'env-webhook-secret');
        config()->set('services.cashfree.mobile_return_url', 'vertexexam://cashfree-return');
        config()->set('services.cashfree.api_version', '2023-08-01');

        $service = app(PlatformSettingsService::class);

        $this->assertSame([
            'cashfree_enabled' => true,
            'cashfree_app_id' => 'env-cashfree-app-id',
            'cashfree_secret_key' => 'env-cashfree-secret',
            'cashfree_environment' => 'live',
            'cashfree_return_url' => 'https://vertexexam.in/payments/cashfree/return/{payment_order_id}',
            'cashfree_mobile_return_url' => 'vertexexam://cashfree-return',
            'cashfree_notify_url' => 'https://vertexexam.in/payments/cashfree/webhook',
            'cashfree_webhook_secret' => 'env-webhook-secret',
            'upgrade_mode' => 'website_redirect',
        ], $service->section('payments'));

        $service->applyRuntimeConfig();

        $this->assertTrue(config('services.cashfree.enabled'));
        $this->assertSame('env-cashfree-app-id', config('services.cashfree.app_id'));
        $this->assertSame('env-cashfree-secret', config('services.cashfree.secret_key'));
        $this->assertSame('vertexexam://cashfree-return', config('services.cashfree.mobile_return_url'));
        $this->assertSame('2023-08-01', config('services.cashfree.api_version'));
        $this->assertTrue(app(CashfreeService::class)->configured());
    }
}
