<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobNotificationCampaignMetric extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'first_sent_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'completed_at' => 'datetime',
            'send_rate' => 'decimal:4',
            'failure_rate' => 'decimal:4',
            'click_rate' => 'decimal:4',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(JobNotificationCampaign::class, 'campaign_id');
    }
}
