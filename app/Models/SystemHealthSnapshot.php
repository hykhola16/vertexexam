<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemHealthSnapshot extends Model
{
    use HasFactory;

    protected $fillable = [
        'cpu_usage',
        'ram_usage',
        'disk_usage',
        'queue_status',
        'db_status',
        'recent_500_errors',
        'payment_failures',
        'ai_api_failures',
        'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'cpu_usage' => 'float',
            'ram_usage' => 'float',
            'disk_usage' => 'float',
            'recent_500_errors' => 'integer',
            'payment_failures' => 'integer',
            'ai_api_failures' => 'integer',
            'checked_at' => 'datetime',
        ];
    }
}
