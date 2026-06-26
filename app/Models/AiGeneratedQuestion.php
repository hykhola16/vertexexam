<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiGeneratedQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'ai_question_job_id',
        'ai_question_batch_id',
        'ai_question_job_subject_id',
        'ai_question_job_category_id',
        'taxonomy_exam_id',
        'taxonomy_subject_id',
        'taxonomy_master_topic_id',
        'taxonomy_category_topic_id',
        'status',
        'row_number',
        'question_uid',
        'question_text_en',
        'question_text_hi',
        'option_a_en',
        'option_b_en',
        'option_c_en',
        'option_d_en',
        'option_a_hi',
        'option_b_hi',
        'option_c_hi',
        'option_d_hi',
        'correct_option',
        'explanation_en',
        'explanation_hi',
        'difficulty',
        'source_name',
        'tag',
        'is_active',
        'validation_flags',
        'review_notes',
        'edited_by',
        'approved_by',
        'approved_at',
        'imported_to_bank_at',
        'bank_question_id',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'is_active' => 'boolean',
            'validation_flags' => 'array',
            'approved_at' => 'datetime',
            'imported_to_bank_at' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AiQuestionJob::class, 'ai_question_job_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(AiQuestionBatch::class, 'ai_question_batch_id');
    }

    public function jobSubject(): BelongsTo
    {
        return $this->belongsTo(AiQuestionJobSubject::class, 'ai_question_job_subject_id');
    }

    public function jobCategory(): BelongsTo
    {
        return $this->belongsTo(AiQuestionJobCategory::class, 'ai_question_job_category_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TaxonomyExam::class, 'taxonomy_exam_id');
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

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function bankQuestion(): BelongsTo
    {
        return $this->belongsTo(TaxonomyQuestion::class, 'bank_question_id');
    }
}
