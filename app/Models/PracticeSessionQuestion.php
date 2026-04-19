<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PracticeSessionQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'practice_session_id',
        'question_id',
        'selected_option_id',
        'is_correct',
        'is_bookmarked',
        'is_skipped',
        'time_spent_seconds',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'is_bookmarked' => 'boolean',
            'is_skipped' => 'boolean',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(PracticeSession::class, 'practice_session_id');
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
