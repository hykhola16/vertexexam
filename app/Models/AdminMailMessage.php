<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminMailMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'thread_id',
        'admin_user_id',
        'recipient_user_id',
        'direction',
        'status',
        'from_name',
        'from_email',
        'to_name',
        'to_email',
        'subject',
        'body',
        'sent_at',
        'received_at',
        'provider_message_id',
        'error_message',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(AdminMailThread::class, 'thread_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }
}
