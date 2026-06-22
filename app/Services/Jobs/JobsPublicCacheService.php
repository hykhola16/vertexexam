<?php

namespace App\Services\Jobs;

use Closure;
use Illuminate\Support\Facades\Cache;

class JobsPublicCacheService
{
    private const REGISTRY_KEY = 'jobs:portal:registry';

    public function enabled(): bool
    {
        return (bool) config('jobs_portal.cache.enabled', true) && ! app()->runningUnitTests();
    }

    /**
     * @template T
     *
     * @param  Closure():T  $callback
     * @return T
     */
    public function remember(string $key, int $ttlSeconds, Closure $callback): mixed
    {
        if (! $this->enabled()) {
            return $callback();
        }

        $this->registerKey($key, $ttlSeconds);

        return Cache::remember($key, now()->addSeconds($ttlSeconds), $callback);
    }

    public function forget(string $key): void
    {
        Cache::forget($key);
        $this->unregisterKey($key);
    }

    public function flushPublicPortalCaches(?string $slug = null): void
    {
        $keys = collect(Cache::get(self::REGISTRY_KEY, []))
            ->filter(fn (mixed $value) => is_string($value) && $value !== '');

        if ($slug) {
            $keys = $keys->reject(fn (string $key) => ! str_contains($key, ':detail:'.$slug) && ! str_contains($key, ':sitemap'));
        }

        foreach ($keys as $key) {
            Cache::forget($key);
        }

        if ($slug === null) {
            Cache::forget(self::REGISTRY_KEY);
            return;
        }

        $remaining = collect(Cache::get(self::REGISTRY_KEY, []))
            ->filter(fn (mixed $value) => is_string($value) && $value !== '')
            ->reject(fn (string $key) => str_contains($key, ':detail:'.$slug) || str_contains($key, ':sitemap'))
            ->values()
            ->all();

        Cache::forever(self::REGISTRY_KEY, $remaining);
    }

    private function registerKey(string $key, int $ttlSeconds): void
    {
        $keys = collect(Cache::get(self::REGISTRY_KEY, []))
            ->filter(fn (mixed $value) => is_string($value) && $value !== '')
            ->push($key)
            ->unique()
            ->values()
            ->all();

        Cache::put(self::REGISTRY_KEY, $keys, now()->addSeconds(max($ttlSeconds * 2, 1800)));
    }

    private function unregisterKey(string $key): void
    {
        $keys = collect(Cache::get(self::REGISTRY_KEY, []))
            ->filter(fn (mixed $value) => is_string($value) && $value !== '')
            ->reject(fn (string $cachedKey) => $cachedKey === $key)
            ->values()
            ->all();

        Cache::forever(self::REGISTRY_KEY, $keys);
    }
}
