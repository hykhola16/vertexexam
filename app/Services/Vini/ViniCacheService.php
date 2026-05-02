<?php

namespace App\Services\Vini;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class ViniCacheService
{
    public function normalize(string $query): string
    {
        $normalized = mb_strtolower(trim($query), 'UTF-8');
        $normalized = preg_replace('/[^\pL\pN\s]/u', ' ', $normalized) ?? $normalized;
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        return strtr(trim($normalized), [
            ' btana ' => ' batao ',
            ' btao ' => ' batao ',
            ' kon ' => ' kaun ',
            ' hn ' => ' hain ',
            ' h ' => ' hai ',
            ' ajj ' => ' aaj ',
            ' currnt ' => ' current ',
            ' pulser ' => ' pulsar ',
            ' pital ' => ' peetal ',
        ]);
    }

    public function subjectKey(?int $examId, string $query): string
    {
        return sprintf('vini:subject:%s:%s', $examId ?: 'all', md5($this->normalize($query)));
    }

    public function currentKey(string $query): string
    {
        return sprintf('vini:curr:%s:%s', now()->toDateString(), md5($this->normalize($query)));
    }

    public function personalKey(int $userId, string $query): string
    {
        return sprintf('vini:personal:%d:%s', $userId, md5($this->normalize($query)));
    }

    public function get(string $key): mixed
    {
        return Cache::get($key);
    }

    public function put(string $key, mixed $value, int $ttl): void
    {
        Cache::put($key, $value, now()->addSeconds($ttl));

        if (str_starts_with($key, 'vini:curr:')) {
            $this->tagCurrentAffairsKey($key);
        }
    }

    public function lock(string $key, int $seconds): Lock
    {
        return Cache::lock('vini:lock:'.$key, $seconds);
    }

    public function invalidateByTag(string $tag): void
    {
        $tagKey = 'vini:tags:'.$tag;

        try {
            $keys = Redis::smembers($tagKey);
            foreach ((array) $keys as $key) {
                Cache::forget((string) $key);
            }

            Redis::del($tagKey);

            return;
        } catch (\Throwable) {
            $keys = Cache::get($tagKey, []);
        }

        foreach ((array) $keys as $key) {
            Cache::forget((string) $key);
        }
        Cache::forget($tagKey);
    }

    public function rememberWithLock(string $key, int $ttl, callable $callback): mixed
    {
        $existing = $this->get($key);
        if ($existing !== null) {
            return $existing;
        }

        return $this->lock($key, (int) config('vini.cache.lock_seconds', 10))
            ->block(3, function () use ($key, $ttl, $callback) {
                $existing = $this->get($key);
                if ($existing !== null) {
                    return $existing;
                }

                $value = $callback();
                $this->put($key, $value, $ttl);

                return $value;
            });
    }

    public function currentTtl(string $query): int
    {
        $normalized = $this->normalize($query);

        if (preg_match('/\b(aaj|today|abhi|now)\b/u', $normalized)) {
            return (int) config('vini.cache.current_now_ttl', 900);
        }

        if (preg_match('/\b(iss month|is mahine|this month|monthly)\b/u', $normalized)) {
            return (int) config('vini.cache.current_month_ttl', 21600);
        }

        return (int) config('vini.cache.current_default_ttl', 3600);
    }

    public function storeLastResponse(int $userId, string $sessionId, array $response): void
    {
        $key = sprintf('vini:last:%d:%s', $userId, $sessionId);
        $ttl = (int) config('vini.memory.ttl', 3600);

        try {
            Redis::rpush($key, json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            Redis::ltrim($key, -5, -1);
            Redis::expire($key, $ttl);
        } catch (\Throwable) {
            $rows = collect(Cache::get($key, []))
                ->push($response)
                ->take(-5)
                ->values()
                ->all();

            Cache::put($key, $rows, now()->addSeconds($ttl));
        }
    }

    public function getLastResponses(int $userId, string $sessionId): array
    {
        $key = sprintf('vini:last:%d:%s', $userId, $sessionId);

        try {
            $rows = Redis::lrange($key, 0, -1);

            return collect($rows)->map(function ($row) {
                $decoded = json_decode((string) $row, true);

                return is_array($decoded) ? $decoded : null;
            })->filter()->values()->all();
        } catch (\Throwable) {
            return collect(Cache::get($key, []))->filter(fn ($row) => is_array($row))->values()->all();
        }
    }

    protected function tagCurrentAffairsKey(string $key): void
    {
        $tagKey = 'vini:tags:current_affairs';

        try {
            Redis::sadd($tagKey, $key);
            Redis::expire($tagKey, max(
                (int) config('vini.cache.current_month_ttl', 21600),
                (int) config('vini.cache.subject_ttl', 604800)
            ));

            return;
        } catch (\Throwable) {
            $keys = collect(Cache::get($tagKey, []))
                ->push($key)
                ->unique()
                ->values()
                ->all();

            Cache::put($tagKey, $keys, now()->addSeconds((int) config('vini.cache.subject_ttl', 604800)));
        }
    }
}
