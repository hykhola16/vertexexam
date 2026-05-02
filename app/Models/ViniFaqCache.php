<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ViniFaqCache extends Model
{
    use HasFactory;

    protected $table = 'vini_faq_cache';

    protected $fillable = [
        'normalized_query_hash',
        'normalized_query',
        'answer',
        'intent',
        'answer_basis',
        'confidence',
        'is_active',
        'hit_count',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'hit_count' => 'integer',
        ];
    }
}
