<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaxonomyCategoryTopic extends Model
{
    use HasFactory;

    protected $fillable = [
        'taxonomy_master_topic_id',
        'name',
        'slug',
        'description',
        'pattern_description',
        'sort_order',
        'is_uc',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_uc' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function masterTopic(): BelongsTo
    {
        return $this->belongsTo(TaxonomyMasterTopic::class, 'taxonomy_master_topic_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(TaxonomyQuestion::class)->latest('id');
    }
}
