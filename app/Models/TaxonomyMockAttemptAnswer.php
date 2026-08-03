<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxonomyMockAttemptAnswer extends Model
{
    use HasFactory;

    protected $hidden = [
        'last_operation_id',
    ];

    protected $fillable = [
        'taxonomy_mock_attempt_id',
        'taxonomy_question_id',
        'selected_option_key',
        'is_correct',
        'is_marked_for_review',
        'is_bookmarked',
        'time_spent_seconds',
        'option_switch_count',
        'final_answer_changed',
        'changed_answer_corrected',
        'was_revisited',
        'version',
        'last_operation_id',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'is_marked_for_review' => 'boolean',
            'is_bookmarked' => 'boolean',
            'final_answer_changed' => 'boolean',
            'changed_answer_corrected' => 'boolean',
            'was_revisited' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(TaxonomyMockAttempt::class, 'taxonomy_mock_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TaxonomyQuestion::class, 'taxonomy_question_id');
    }
}
