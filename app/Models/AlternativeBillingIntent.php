<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class AlternativeBillingIntent extends Model
{
    use HasFactory;

    protected $fillable = [
        'public_id',
        'user_id',
        'payment_order_id',
        'package_name',
        'product_id',
        'base_plan_id',
        'offer_id',
        'purchase_type',
        'external_transaction_token',
        'external_transaction_token_hash',
        'external_transaction_id',
        'program',
        'country_code',
        'currency',
        'expected_amount',
        'expected_pre_tax_amount',
        'expected_tax_amount',
        'tax_rate',
        'subscription_type',
        'status',
        'token_expires_at',
        'order_expires_at',
        'authorized_at',
        'reported_at',
        'refund_reported_at',
        'last_report_attempt_at',
        'next_retry_at',
        'last_error_code',
        'last_error_message',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'external_transaction_token' => 'encrypted',
            'expected_amount' => 'float',
            'expected_pre_tax_amount' => 'float',
            'expected_tax_amount' => 'float',
            'tax_rate' => 'float',
            'token_expires_at' => 'datetime',
            'order_expires_at' => 'datetime',
            'authorized_at' => 'datetime',
            'reported_at' => 'datetime',
            'refund_reported_at' => 'datetime',
            'last_report_attempt_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AlternativeBillingIntent $intent): void {
            if (! filled($intent->public_id)) {
                $intent->public_id = 'ABI-'.strtoupper(Str::random(10));
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(CashfreePaymentAttempt::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ExternalTransactionReport::class);
    }

    public function latestCreateReport(): HasOne
    {
        return $this->hasOne(ExternalTransactionReport::class)
            ->where('type', 'create')
            ->latestOfMany();
    }
}
