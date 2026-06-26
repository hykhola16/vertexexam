<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiQuestionJobCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'ai_question_job_subject_id',
        'taxonomy_master_topic_id',
        'taxonomy_category_topic_id',
        'status',
        'allocated_questions',
        'generated_questions',
        'approved_questions',
        'flagged_questions',
        'imported_questions',
        'category_rule_text',
        'sort_order',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'allocated_questions' => 'integer',
            'generated_questions' => 'integer',
            'approved_questions' => 'integer',
            'flagged_questions' => 'integer',
            'imported_questions' => 'integer',
            'sort_order' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function jobSubject(): BelongsTo
    {
        return $this->belongsTo(AiQuestionJobSubject::class, 'ai_question_job_subject_id');
    }

    public function masterTopic(): BelongsTo
    {
        return $this->belongsTo(TaxonomyMasterTopic::class, 'taxonomy_master_topic_id');
    }

    public function categoryTopic(): BelongsTo
    {
        return $this->belongsTo(TaxonomyCategoryTopic::class, 'taxonomy_category_topic_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(AiQuestionBatch::class, 'ai_question_job_category_id')->latest('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(AiGeneratedQuestion::class, 'ai_question_job_category_id')->latest('id');
    }
}
