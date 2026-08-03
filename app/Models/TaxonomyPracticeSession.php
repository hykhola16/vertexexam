<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaxonomyPracticeSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'client_request_id',
        'taxonomy_exam_id',
        'taxonomy_subject_id',
        'taxonomy_master_topic_id',
        'mode',
        'difficulty',
        'status',
        'question_count',
        'answered_count',
        'correct_count',
        'wrong_count',
        'skipped_count',
        'time_spent_seconds',
        'timed',
        'started_at',
        'completed_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'timed' => 'boolean',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TaxonomyExam::class, 'taxonomy_exam_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(TaxonomySubject::class, 'taxonomy_subject_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(TaxonomyMasterTopic::class, 'taxonomy_master_topic_id');
    }

    public function sessionQuestions(): HasMany
    {
        return $this->hasMany(TaxonomyPracticeSessionQuestion::class)->orderBy('position');
    }
}
