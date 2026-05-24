<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PartnerCommission extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'partner_id',
        'partner_referred_user_id',
        'user_id',
        'payment_transaction_id',
        'play_purchase_id',
        'partner_payout_id',
        'status',
        'plan_period_start',
        'payment_reference',
        'gross_amount',
        'commission_amount',
        'meta',
        'approved_at',
        'paid_at',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'plan_period_start' => 'date',
            'gross_amount' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'meta' => 'array',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
            'reversed_at' => 'datetime',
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
