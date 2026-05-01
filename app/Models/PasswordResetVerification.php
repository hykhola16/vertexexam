<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PasswordResetVerification extends Model
{
    use HasFactory;

    protected $fillable = [
        'public_token',
        'user_id',
        'status',
        'email',
        'phone',
        'phone_country_code',
        'normalized_phone',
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
