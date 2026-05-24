<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerAgreement extends Model
{
    use HasFactory;

    protected $fillable = [
        'partner_id',
        'agreement_version',
        'status',
        'otp_hash',
        'otp_expires_at',
        'otp_last_sent_at',
        'otp_send_count',
        'otp_verify_attempt_count',
        'ip_address',
        'user_agent',
        'pdf_path',
        'pdf_hash',
        'canonical_html_hash',
        'signed_at',
    ];

    protected function casts(): array
    {
        return [
            'otp_expires_at' => 'datetime',
            'otp_last_sent_at' => 'datetime',
            'signed_at' => 'datetime',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
