<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentDashboardSnapshot extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'exam_id',
        'exam_scope_key',
        'overview',
        'readiness',
        'subject_performance',
        'trends',
        'revision_summary',
        'coach',
        'recommendation',
        'today_target',
        'supplement',
        'computed_at',
        'calculation_status',
        'calculation_version',
        'last_error_code',
    ];

    protected function casts(): array
    {
        return [
            'overview' => 'array',
            'readiness' => 'array',
            'subject_performance' => 'array',
            'trends' => 'array',
            'revision_summary' => 'array',
            'coach' => 'array',
            'recommendation' => 'array',
            'today_target' => 'array',
            'supplement' => 'array',
            'computed_at' => 'datetime',
            'calculation_version' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TaxonomyExam::class, 'exam_id');
    }
}
