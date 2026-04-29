<?php

namespace Tests\Feature\Admin;

use App\Services\WhatsApp\Providers\Msg91WhatsAppProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class Msg91WhatsAppProviderTest extends TestCase
{
    public function test_msg91_provider_sends_template_with_dynamic_body_variables(): void
    {
        Http::fake([
            'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/' => Http::response([
                'request_id' => 'msg91-request-123',
            ], 200),
        ]);

        Log::spy();

        config([
            'services.whatsapp.msg91.enabled' => true,
            'services.msg91.authkey' => 'msg91-auth-key',
            'services.msg91.number' => '919466496664',
            'services.msg91.endpoint' => 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
            'services.msg91.timeout' => 20,
        ]);

        $provider = app(Msg91WhatsAppProvider::class);

        $result = $provider->sendTemplate('918053340645', [
            'name' => 'vertex_admin_notice',
            'language' => 'en',
        ], [
            1 => 'Aman',
            2 => 'System upgrade',
        ], [
            'event' => 'test',
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('msg91-request-123', $result['message_id']);

        Http::assertSent(function (Request $request) {
            return (string) $request->url() === 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/'
                && $request->header('authkey')[0] === 'msg91-auth-key'
                && data_get($request->data(), 'integrated_number') === '919466496664'
                && data_get($request->data(), 'payload.template.name') === 'vertex_admin_notice'
                && data_get($request->data(), 'payload.template.to_and_components.0.to.0') === '918053340645'
                && data_get($request->data(), 'payload.template.to_and_components.0.components.body_1.value') === 'Aman'
                && data_get($request->data(), 'payload.template.to_and_components.0.components.body_2.value') === 'System upgrade';
        });
    }

    public function test_msg91_provider_throws_on_http_failure(): void
    {
        Http::fake([
            'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/' => Http::response([
                'message' => 'Unauthorized',
            ], 401),
        ]);

        Log::spy();

        config([
            'services.whatsapp.msg91.enabled' => true,
            'services.msg91.authkey' => 'msg91-auth-key',
            'services.msg91.number' => '919466496664',
            'services.msg91.endpoint' => 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
            'services.msg91.timeout' => 20,
        ]);

        $provider = app(Msg91WhatsAppProvider::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('MSG91 request failed with status 401');

        $provider->sendTemplate('918053340645', [
            'name' => 'vertex_admin_notice',
            'language' => 'en',
        ], [
            1 => 'Aman',
        ]);
    }
}
