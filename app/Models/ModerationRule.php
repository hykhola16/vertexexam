<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModerationRule extends Model
{
    protected $fillable = [
        'word',
        'normalized_word',
        'language',
        'severity',
        'action',
        'is_regex',
        'variations',
        'category',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_regex' => 'boolean',
            'is_active' => 'boolean',
            'variations' => 'array',
        ];
    }
}
