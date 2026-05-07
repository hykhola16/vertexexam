<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileUpdateVerification extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'public_token',
        'status',
        'requested_from',
        'delivery_channel',
        'delivery_destination',
        'requested_phone',
        'requested_phone_country_code',
        'requested_normalized_phone',
        'pending_payload',
        'otp_hash',
        'otp_expires_at',
        'otp_last_sent_at',
        'resend_available_at',
        'send_count',
        'verify_attempt_count',
        'verified_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'pending_payload' => 'array',
            'otp_expires_at' => 'datetime',
            'otp_last_sent_at' => 'datetime',
            'resend_available_at' => 'datetime',
            'verified_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
