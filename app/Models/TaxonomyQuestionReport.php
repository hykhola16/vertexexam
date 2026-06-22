<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxonomyQuestionReport extends Model
{
    use HasFactory;

    public const ISSUE_WRONG_QUESTION = 'wrong_question';
    public const ISSUE_FORMATTING = 'formatting_issue';
    public const ISSUE_IMAGE_NOT_VISIBLE = 'image_not_visible';
    public const ISSUE_OTHER = 'other';

    public const STATUS_OPEN = 'open';
    public const STATUS_REVIEWED = 'reviewed';

    protected $fillable = [
        'taxonomy_question_id',
        'user_id',
        'taxonomy_mock_attempt_id',
        'taxonomy_mock_attempt_answer_id',
        'issue_type',
        'more_info',
        'reported_via',
        'question_snapshot',
        'status',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'question_snapshot' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public static function issueOptions(): array
    {
        return [
            self::ISSUE_WRONG_QUESTION => 'Wrong Question',
            self::ISSUE_FORMATTING => 'Formatting Issue',
            self::ISSUE_IMAGE_NOT_VISIBLE => 'Image Not Visible',
            self::ISSUE_OTHER => 'Other',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TaxonomyQuestion::class, 'taxonomy_question_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(TaxonomyMockAttempt::class, 'taxonomy_mock_attempt_id');
    }

    public function answer(): BelongsTo
    {
        return $this->belongsTo(TaxonomyMockAttemptAnswer::class, 'taxonomy_mock_attempt_answer_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
