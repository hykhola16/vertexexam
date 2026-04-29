<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxonomyCategoryPerformance extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'taxonomy_category_topic_id',
        'taxonomy_mock_id',
        'taxonomy_mock_attempt_id',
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
    ];

    protected function casts(): array
    {
        return [
            'weakness_score' => 'float',
            'avg_time' => 'float',
            'meta' => 'array',
        ];
    }

    public function categoryTopic(): BelongsTo
    {
        return $this->belongsTo(TaxonomyCategoryTopic::class, 'taxonomy_category_topic_id');
    }
}
