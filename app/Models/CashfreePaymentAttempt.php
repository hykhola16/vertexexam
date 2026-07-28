<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashfreePaymentAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'payment_order_id',
        'alternative_billing_intent_id',
        'order_id',
        'cf_payment_id',
        'payment_status',
        'payment_amount',
        'payment_currency',
        'payment_message',
        'is_captured',
        'payload_hash',
        'payload',
        'payment_time',
        'verified_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payment_amount' => 'float',
            'is_captured' => 'boolean',
            'payload' => 'array',
            'payment_time' => 'datetime',
            'verified_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }

    public function alternativeBillingIntent(): BelongsTo
    {
        return $this->belongsTo(AlternativeBillingIntent::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ExternalTransactionReport::class);
    }
}
