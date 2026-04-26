<?php

namespace App\Services\WhatsApp\Providers;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MetaWhatsAppProvider implements WhatsAppProvider
{
    public function providerKey(): string
    {
        return 'meta';
    }

    public function enabled(): bool
    {
        return (bool) config('services.whatsapp.meta.enabled')
            && filled(config('services.whatsapp.meta.access_token'))
            && filled(config('services.whatsapp.meta.phone_number_id'));
    }

    public function sendTemplate(string $phone, array $template, array $bindings, array $context = []): array
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages([
                'whatsapp' => 'Meta WhatsApp provider is not fully configured.',
            ]);
        }

        $version = (string) config('services.whatsapp.meta.graph_version', 'v23.0');
        $phoneNumberId = (string) config('services.whatsapp.meta.phone_number_id');
        $endpoint = sprintf('https://graph.facebook.com/%s/%s/messages', $version, $phoneNumberId);

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone,
            'type' => 'template',
            'template' => [
                'name' => $template['name'],
                'language' => [
                    'code' => $template['language'] ?? 'en_US',
                ],
            ],
        ];

        $parameters = [];
        foreach ($template['variables'] ?? [] as $position => $label) {
            $parameters[] = [
                'type' => 'text',
                'text' => (string) ($bindings[(int) $position] ?? $bindings[(string) $position] ?? ''),
            ];
        }

        if ($parameters !== []) {
            $payload['template']['components'] = [[
                'type' => 'body',
                'parameters' => $parameters,
            ]];
        }

        $response = Http::withToken((string) config('services.whatsapp.meta.access_token'))
            ->acceptJson()
            ->post($endpoint, $payload)
            ->throw()
            ->json();

        return [
            'request' => $payload,
            'response' => $response,
            'message_id' => data_get($response, 'messages.0.id'),
        ];
    }
}
