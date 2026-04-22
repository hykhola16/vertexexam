<?php

namespace App\Services\Vini;

class ModerationService
{
    public function inspect(array $normalized): array
    {
        $haystack = trim(mb_strtolower(((string) ($normalized['raw'] ?? '')).' '.((string) ($normalized['normalized'] ?? '')), 'UTF-8'));

        foreach (config('vini.moderation.prompt_injection_patterns', []) as $pattern) {
            if ($pattern !== '' && str_contains($haystack, mb_strtolower((string) $pattern, 'UTF-8'))) {
                return [
                    'blocked' => true,
                    'reason_code' => 'prompt_injection',
                    'message' => 'Vini only helps with safe exam-related questions. Please ask a direct study question instead.',
                ];
            }
        }

        foreach (config('vini.moderation.abuse_patterns', []) as $pattern) {
            if ($pattern !== '' && str_contains($haystack, mb_strtolower((string) $pattern, 'UTF-8'))) {
                return [
                    'blocked' => true,
                    'reason_code' => 'abusive_input',
                    'message' => 'Vini can help, but only with respectful exam-related questions.',
                ];
            }
        }

        return [
            'blocked' => false,
            'reason_code' => null,
            'message' => null,
        ];
    }
}
