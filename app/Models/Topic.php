<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Topic extends Model
{
    use HasFactory;

    protected $fillable = [
        'subject_id',
        'parent_id',
        'name',
        'slug',
        'sort_order',
        'difficulty_baseline',
        'display_order',
        'priority_score',
        'ideal_question_count',
        'notes',
        'is_active',
        'planner_enabled',
        'practice_enabled',
        'revision_enabled',
        'mock_enabled',
    ];

    protected function casts(): array
    {
        return [
            'priority_score' => 'decimal:2',
            'ideal_question_count' => 'integer',
            'is_active' => 'boolean',
            'planner_enabled' => 'boolean',
            'practice_enabled' => 'boolean',
            'revision_enabled' => 'boolean',
            'mock_enabled' => 'boolean',
        ];
    }

    protected $appends = [
        'exam_id',
    ];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Topic::class, 'parent_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function childQuestions(): HasManyThrough
    {
        return $this->hasManyThrough(Question::class, Topic::class, 'parent_id', 'topic_id', 'id', 'id');
    }

    public function performances(): HasMany
    {
        return $this->hasMany(TopicPerformance::class);
    }

    public function globalWeaknesses(): HasMany
    {
        return $this->hasMany(UserTopicGlobalWeakness::class);
    }

    public function getExamIdAttribute(): ?int
    {
        return $this->subject?->exam_id;
    }
}
