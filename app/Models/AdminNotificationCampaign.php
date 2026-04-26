<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdminNotificationCampaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_user_id',
        'title',
        'body',
        'type',
        'action_url',
        'channels',
        'audience',
        'recipient_count',
        'status',
        'sent_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'audience' => 'array',
            'meta' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(AdminNotificationDelivery::class, 'campaign_id');
    }
}
