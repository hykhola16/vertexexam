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
        'plan_type',
        'purchase_token',
        'purchase_token_hash',
        'linked_purchase_token_hash',
        'order_id',
        'status',
        'purchase_state',
        'subscription_state',
        'payment_state',
        'acknowledgement_state',
        'acknowledgement_status',
        'consumed_state',
        'auto_renewing',
        'is_test_purchase',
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
            'is_test_purchase' => 'boolean',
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
