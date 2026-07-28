<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalTransactionReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'alternative_billing_intent_id',
        'payment_order_id',
        'cashfree_payment_attempt_id',
        'type',
        'status',
        'idempotency_key',
        'external_transaction_id',
        'cashfree_refund_id',
        'cashfree_refund_reference',
        'refund_amount',
        'refund_currency',
        'refund_time',
        'request_payload',
        'response_payload',
        'attempt_count',
        'http_status',
        'error_code',
        'error_message',
        'last_attempt_at',
        'next_retry_at',
        'reported_at',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'refund_amount' => 'float',
            'refund_time' => 'datetime',
            'request_payload' => 'array',
            'response_payload' => 'array',
            'last_attempt_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'reported_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function alternativeBillingIntent(): BelongsTo
    {
        return $this->belongsTo(AlternativeBillingIntent::class);
    }

    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }

    public function cashfreePaymentAttempt(): BelongsTo
    {
        return $this->belongsTo(CashfreePaymentAttempt::class);
    }
}
