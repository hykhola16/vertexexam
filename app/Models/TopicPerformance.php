<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopicPerformance extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'topic_id',
        'mock_test_id',
        'mock_attempt_id',
        'mock_type',
        'weakness_score',
        'num_questions',
        'difficulty_easy',
        'difficulty_medium',
        'difficulty_hard',
        'avg_time',
        'skip_count',
        'indecision_count',
        'fast_wrong_count',
        'meta',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'weakness_score' => 'float',
            'avg_time' => 'float',
            'meta' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function mockTest(): BelongsTo
    {
        return $this->belongsTo(MockTest::class);
    }

    public function mockAttempt(): BelongsTo
    {
        return $this->belongsTo(MockAttempt::class);
    }
}
