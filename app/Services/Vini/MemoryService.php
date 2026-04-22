<?php

namespace App\Services\Vini;

use App\Models\User;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class MemoryService
{
    public function load(User $user): array
    {
        try {
            $value = $this->store()->get($this->key($user));

            return is_array($value) ? $value : $this->emptyState();
        } catch (\Throwable) {
            return $this->emptyState();
        }
    }

    public function remember(User $user, array $memory, array $normalized, string $classification, array $response, array $context = []): array
    {
        $messages = collect($memory['messages'] ?? [])
            ->filter(fn ($item) => is_string($item) && trim($item) !== '')
            ->push((string) ($normalized['normalized'] ?? ''))
            ->filter(fn ($item) => trim($item) !== '')
            ->take(-max(1, (int) config('vini.memory.max_messages', 3)))
            ->values()
            ->all();

        $topic = $this->deriveTopic($memory, $normalized, $classification, $response, $context);

        $next = [
            'last_topic' => $topic,
            'last_classification' => $classification,
            'messages' => $messages,
            'updated_at' => now()->toIso8601String(),
        ];

        try {
            $this->store()->put(
                $this->key($user),
                $next,
                now()->addSeconds((int) config('vini.memory.ttl_seconds', 10800))
            );
        } catch (\Throwable) {
            // Memory is best-effort and should never break the chat path.
        }

        return $next;
    }

    public function isSimplifyFollowup(array $normalized): bool
    {
        $haystack = mb_strtolower(((string) ($normalized['raw'] ?? '')).' '.((string) ($normalized['normalized'] ?? '')), 'UTF-8');

        foreach (config('vini.memory.simplify_keywords', []) as $keyword) {
            $needle = trim(mb_strtolower((string) $keyword, 'UTF-8'));
            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    public function hasFollowupContext(array $memory): bool
    {
        return filled($memory['last_topic'] ?? null) || ! empty($memory['messages'] ?? []);
    }

    public function promptContext(array $memory): array
    {
        return [
            'last_topic' => $memory['last_topic'] ?? null,
            'recent_messages' => array_values(array_slice($memory['messages'] ?? [], -max(1, (int) config('vini.memory.max_messages', 3)))),
            'last_classification' => $memory['last_classification'] ?? null,
        ];
    }

    public function cacheContext(array $memory, bool $simplifyMode): array
    {
        if (! $simplifyMode) {
            return [];
        }

        return [
            'simplify_mode' => true,
            'last_topic' => $memory['last_topic'] ?? null,
            'last_classification' => $memory['last_classification'] ?? null,
            'recent_messages' => array_values(array_slice($memory['messages'] ?? [], -2)),
        ];
    }

    protected function deriveTopic(array $memory, array $normalized, string $classification, array $response, array $context): ?string
    {
        if ($this->isSimplifyFollowup($normalized) && filled($memory['last_topic'] ?? null)) {
            return (string) $memory['last_topic'];
        }

        if (filled($response['meta']['title'] ?? null)) {
            return (string) $response['meta']['title'];
        }

        if ($classification === 'current_affairs') {
            return 'Current Affairs';
        }

        $tokens = collect($normalized['tokens'] ?? [])
            ->filter()
            ->take(4)
            ->map(fn ($token) => Str::title((string) $token))
            ->values()
            ->all();

        if (! empty($tokens)) {
            return implode(' ', $tokens);
        }

        return $memory['last_topic'] ?? null;
    }

    protected function store(): Repository
    {
        $preferred = (string) config('vini.memory.store', 'redis');

        try {
            return Cache::store($preferred);
        } catch (\Throwable) {
            return Cache::store(config('cache.default'));
        }
    }

    protected function key(User $user): string
    {
        return 'vini:memory:'.$user->id;
    }

    protected function emptyState(): array
    {
        return [
            'last_topic' => null,
            'last_classification' => null,
            'messages' => [],
            'updated_at' => null,
        ];
    }
}
