<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ViniTestQuery extends Model
{
    use HasFactory;

    protected $table = 'vini_test_queries';

    protected $fillable = [
        'query',
        'expected_intent',
        'expected_grounding',
        'language',
        'tags',
    ];

    protected function casts(): array
    {
        return [
            'expected_grounding' => 'boolean',
            'tags' => 'array',
        ];
    }
}
