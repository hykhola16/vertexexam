<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaxonomyExam extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'is_active',
        'supports_optional_fifth_option',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'supports_optional_fifth_option' => 'boolean',
        ];
    }

    public function supportsOptionalFifthOption(): bool
    {
        return (bool) $this->supports_optional_fifth_option;
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(TaxonomySubject::class);
    }
}
