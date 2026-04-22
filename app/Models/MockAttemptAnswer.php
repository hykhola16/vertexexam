<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MockAttemptAnswer extends Model
{
    use HasFactory;

    protected $fillable = [
        'mock_attempt_id',
        'question_id',
        'selected_option_id',
        'is_correct',
        'is_marked_for_review',
        'is_bookmarked',
        'time_spent_seconds',
        'option_switch_count',
        'final_answer_changed',
        'changed_answer_corrected',
        'was_revisited',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'is_marked_for_review' => 'boolean',
            'is_bookmarked' => 'boolean',
            'option_switch_count' => 'integer',
            'final_answer_changed' => 'boolean',
            'changed_answer_corrected' => 'boolean',
            'was_revisited' => 'boolean',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(MockAttempt::class, 'mock_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function selectedOption(): BelongsTo
    {
        return $this->belongsTo(QuestionOption::class, 'selected_option_id');
    }
}
