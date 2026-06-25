<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlayPurchase extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'product_id',
        'purchase_token',
        'purchase_token_hash',
        'purchase_type',
        'amount',
        'coins_added',
        'status',
        'google_response',
        'consumed_at',
        'acknowledged_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'coins_added' => 'integer',
            'google_response' => 'array',
            'consumed_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
