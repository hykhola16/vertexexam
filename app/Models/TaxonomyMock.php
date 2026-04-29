<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaxonomyMock extends Model
{
    use HasFactory;

    protected $appends = [
        'title',
        'question_count',
        'meta',
        'category',
        'difficulty',
    ];

    protected $fillable = [
        'taxonomy_exam_id',
        'created_by',
        'name',
        'slug',
        'mock_type',
        'total_questions',
        'duration_minutes',
        'order_mode',
        'comment',
        'builder_payload',
        'summary_payload',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'total_questions' => 'integer',
            'duration_minutes' => 'integer',
            'builder_payload' => 'array',
            'summary_payload' => 'array',
            'is_active' => 'boolean',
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

    public function mockQuestions(): HasMany
    {
        return $this->hasMany(TaxonomyMockQuestion::class)->orderBy('position');
    }

    public function getTitleAttribute(): string
    {
        return (string) $this->name;
    }

    public function getQuestionCountAttribute(): int
    {
        return (int) $this->total_questions;
    }

    public function getMetaAttribute(): array
    {
        $summary = $this->summary_payload ?? [];
        $builder = $this->builder_payload ?? [];
        $isHsscGroupD = (string) ($this->exam?->slug ?? '') === 'hssc-group-d';
        $markPerQuestion = $isHsscGroupD ? 1.0 : (float) data_get($summary, 'mark_per_question', 4);
        $negativeMarkEnabled = $isHsscGroupD ? false : (bool) data_get($summary, 'negative_mark_enabled', true);
        $negativeMark = $isHsscGroupD ? 0.0 : (float) data_get($summary, 'negative_mark', 1);
        $unselectedPenalty = $isHsscGroupD ? 1.0 : (float) data_get($summary, 'unselected_penalty', 0);

        return [
            'generated_type' => (string) ($this->mock_type ?? ''),
            'subject_id' => data_get($summary, 'primary_subject_id'),
            'topic_id' => data_get($summary, 'primary_master_topic_id'),
            'options_per_question' => 4,
            'mark_per_question' => $markPerQuestion,
            'negative_mark' => $negativeMark,
            'negative_mark_enabled' => $negativeMarkEnabled,
            'unselected_penalty' => $unselectedPenalty,
            'scoring_rule' => (string) data_get($summary, 'scoring_rule', $isHsscGroupD ? 'hssc_group_d_fixed' : 'standard'),
            'force_all_answered' => (bool) data_get($summary, 'force_all_answered', false),
            'diagnostic' => (bool) data_get($builder, 'is_diagnostic', false),
        ];
    }

    public function getCategoryAttribute(): string
    {
        return match ((string) $this->mock_type) {
            'full' => 'full',
            'subject' => 'sectional',
            'topic' => 'sectional',
            default => 'sectional',
        };
    }

    public function getDifficultyAttribute(): string
    {
        return (string) data_get($this->summary_payload, 'difficulty', 'adaptive');
    }
}
