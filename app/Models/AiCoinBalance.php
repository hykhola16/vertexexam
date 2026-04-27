<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiCoinBalance extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'balance',
        'lifetime_credited',
        'lifetime_debited',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
