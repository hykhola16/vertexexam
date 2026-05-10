<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ViniLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'exam_id',
        'session_id',
        'request_id',
        'classification',
        'classified_intent',
        'outcome',
        'source_layer',
        'model_used',
        'credits_charged',
        'credits_used',
        'cache_hit',
        'kb_hit',
        'message_hash',
        'raw_query_hash',
        'message_preview',
        'grounding_used',
        'confidence',
        'answer_basis',
        'classifier_miss',
        'free_clarification_used',
        'needs_review',
        'processing_time_ms',
        'error_code',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'credits_charged' => 'integer',
            'credits_used' => 'integer',
            'cache_hit' => 'boolean',
            'kb_hit' => 'boolean',
            'grounding_used' => 'boolean',
            'classifier_miss' => 'boolean',
            'free_clarification_used' => 'boolean',
            'needs_review' => 'boolean',
            'processing_time_ms' => 'integer',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TaxonomyExam::class);
    }
}
