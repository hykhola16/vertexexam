<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemHealthSnapshot extends Model
{
    use HasFactory;

    protected $fillable = [
        'current_cpu',
        'cpu_1min_avg',
        'cpu_usage',
        'load_average_1min',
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
            'current_cpu' => 'float',
            'cpu_1min_avg' => 'float',
            'cpu_usage' => 'float',
            'load_average_1min' => 'float',
            'ram_usage' => 'float',
            'disk_usage' => 'float',
            'recent_500_errors' => 'integer',
            'payment_failures' => 'integer',
            'ai_api_failures' => 'integer',
            'checked_at' => 'datetime',
        ];
    }
}
