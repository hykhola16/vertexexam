<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemAlertSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_email',
        'cpu_threshold',
        'ram_threshold',
        'disk_threshold',
        'alert_cooldown_minutes',
        'enable_email_alerts',
        'error_threshold',
        'payment_failure_threshold',
        'ai_failure_threshold',
    ];

    protected function casts(): array
    {
        return [
            'cpu_threshold' => 'integer',
            'ram_threshold' => 'integer',
            'disk_threshold' => 'integer',
            'alert_cooldown_minutes' => 'integer',
            'enable_email_alerts' => 'boolean',
            'error_threshold' => 'integer',
            'payment_failure_threshold' => 'integer',
            'ai_failure_threshold' => 'integer',
        ];
    }
}
