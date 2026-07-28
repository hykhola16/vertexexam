<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'public_id',
        'user_id',
        'pricing_plan_id',
        'ai_coin_pack_id',
        'alternative_billing_intent_id',
        'gateway',
        'order_id',
        'cf_order_id',
        'payment_session_id',
        'purchase_type',
        'checkout_context',
        'status',
        'currency',
        'amount',
        'paid_amount',
        'payment_reference',
        'payment_message',
        'gateway_response',
        'return_payload',
        'webhook_payload',
        'paid_at',
        'expires_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'paid_amount' => 'float',
            'gateway_response' => 'array',
            'return_payload' => 'array',
            'webhook_payload' => 'array',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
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

    public function alternativeBillingIntent(): BelongsTo
    {
        return $this->belongsTo(AlternativeBillingIntent::class);
    }

    public function aiCoinPack(): BelongsTo
    {
        return $this->belongsTo(AiCoinPack::class);
    }

    public function paymentTransaction(): HasOne
    {
        return $this->hasOne(PaymentTransaction::class);
    }

    public function purchaseSubjectName(): string
    {
        return $this->pricingPlan?->name
            ?: $this->aiCoinPack?->name
            ?: (string) data_get($this->meta, 'purchase_name', 'Vertex Upgrade');
    }
}
