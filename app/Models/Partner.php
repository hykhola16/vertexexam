<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;

class Partner extends Authenticatable
{
    use HasFactory;
    use Notifiable;
    use SoftDeletes;

    protected $fillable = [
        'partner_uid',
        'name',
        'email',
        'phone_country_code',
        'phone',
        'normalized_phone',
        'password',
        'referral_code',
        'status',
        'fraud_status',
        'agreement_status',
        'kyc_status',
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
        'approved_at',
        'rejected_at',
        'suspended_at',
        'agreement_signed_at',
        'kyc_verified_at',
        'agreement_version_signed',
        'available_balance',
        'pending_balance',
        'paid_balance',
        'negative_balance',
        'meta',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'pan_number',
        'bank_account_number',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'suspended_at' => 'datetime',
            'agreement_signed_at' => 'datetime',
            'kyc_verified_at' => 'datetime',
            'agreement_version_signed' => 'integer',
            'available_balance' => 'decimal:2',
            'pending_balance' => 'decimal:2',
            'paid_balance' => 'decimal:2',
            'negative_balance' => 'decimal:2',
            'meta' => 'array',
            'password' => 'hashed',
        ];
    }

    public function registrationVerifications(): HasMany
    {
        return $this->hasMany(PartnerRegistrationVerification::class, 'email', 'email');
    }

    public function referralClicks(): HasMany
    {
        return $this->hasMany(PartnerReferralClick::class);
    }

    public function referredUsers(): HasMany
    {
        return $this->hasMany(PartnerReferredUser::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(PartnerCommission::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(PartnerPayout::class);
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(PartnerAgreement::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(PartnerAuditLog::class);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function maskedPan(): ?string
    {
        $value = trim((string) $this->pan_number);

        if ($value === '') {
            return null;
        }

        return substr($value, 0, 3).'***'.substr($value, -2);
    }

    public function maskedBankAccount(): ?string
    {
        $value = preg_replace('/\s+/', '', (string) $this->bank_account_number);

        if (! $value) {
            return null;
        }

        return '******'.substr($value, -4);
    }

    public function maskedUpi(): ?string
    {
        $value = trim((string) $this->upi_id);

        if ($value === '') {
            return null;
        }

        if (! str_contains($value, '@')) {
            return substr($value, 0, 3).'***';
        }

        [$left, $right] = explode('@', $value, 2);

        return substr($left, 0, min(3, strlen($left))).'***@'.$right;
    }

    public function payoutMethodLabel(): string
    {
        $value = strtolower(trim((string) ($this->payout_method ?: ($this->upi_id ? 'upi' : 'bank'))));

        return match ($value) {
            'upi' => 'UPI',
            'bank' => 'Bank Transfer',
            default => 'Pending',
        };
    }
}
