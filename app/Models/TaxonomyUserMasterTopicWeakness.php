<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxonomyUserMasterTopicWeakness extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'taxonomy_subject_id',
        'taxonomy_master_topic_id',
        'weakness_index',
        'touched_categories_count',
        'total_categories_count',
        'coverage_ratio',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'weakness_index' => 'float',
            'coverage_ratio' => 'float',
            'meta' => 'array',
        ];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(TaxonomySubject::class, 'taxonomy_subject_id');
    }

    public function masterTopic(): BelongsTo
    {
        return $this->belongsTo(TaxonomyMasterTopic::class, 'taxonomy_master_topic_id');
    }
}
