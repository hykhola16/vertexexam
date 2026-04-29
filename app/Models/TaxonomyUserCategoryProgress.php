<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxonomyUserCategoryProgress extends Model
{
    use HasFactory;

    protected $table = 'taxonomy_user_category_progresses';

    protected $fillable = [
        'user_id',
        'taxonomy_category_topic_id',
        'mock_questions_practiced',
        'practice_questions_practiced',
        'total_questions_practiced',
        'last_practice_date',
    ];

    protected function casts(): array
    {
        return [
            'last_practice_date' => 'datetime',
        ];
    }

    public function categoryTopic(): BelongsTo
    {
        return $this->belongsTo(TaxonomyCategoryTopic::class, 'taxonomy_category_topic_id');
    }
}
