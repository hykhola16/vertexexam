<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxonomyPracticeSessionQuestion extends Model
{
    use HasFactory;

    protected $hidden = [
        'last_operation_id',
    ];

    protected $fillable = [
        'taxonomy_practice_session_id',
        'taxonomy_question_id',
        'selected_option_key',
        'is_correct',
        'is_bookmarked',
        'is_skipped',
        'time_spent_seconds',
        'version',
        'last_operation_id',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'is_bookmarked' => 'boolean',
            'is_skipped' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TaxonomyPracticeSession::class, 'taxonomy_practice_session_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TaxonomyQuestion::class, 'taxonomy_question_id');
    }
}
