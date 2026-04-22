<?php

namespace App\Services\Vini;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class NormalizerService
{
    public function normalize(string $message): array
    {
        $raw = trim(preg_replace('/\s+/u', ' ', $message) ?? '');
        $lower = mb_strtolower($raw, 'UTF-8');
        $sanitized = preg_replace('/[^\pL\pN\s]/u', ' ', $lower) ?? '';
        $normalized = trim(preg_replace('/\s+/u', ' ', $sanitized) ?? '');
        $stopwords = collect(config('vini.normalizer.stopwords', []))
            ->filter()
            ->map(fn ($item) => (string) $item)
            ->all();

        $tokens = collect(explode(' ', $normalized))
            ->map(fn ($token) => trim($token))
            ->filter(fn ($token) => $token !== '')
            ->reject(fn ($token) => in_array($token, $stopwords, true))
            ->filter(fn ($token) => mb_strlen($token, 'UTF-8') >= 2)
            ->values()
            ->all();

        return [
            'raw' => $raw,
            'normalized' => $normalized,
            'tokens' => $tokens,
            'preview' => $this->preview($raw),
        ];
    }

    public function preview(string $message): string
    {
        return Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($message)) ?? ''), (int) config('vini.normalizer.preview_length', 120), '');
    }

    public function shortHash(string $message): string
    {
        return hash('sha256', trim($message));
    }

    public function limitedTokens(array $normalized): Collection
    {
        return collect($normalized['tokens'] ?? [])->take((int) config('vini.kb.token_limit', 6))->values();
    }
}
