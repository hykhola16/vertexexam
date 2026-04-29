<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxonomyRevisionItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'taxonomy_question_id',
        'source',
        'status',
        'strength_score',
        'due_at',
        'last_reviewed_at',
        'next_interval_days',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'last_reviewed_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TaxonomyQuestion::class, 'taxonomy_question_id');
    }
}
