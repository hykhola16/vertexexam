<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GooglePlayRtdnMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'message_id',
        'package_name',
        'notification_category',
        'notification_type',
        'purchase_token_hash',
        'purchase_token_encrypted',
        'status',
        'attempts',
        'published_at',
        'processed_at',
        'last_error',
        'payload',
    ];

    protected $hidden = [
        'purchase_token_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'notification_type' => 'integer',
            'attempts' => 'integer',
            'published_at' => 'datetime',
            'processed_at' => 'datetime',
            'payload' => 'array',
            'purchase_token_encrypted' => 'encrypted',
        ];
    }
}
