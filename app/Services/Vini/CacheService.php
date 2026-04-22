<?php

namespace App\Services\Vini;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

class CacheService
{
    public function key(User $user, array $normalized, string $classification, array $memoryContext = []): string
    {
        return 'vini:chat:'.sha1(json_encode([
            'user_exam' => $user->selected_exam_id,
            'language' => $user->preferred_language,
            'classification' => $classification,
            'message' => (string) ($normalized['normalized'] ?? ''),
            'memory' => $memoryContext,
        ]));
    }

    public function get(string $key): ?array
    {
        $value = Cache::get($key);

        return is_array($value) ? $value : null;
    }

    public function put(string $key, array $payload): void
    {
        Cache::put($key, $payload, now()->addSeconds((int) config('vini.cache.ttl_seconds', 21600)));
    }
}
