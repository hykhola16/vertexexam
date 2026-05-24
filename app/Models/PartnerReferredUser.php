<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PartnerReferredUser extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'partner_id',
        'user_id',
        'first_payment_transaction_id',
        'first_play_purchase_id',
        'referral_code',
        'status',
        'eligible_for_lifetime_commission',
        'attributed_at',
        'expires_at',
        'premium_converted_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'eligible_for_lifetime_commission' => 'boolean',
            'attributed_at' => 'datetime',
            'expires_at' => 'datetime',
            'premium_converted_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
