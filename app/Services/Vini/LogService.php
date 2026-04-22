<?php

namespace App\Services\Vini;

use App\Models\User;
use App\Models\ViniLog;
use Illuminate\Support\Facades\Schema;

class LogService
{
    protected ?bool $logsTableAvailable = null;

    public function log(User $user, array $normalized, string $classification, array $response, array $meta = []): ?ViniLog
    {
        if (! $this->logsTableExists()) {
            return null;
        }

        return ViniLog::query()->create([
            'user_id' => $user->id,
            'exam_id' => $user->selected_exam_id,
            'classification' => $classification,
            'outcome' => (string) ($response['reason_code'] ?? 'unknown'),
            'source_layer' => (string) ($response['source'] ?? 'unknown'),
            'model_used' => $response['model'] ?? null,
            'credits_charged' => (int) ($meta['credits_charged'] ?? 0),
            'cache_hit' => (bool) ($meta['cache_hit'] ?? false),
            'kb_hit' => (bool) ($meta['kb_hit'] ?? false),
            'message_hash' => app(NormalizerService::class)->shortHash((string) ($normalized['raw'] ?? '')),
            'message_preview' => app(NormalizerService::class)->preview((string) ($normalized['raw'] ?? '')),
            'meta' => [
                'grounded' => (bool) ($response['grounded'] ?? false),
                'entry_id' => $response['entry_id'] ?? null,
                'classification' => $classification,
                'plan_type' => $meta['plan_type'] ?? null,
                'preferred_language' => $meta['preferred_language'] ?? null,
            ],
        ]);
    }

    protected function logsTableExists(): bool
    {
        if ($this->logsTableAvailable !== null) {
            return $this->logsTableAvailable;
        }

        return $this->logsTableAvailable = Schema::hasTable('vini_logs');
    }
}
