<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PartnerRegistrationVerification extends Model
{
    use HasFactory;

    protected $fillable = [
        'public_token',
        'status',
        'name',
        'email',
        'phone_country_code',
        'phone',
        'normalized_phone',
        'desired_referral_code',
        'password_hash',
        'pan_number',
        'payout_method',
        'upi_id',
        'bank_name',
        'bank_account_name',
        'bank_account_number',
        'bank_ifsc',
        'kyc_pan_path',
        'kyc_address_proof_type',
        'kyc_address_front_path',
        'kyc_address_back_path',
        'kyc_bank_proof_path',
        'otp_hash',
        'otp_expires_at',
        'otp_last_sent_at',
        'resend_available_at',
        'verify_attempt_count',
        'send_count',
        'delivery_channel',
        'delivery_destination',
        'terms_accepted_at',
        'verified_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'otp_expires_at' => 'datetime',
            'otp_last_sent_at' => 'datetime',
            'resend_available_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'verified_at' => 'datetime',
            'meta' => 'array',
        ];
    }
}
