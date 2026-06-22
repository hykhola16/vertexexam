<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobRecruitmentAdmitCard extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'release_date' => 'date',
        'exam_date' => 'date',
        'reporting_time' => 'datetime:H:i',
        'gate_closing_time' => 'datetime:H:i',
        'registration_number_required' => 'boolean',
        'date_of_birth_required' => 'boolean',
        'is_public' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_public', true)->where('publish_status', 'Published');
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
