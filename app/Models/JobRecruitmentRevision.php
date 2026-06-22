<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobRecruitmentRevision extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'snapshot' => 'array',
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function recruitment(): BelongsTo
    {
        return $this->belongsTo(JobRecruitment::class, 'recruitment_id');
    }

    public function recruitmentUpdate(): BelongsTo
    {
        return $this->belongsTo(JobRecruitmentUpdate::class, 'recruitment_update_id');
    }
}
