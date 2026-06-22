<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobRecruitmentDate extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'is_tentative' => 'boolean',
        'is_public' => 'boolean',
    ];

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    public function recruitment(): BelongsTo
    {
        return $this->belongsTo(JobRecruitment::class, 'recruitment_id');
    }

    public function recruitmentUpdate(): BelongsTo
    {
        return $this->belongsTo(JobRecruitmentUpdate::class, 'recruitment_update_id');
    }
}
