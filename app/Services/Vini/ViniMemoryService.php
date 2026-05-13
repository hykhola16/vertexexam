<?php

namespace App\Services\Vini;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class ViniMemoryService
{
    protected array $subjectHints = [
        'math', 'maths', 'mathematics', 'reasoning', 'english', 'hindi', 'science',
        'history', 'geography', 'polity', 'economy', 'gk', 'current affairs',
    ];

    public function getHistory(string $sessionId): array|string
    {
        $key = 'vini:session:'.$sessionId;

        try {
            $rows = Redis::lrange($key, 0, -1);

            return collect($rows)->map(function ($row) {
                $decoded = json_decode((string) $row, true);

                return is_array($decoded) ? $decoded : null;
            })->filter()->values()->all();
        } catch (\Throwable) {
            return Cache::get($key, []);
        }
    }

    public function addTurn(string $sessionId, string $userMessage, string $assistantMessage, array $meta = []): void
    {
        $key = 'vini:session:'.$sessionId;
        $ttl = (int) config('vini.memory.ttl', 3600);
        $turn = [
            'user' => $this->truncateToTokenLimit($userMessage, 500),
            'assistant' => $this->truncateToTokenLimit($assistantMessage, 500),
            'meta' => $meta,
            'at' => now()->toIso8601String(),
        ];

        try {
            Redis::rpush($key, json_encode($turn, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            Redis::expire($key, $ttl);
            $this->trimRedisHistory($key);
        } catch (\Throwable) {
            $history = collect(Cache::get($key, []))->push($turn)->values()->all();
            Cache::put($key, $this->trimHistory($history), now()->addSeconds($ttl));
        }
    }

    public function summarizeHistory(string $sessionId): ?string
    {
        $history = $this->getHistory($sessionId);
        if (! is_array($history) || empty($history)) {
            return null;
        }

        return collect($history)
            ->take(-3)
            ->map(fn (array $turn) => 'User: '.($turn['user'] ?? '').' | Vini: '.($turn['assistant'] ?? ''))
            ->implode("\n");
    }

    public function latestTurn(string $sessionId): ?array
    {
        $history = $this->getHistory($sessionId);
        if (! is_array($history) || empty($history)) {
            return null;
        }

        $latest = end($history);

        return is_array($latest) ? $latest : null;
    }

    public function resolveFollowUpContext(string $sessionId, string $message): array
    {
        $trimmed = trim($message);
        $latestTurn = $this->latestTurn($sessionId);

        if ($trimmed === '' || ! $latestTurn || ! $this->containsPronounFollowUp($trimmed)) {
            return [
                'resolved_message' => $trimmed,
                'memory_context' => null,
            ];
        }

        $reference = $this->extractReferenceFromTurn($latestTurn);
        if ($reference === null) {
            return [
                'resolved_message' => $trimmed,
                'memory_context' => null,
            ];
        }

        $resolved = preg_replace('/\b(usko|isko|ye|wo)\b/iu', $reference, $trimmed, 1) ?? $trimmed;

        return [
            'resolved_message' => trim($resolved),
            'memory_context' => sprintf('Previous user context: %s', $latestTurn['user'] ?? ''),
        ];
    }

    protected function trimRedisHistory(string $key): void
    {
        $history = $this->getHistory(str_replace('vini:session:', '', $key));
        $trimmed = $this->trimHistory(is_array($history) ? $history : []);

        Redis::del($key);
        foreach ($trimmed as $row) {
            Redis::rpush($key, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        Redis::expire($key, (int) config('vini.memory.ttl', 3600));
    }

    protected function trimHistory(array $history): array
    {
        $limit = (int) config('vini.memory.max_tokens', 1000);
        $rows = collect($history)->values();

        while ($this->estimateTokens($rows->all()) > $limit && $rows->count() > 1) {
            $rows->shift();
        }

        if ($rows->count() === 1 && $this->estimateTokens($rows->all()) > $limit) {
            $row = $rows->first();
            $row['user'] = $this->truncateToTokenLimit((string) ($row['user'] ?? ''), 500);
            $row['assistant'] = $this->truncateToTokenLimit((string) ($row['assistant'] ?? ''), 500);
            $rows = collect([$row]);
        }

        return $rows->values()->all();
    }

    protected function estimateTokens(array $history): int
    {
        $words = collect($history)->sum(function (array $row) {
            return str_word_count((string) ($row['user'] ?? '')) + str_word_count((string) ($row['assistant'] ?? ''));
        });

        return (int) ceil($words * 1.3);
    }

    protected function truncateToTokenLimit(string $text, int $limit): string
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        if ((int) ceil(count($words) * 1.3) <= $limit) {
            return $text;
        }

        $allowedWords = max(1, (int) floor($limit / 1.3));

        return implode(' ', array_slice($words, 0, $allowedWords)).' ...[truncated]';
    }

    protected function containsPronounFollowUp(string $message): bool
    {
        return preg_match('/\b(usko|isko|ye|wo)\b/iu', $message) === 1;
    }

    protected function extractReferenceFromTurn(array $turn): ?string
    {
        $userMessage = mb_strtolower((string) ($turn['user'] ?? ''), 'UTF-8');
        if ($userMessage === '') {
            return null;
        }

        foreach ($this->subjectHints as $hint) {
            if (preg_match('/\b'.preg_quote($hint, '/').'\b/iu', $userMessage) === 1) {
                return $hint;
            }
        }

        $quoted = [];
        if (preg_match('/weak subject\s+([a-z ]{3,30})/iu', $userMessage, $quoted) === 1) {
            return trim((string) ($quoted[1] ?? ''));
        }

        return null;
    }
}
