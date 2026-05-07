<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FooterPage extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'title',
        'slug',
        'nav_label',
        'footer_section',
        'html_content',
        'is_active',
        'show_in_footer',
        'is_system',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'show_in_footer' => 'boolean',
            'is_system' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderBy('footer_section')
            ->orderBy('sort_order')
            ->orderBy('title');
    }
}
