<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobNotificationPreference extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(JobNotificationDevice::class, 'device_id');
    }

    public function recruitment(): BelongsTo
    {
        return $this->belongsTo(JobRecruitment::class, 'recruitment_id');
    }
}
