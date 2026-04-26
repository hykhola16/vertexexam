<?php

namespace App\Services\Vini;

use RuntimeException;

class AiGatewayService
{
    public function __construct(
        protected GeminiService $gemini,
        protected OpenAiService $openai,
    ) {
    }

    public function activeProvider(): string
    {
        $provider = (string) config('services.ai.active_provider', 'gemini');

        return in_array($provider, ['gemini', 'openai'], true) ? $provider : 'gemini';
    }

    public function generate(string $message, array $context, string $classification): array
    {
        return match ($this->activeProvider()) {
            'openai' => $this->openai->generate($message, $context, $classification),
            'gemini' => $this->gemini->generate($message, $context, $classification),
            default => throw new RuntimeException('Unsupported AI provider.'),
        };
    }
}
