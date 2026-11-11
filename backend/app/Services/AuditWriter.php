<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Str;

final class AuditWriter
{
    private const SECRET_KEYS = '/password|secret|token|authorization|api.?key|auth.?key|credential|otp|cookie/i';

    public function record(?int $actorId, string $action, string $entityType, string $entityId, array $metadata = [], ?string $requestId = null): void
    {
        AuditLog::query()->create([
            'actor_type' => $actorId === null ? 'system' : 'user',
            'actor_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'request_id' => $requestId ?: (string) Str::uuid(),
            'metadata' => self::redact($metadata),
            'created_at' => now(),
        ]);
    }

    public static function redact(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $clean[$key] = preg_match(self::SECRET_KEYS, (string)$key) ? '[REDACTED]' : (is_array($value) ? self::redact($value) : $value);
        }
        return $clean;
    }
}
