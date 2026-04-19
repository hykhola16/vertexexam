<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'code',
        'status',
        'theme_color',
        'accent_color',
        'description',
        'highlights',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'highlights' => 'array',
            'settings' => 'array',
        ];
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function mockTests(): HasMany
    {
        return $this->hasMany(MockTest::class);
    }

    public function pricingPlans(): HasMany
    {
        return $this->hasMany(PricingPlan::class);
    }

    public function questionTags(): HasMany
    {
        return $this->hasMany(QuestionTag::class);
    }

    public function questionImportBatches(): HasMany
    {
        return $this->hasMany(QuestionImportBatch::class);
    }
}
