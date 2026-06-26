<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiQuestionBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'ai_question_job_id',
        'ai_question_job_subject_id',
        'ai_question_job_category_id',
        'taxonomy_subject_id',
        'taxonomy_master_topic_id',
        'taxonomy_category_topic_id',
        'batch_number',
        'requested_question_count',
        'generated_question_count',
        'approved_question_count',
        'flagged_question_count',
        'status',
        'prompt_version',
        'rule_snapshot',
        'request_prompt',
        'request_payload',
        'response_payload',
        'validation_summary',
        'api_provider',
        'api_model',
        'input_tokens',
        'output_tokens',
        'estimated_cost_usd',
        'started_at',
        'completed_at',
        'cooldown_until',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'batch_number' => 'integer',
            'requested_question_count' => 'integer',
            'generated_question_count' => 'integer',
            'approved_question_count' => 'integer',
            'flagged_question_count' => 'integer',
            'rule_snapshot' => 'array',
            'request_payload' => 'array',
            'response_payload' => 'array',
            'validation_summary' => 'array',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'estimated_cost_usd' => 'decimal:4',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cooldown_until' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AiQuestionJob::class, 'ai_question_job_id');
    }

    public function jobSubject(): BelongsTo
    {
        return $this->belongsTo(AiQuestionJobSubject::class, 'ai_question_job_subject_id');
    }

    public function jobCategory(): BelongsTo
    {
        return $this->belongsTo(AiQuestionJobCategory::class, 'ai_question_job_category_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(TaxonomySubject::class, 'taxonomy_subject_id');
    }

    public function masterTopic(): BelongsTo
    {
        return $this->belongsTo(TaxonomyMasterTopic::class, 'taxonomy_master_topic_id');
    }

    public function categoryTopic(): BelongsTo
    {
        return $this->belongsTo(TaxonomyCategoryTopic::class, 'taxonomy_category_topic_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(AiGeneratedQuestion::class, 'ai_question_batch_id')->orderBy('row_number');
    }
}
