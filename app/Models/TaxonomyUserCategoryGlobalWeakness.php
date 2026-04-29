<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxonomyUserCategoryGlobalWeakness extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'taxonomy_category_topic_id',
        'global_weakness',
        'normalized_weakness',
        'evidence',
        'recency',
        'final_rank',
        'total_questions_seen',
        'observation_count',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'global_weakness' => 'float',
            'normalized_weakness' => 'float',
            'evidence' => 'float',
            'recency' => 'float',
            'final_rank' => 'float',
            'meta' => 'array',
        ];
    }

    public function categoryTopic(): BelongsTo
    {
        return $this->belongsTo(TaxonomyCategoryTopic::class, 'taxonomy_category_topic_id');
    }
}
