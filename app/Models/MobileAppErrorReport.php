<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MobileAppErrorReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'platform',
        'severity',
        'category',
        'fingerprint',
        'screen',
        'action',
        'app_version',
        'app_build',
        'release_channel',
        'error_class',
        'message',
        'stack_trace',
        'context',
        'device',
        'ip_address',
        'user_agent',
        'occurrence_count',
        'first_seen_at',
        'last_seen_at',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'device' => 'array',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
