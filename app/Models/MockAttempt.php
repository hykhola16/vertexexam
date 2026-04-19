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
        'submitted_at',
        'analysis',
    ];

    protected function casts(): array
    {
        return [
            'accuracy' => 'float',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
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
}
