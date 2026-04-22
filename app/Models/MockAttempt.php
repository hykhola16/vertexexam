<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MockAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'mock_test_id',
        'user_id',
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
            'total_paused_seconds' => 'integer',
            'violation_count' => 'integer',
            'analysis' => 'array',
        ];
    }

    public function mockTest(): BelongsTo
    {
        return $this->belongsTo(MockTest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(MockAttemptAnswer::class);
    }

    public function topicPerformances(): HasMany
    {
        return $this->hasMany(TopicPerformance::class);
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
        $answers = $this->relationLoaded('answers')
            ? $this->answers
            : $this->answers()->with('question.options')->get();

        $optionCount = (int) max(
            4,
            $answers->max(fn ($answer) => $answer->question?->options?->count() ?? 0) ?? 4
        );

        return [
            'title' => $this->mockTest?->title,
            'exam' => $this->mockTest?->exam?->name,
            'question_count' => (int) ($this->mockTest?->question_count ?? $answers->count()),
            'options_per_question' => $optionCount,
            'duration_minutes' => (int) ($this->mockTest?->duration_minutes ?? 0),
            'mark_per_question' => (float) ($meta['mark_per_question'] ?? 4),
            'negative_mark' => (float) ($meta['negative_mark'] ?? 1),
        ];
    }

    public function getCanPauseAttribute(): bool
    {
        $meta = $this->mockTest?->meta ?? [];

        return $this->status === 'in_progress'
            && (bool) ($meta['pause_allowed'] ?? true)
            && $this->time_remaining_seconds > 0;
    }

    public function getCanResumeAttribute(): bool
    {
        $meta = $this->mockTest?->meta ?? [];

        return in_array($this->status, ['paused', 'in_progress'], true)
            && (bool) ($meta['resume_allowed'] ?? true)
            && $this->time_remaining_seconds > 0;
    }
}
