<?php

namespace App\Services\WhatsApp\Providers;

use Illuminate\Validation\ValidationException;

class NullWhatsAppProvider implements WhatsAppProvider
{
    public function providerKey(): string
    {
        return 'none';
    }

    public function enabled(): bool
    {
        return false;
    }

    public function sendTemplate(string $phone, array $template, array $bindings, array $context = []): array
    {
        throw ValidationException::withMessages([
            'whatsapp' => 'No active WhatsApp provider is configured.',
        ]);
    }
}
