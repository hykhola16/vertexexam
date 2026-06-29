<?php

namespace App\Models;

use App\Support\PlanType;
use App\Support\Mocks\MockExamRules;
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
        $isPyq = (bool) data_get($summary, 'is_pyq', false) || (string) data_get($builder, 'import_mode', '') === 'pyq' || (string) $this->mock_type === 'pyq';
        $markPerQuestion = (float) data_get($summary, 'mark_per_question', data_get($builder, 'mark_per_question', MockExamRules::MARK_PER_QUESTION));
        $negativeMarkEnabled = (bool) data_get($summary, 'negative_mark_enabled', data_get($builder, 'negative_mark_enabled', MockExamRules::NEGATIVE_MARK_ENABLED));
        $negativeMark = (float) data_get($summary, 'negative_mark', data_get($builder, 'negative_mark', MockExamRules::NEGATIVE_MARK));
        $unselectedPenalty = (float) data_get($summary, 'unselected_penalty', data_get($builder, 'unselected_penalty', MockExamRules::UNSELECTED_PENALTY));
        $scoringRule = (string) data_get($summary, 'scoring_rule', data_get($builder, 'scoring_rule', MockExamRules::SCORING_RULE));
        $supportsOptionalFifthOption = (bool) $this->exam?->supports_optional_fifth_option;
        $allowedPlanTypes = collect((array) data_get($summary, 'allowed_plan_types', data_get($builder, 'allowed_plan_types', PlanType::all())))
            ->map(fn ($planType) => (string) $planType)
            ->filter(fn (string $planType) => in_array($planType, PlanType::all(), true))
            ->unique()
            ->values()
            ->all();

        if ($allowedPlanTypes === []) {
            $allowedPlanTypes = PlanType::all();
        }

        return [
            'generated_type' => (string) ($this->mock_type ?? ''),
            'subject_id' => data_get($summary, 'primary_subject_id'),
            'topic_id' => data_get($summary, 'primary_master_topic_id'),
            'options_per_question' => $supportsOptionalFifthOption ? MockExamRules::OPTIONS_PER_QUESTION : 4,
            'mark_per_question' => $markPerQuestion,
            'negative_mark' => $negativeMark,
            'negative_mark_enabled' => $negativeMarkEnabled,
            'unselected_penalty' => $unselectedPenalty,
            'scoring_rule' => $scoringRule,
            'force_all_answered' => (bool) data_get($summary, 'force_all_answered', false),
            'diagnostic' => (bool) data_get($builder, 'is_diagnostic', false),
            'is_pyq' => $isPyq,
            'max_questions' => data_get($summary, 'max_questions', data_get($builder, 'max_questions')),
            'student_view_mode' => (string) data_get($summary, 'student_view_mode', data_get($builder, 'student_view_mode', 'fixed')),
            'admin_active' => (bool) data_get($summary, 'admin_active', data_get($builder, 'admin_active', true)),
            'allowed_plan_types' => $allowedPlanTypes,
            'supports_optional_fifth_option' => $supportsOptionalFifthOption,
        ];
    }

    public function getCategoryAttribute(): string
    {
        return match ((string) $this->mock_type) {
            'full' => 'full',
            'expert' => 'full',
            'subject' => 'sectional',
            'topic' => 'sectional',
            'pyq' => 'pyq',
            default => 'sectional',
        };
    }

    public function getDifficultyAttribute(): string
    {
        return (string) data_get($this->summary_payload, 'difficulty', 'adaptive');
    }
}
