<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PricingPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_id',
        'name',
        'slug',
        'plan_type',
        'billing_cycle',
        'price',
        'discount_price',
        'duration_days',
        'is_combo',
        'covered_exam_ids',
        'features',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_combo' => 'boolean',
            'is_active' => 'boolean',
            'covered_exam_ids' => 'array',
            'features' => 'array',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TaxonomyExam::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function paymentOrders(): HasMany
    {
        return $this->hasMany(PaymentOrder::class);
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function billingCycleLabel(): string
    {
        if ((int) $this->duration_days === 180) {
            return 'Half Yearly';
        }

        return match ($this->billing_cycle) {
            'monthly' => 'Monthly',
            'yearly' => 'Yearly',
            default => 'Custom',
        };
    }

    public function durationLabel(): string
    {
        if ((int) $this->duration_days === 180) {
            return '6 months access';
        }

        return match ($this->billing_cycle) {
            'monthly' => 'Monthly plan',
            'yearly' => 'Yearly plan',
            default => $this->duration_days.' days',
        };
    }
}
