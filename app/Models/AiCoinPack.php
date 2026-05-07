<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiCoinPack extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'coins',
        'bonus_coins',
        'price',
        'is_featured',
        'description',
        'features',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'features' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function paymentOrders(): HasMany
    {
        return $this->hasMany(PaymentOrder::class);
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function aiCoinTransactions(): HasMany
    {
        return $this->hasMany(AiCoinTransaction::class);
    }

    public function totalCoins(): int
    {
        return (int) $this->coins + (int) $this->bonus_coins;
    }
}
