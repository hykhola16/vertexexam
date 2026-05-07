<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiCoinTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'ai_coin_pack_id',
        'purchase_transaction_id',
        'wallet_transaction_id',
        'order_id',
        'purchase_token',
        'product_id',
        'coins',
        'status',
        'acknowledged_at',
        'consumed_at',
        'granted_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'acknowledged_at' => 'datetime',
            'consumed_at' => 'datetime',
            'granted_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function aiCoinPack(): BelongsTo
    {
        return $this->belongsTo(AiCoinPack::class);
    }

    public function purchaseTransaction(): BelongsTo
    {
        return $this->belongsTo(PurchaseTransaction::class);
    }

    public function walletTransaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class);
    }
}
