<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationVerification extends Model
{
    use HasFactory;

    protected $fillable = [
        'public_token',
        'status',
        'name',
        'email',
        'phone',
        'phone_country_code',
        'normalized_phone',
        'selected_exam_id',
        'referral_code',
        'password_hash',
        'terms_accepted_at',
        'delivery_channel',
        'delivery_destination',
        'delivery_status',
        'delivery_attempt_token',
        'delivery_requested_at',
        'delivery_started_at',
        'delivered_at',
        'delivery_failed_at',
        'delivery_error_code',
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
            'terms_accepted_at' => 'datetime',
            'delivery_requested_at' => 'datetime',
            'delivery_started_at' => 'datetime',
            'delivered_at' => 'datetime',
            'delivery_failed_at' => 'datetime',
            'otp_expires_at' => 'datetime',
            'otp_last_sent_at' => 'datetime',
            'resend_available_at' => 'datetime',
            'verified_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TaxonomyExam::class, 'selected_exam_id');
    }
}
