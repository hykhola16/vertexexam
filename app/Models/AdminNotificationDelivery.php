<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminNotificationDelivery extends Model
{
    use HasFactory;

    protected $fillable = [
        'campaign_id',
        'user_id',
        'channel',
        'status',
        'external_message_id',
        'delivered_at',
        'error_message',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'delivered_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdminNotificationCampaign::class, 'campaign_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
