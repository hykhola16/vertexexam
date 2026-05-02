<?php

namespace App\Jobs;

use App\Models\ViniLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class LogViniInteraction implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public int $userId,
        public array $payload,
    ) {
    }

    public function handle(): void
    {
        ViniLog::query()->create([
            'user_id' => $this->userId,
            'session_id' => $this->payload['session_id'] ?? null,
            'request_id' => $this->payload['request_id'] ?? null,
            'classification' => $this->payload['classified_intent'] ?? 'unknown',
            'classified_intent' => $this->payload['classified_intent'] ?? 'unknown',
            'outcome' => $this->payload['answer_basis'] ?? 'unknown',
            'source_layer' => $this->payload['answer_basis'] ?? 'unknown',
            'credits_charged' => (int) ($this->payload['credits_used'] ?? 0),
            'credits_used' => (int) ($this->payload['credits_used'] ?? 0),
            'cache_hit' => (bool) ($this->payload['cache_hit'] ?? false),
            'kb_hit' => ($this->payload['answer_basis'] ?? null) === 'retrieved_context',
            'message_hash' => $this->payload['raw_query_hash'] ?? null,
            'raw_query_hash' => $this->payload['raw_query_hash'] ?? null,
            'message_preview' => $this->payload['message_preview'] ?? null,
            'grounding_used' => (bool) ($this->payload['grounding_used'] ?? false),
            'confidence' => $this->payload['confidence'] ?? 'low',
            'answer_basis' => $this->payload['answer_basis'] ?? 'unknown',
            'classifier_miss' => (bool) ($this->payload['classifier_miss'] ?? false),
            'free_clarification_used' => (bool) ($this->payload['free_clarification_used'] ?? false),
            'needs_review' => (bool) ($this->payload['needs_review'] ?? false),
            'processing_time_ms' => $this->payload['processing_time_ms'] ?? null,
            'error_code' => $this->payload['error_code'] ?? null,
            'meta' => $this->payload,
        ]);
    }
}
