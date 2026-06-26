<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class AiQuestionJob extends Model
{
    use HasFactory;

    protected $fillable = [
        'job_name',
        'taxonomy_exam_id',
        'status',
        'language_mode',
        'explanation_mode',
        'options_count',
        'batch_size',
        'cooldown_seconds',
        'target_total_questions',
        'generated_total_questions',
        'approved_total_questions',
        'flagged_total_questions',
        'imported_total_questions',
        'estimated_cost_usd',
        'actual_cost_usd',
        'current_subject_id',
        'current_master_topic_id',
        'current_category_topic_id',
        'started_at',
        'completed_at',
        'paused_at',
        'created_by',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'options_count' => 'integer',
            'batch_size' => 'integer',
            'cooldown_seconds' => 'integer',
            'target_total_questions' => 'integer',
            'generated_total_questions' => 'integer',
            'approved_total_questions' => 'integer',
            'flagged_total_questions' => 'integer',
            'imported_total_questions' => 'integer',
            'estimated_cost_usd' => 'decimal:4',
            'actual_cost_usd' => 'decimal:4',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'paused_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TaxonomyExam::class, 'taxonomy_exam_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(AiQuestionJobSubject::class)->orderBy('sort_order');
    }

    public function categories(): HasManyThrough
    {
        return $this->hasManyThrough(
            AiQuestionJobCategory::class,
            AiQuestionJobSubject::class,
            'ai_question_job_id',
            'ai_question_job_subject_id'
        );
    }

    public function batches(): HasMany
    {
        return $this->hasMany(AiQuestionBatch::class)->latest('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(AiGeneratedQuestion::class)->latest('id');
    }
}
