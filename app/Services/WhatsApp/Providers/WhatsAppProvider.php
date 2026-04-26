<?php

namespace App\Services\WhatsApp\Providers;

interface WhatsAppProvider
{
    public function providerKey(): string;

    public function enabled(): bool;

    public function sendTemplate(string $phone, array $template, array $bindings, array $context = []): array;
}
