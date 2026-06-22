<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobRecruitmentFeeRule extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'is_exempted' => 'boolean',
    ];

    public function recruitment(): BelongsTo
    {
        return $this->belongsTo(JobRecruitment::class, 'recruitment_id');
    }
}
