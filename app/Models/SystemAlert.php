<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemAlert extends Model
{
    use HasFactory;

    protected $fillable = [
        'alert_key',
        'title',
        'message',
        'severity',
        'status',
        'source',
        'metric_value',
        'cooldown_until',
        'email_sent_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'cooldown_until' => 'datetime',
            'email_sent_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }
}
