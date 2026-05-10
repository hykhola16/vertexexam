<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReadinessSnapshot extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'exam_id',
        'readiness_score',
        'breakdown',
    ];

    protected function casts(): array
    {
        return [
            'readiness_score' => 'float',
            'breakdown' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TaxonomyExam::class);
    }
}
