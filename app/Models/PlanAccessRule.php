<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlanAccessRule extends Model
{
    use HasFactory;

    protected $appends = [
        'daily_practice_limit_total',
    ];

    protected $fillable = [
        'plan_type',
        'daily_mock_limit',
        'weekly_mock_limit',
        'daily_random_practice_limit',
        'daily_subject_practice_limit',
        'hard_only',
        'ai_enabled',
        'allowed_modes',
        'ui_copy',
    ];

    protected function casts(): array
    {
        return [
            'hard_only' => 'boolean',
            'ai_enabled' => 'boolean',
            'allowed_modes' => 'array',
            'ui_copy' => 'array',
        ];
    }

    public function getDailyPracticeLimitTotalAttribute(): int
    {
        return max(0, (int) $this->daily_random_practice_limit) + max(0, (int) $this->daily_subject_practice_limit);
    }
}
