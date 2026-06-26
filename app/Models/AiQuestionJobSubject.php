<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiQuestionJobSubject extends Model
{
    use HasFactory;

    protected $fillable = [
        'ai_question_job_id',
        'taxonomy_subject_id',
        'status',
        'rule_text',
        'target_questions',
        'generated_questions',
        'approved_questions',
        'flagged_questions',
        'imported_questions',
        'difficulty_strategy',
        'difficulty_mix',
        'sort_order',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'target_questions' => 'integer',
            'generated_questions' => 'integer',
            'approved_questions' => 'integer',
            'flagged_questions' => 'integer',
            'imported_questions' => 'integer',
            'difficulty_mix' => 'array',
            'sort_order' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AiQuestionJob::class, 'ai_question_job_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(TaxonomySubject::class, 'taxonomy_subject_id');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(AiQuestionJobCategory::class)->orderBy('sort_order');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(AiQuestionBatch::class)->latest('id');
    }
}
