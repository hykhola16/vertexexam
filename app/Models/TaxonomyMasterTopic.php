<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaxonomyMasterTopic extends Model
{
    use HasFactory;

    protected $fillable = [
        'taxonomy_subject_id',
        'name',
        'slug',
        'description',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(TaxonomySubject::class, 'taxonomy_subject_id');
    }

    public function categoryTopics(): HasMany
    {
        return $this->hasMany(TaxonomyCategoryTopic::class)->orderBy('sort_order')->orderBy('name');
    }
}
