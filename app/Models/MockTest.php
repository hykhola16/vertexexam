<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MockTest extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_id',
        'title',
        'slug',
        'category',
        'difficulty',
        'duration_minutes',
        'question_count',
        'visibility_plan',
        'status',
        'labels',
        'instructions',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'labels' => 'array',
            'instructions' => 'array',
            'meta' => 'array',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'mock_test_questions')
            ->withPivot('position')
            ->orderBy('mock_test_questions.position');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(MockAttempt::class);
    }
}
