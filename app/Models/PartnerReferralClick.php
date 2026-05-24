<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerReferralClick extends Model
{
    use HasFactory;

    protected $fillable = [
        'partner_id',
        'referral_code',
        'landing_page',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'ip_address',
        'user_agent',
        'fraud_score',
        'is_suspicious',
        'clicked_at',
    ];

    protected function casts(): array
    {
        return [
            'is_suspicious' => 'boolean',
            'fraud_score' => 'integer',
            'clicked_at' => 'datetime',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
