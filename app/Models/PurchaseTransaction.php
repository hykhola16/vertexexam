<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PurchaseTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'pricing_plan_id',
        'purchase_type',
        'source',
        'package_name',
        'product_id',
        'purchase_token',
        'order_id',
        'status',
        'purchase_state',
        'payment_state',
        'acknowledgement_state',
        'consumed_state',
        'auto_renewing',
        'purchased_at',
        'expiry_at',
        'last_verified_at',
        'raw_response',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'acknowledgement_state' => 'boolean',
            'consumed_state' => 'boolean',
            'auto_renewing' => 'boolean',
            'purchased_at' => 'datetime',
            'expiry_at' => 'datetime',
            'last_verified_at' => 'datetime',
            'raw_response' => 'array',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pricingPlan(): BelongsTo
    {
        return $this->belongsTo(PricingPlan::class);
    }

    public function aiCoinTransaction(): HasOne
    {
        return $this->hasOne(AiCoinTransaction::class);
    }
}
