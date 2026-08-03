<?php

namespace App\Models;

use App\Support\Mocks\MockExamRules;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class TaxonomyMockAttempt extends Model
{
    use HasFactory;

    protected static ?bool $insightTrackingColumnAvailable = null;

    protected $fillable = [
        'taxonomy_mock_id',
        'user_id',
        'client_request_id',
        'status',
        'score',
        'accuracy',
        'correct_count',
        'wrong_count',
        'skipped_count',
        'time_spent_seconds',
        'percentile',
        'rank',
        'started_at',
        'paused_at',
        'submitted_at',
        'total_paused_seconds',
        'violation_count',
        'analysis',
        'insight_tracking',
    ];

    protected $appends = [
        'duration_seconds',
        'elapsed_seconds',
        'time_remaining_seconds',
        'instruction_snapshot',
        'can_pause',
        'can_resume',
    ];

    protected function casts(): array
    {
        return [
            'accuracy' => 'float',
            'started_at' => 'datetime',
            'paused_at' => 'datetime',
            'submitted_at' => 'datetime',
            'analysis' => 'array',
            'insight_tracking' => 'array',
        ];
    }

    public function mockTest(): BelongsTo
    {
        return $this->belongsTo(TaxonomyMock::class, 'taxonomy_mock_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(TaxonomyMockAttemptAnswer::class)->orderBy('position');
    }

    public function getDurationSecondsAttribute(): int
    {
        return (int) ($this->mockTest?->duration_minutes ?? 0) * 60;
    }

    public function getElapsedSecondsAttribute(): int
    {
        if (! $this->started_at) {
            return 0;
        }

        $effectiveEnd = match ($this->status) {
            'submitted' => $this->submitted_at ?: now(),
            'paused' => $this->paused_at ?: now(),
            default => now(),
        };

        $rawElapsed = max(0, $this->started_at->diffInSeconds($effectiveEnd));

        return max(0, $rawElapsed - (int) $this->total_paused_seconds);
    }

    public function getTimeRemainingSecondsAttribute(): int
    {
        return max(0, $this->duration_seconds - $this->elapsed_seconds);
    }

    public function getInstructionSnapshotAttribute(): array
    {
        $meta = $this->mockTest?->meta ?? [];

        return [
            'title' => $this->mockTest?->name,
            'exam' => $this->mockTest?->exam?->name,
            'question_count' => (int) ($this->mockTest?->total_questions ?? $this->answers()->count()),
            'options_per_question' => (int) ($meta['options_per_question'] ?? MockExamRules::OPTIONS_PER_QUESTION),
            'duration_minutes' => (int) ($this->mockTest?->duration_minutes ?? 0),
            'mark_per_question' => (float) ($meta['mark_per_question'] ?? MockExamRules::MARK_PER_QUESTION),
            'negative_mark' => (float) ($meta['negative_mark'] ?? MockExamRules::NEGATIVE_MARK),
            'negative_mark_enabled' => (bool) ($meta['negative_mark_enabled'] ?? MockExamRules::NEGATIVE_MARK_ENABLED),
            'unselected_penalty' => (float) ($meta['unselected_penalty'] ?? MockExamRules::UNSELECTED_PENALTY),
            'scoring_rule' => (string) ($meta['scoring_rule'] ?? MockExamRules::SCORING_RULE),
        ];
    }

    public function getCanPauseAttribute(): bool
    {
        return $this->status === 'in_progress' && $this->time_remaining_seconds > 0;
    }

    public function getCanResumeAttribute(): bool
    {
        return in_array($this->status, ['paused', 'in_progress'], true) && $this->time_remaining_seconds > 0;
    }

    public static function hasInsightTrackingColumn(): bool
    {
        if (static::$insightTrackingColumnAvailable === null) {
            static::$insightTrackingColumnAvailable = Schema::hasColumn((new static)->getTable(), 'insight_tracking');
        }

        return static::$insightTrackingColumnAvailable;
    }

    public static function flushInsightTrackingColumnCache(): void
    {
        static::$insightTrackingColumnAvailable = null;
    }
}
