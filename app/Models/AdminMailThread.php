<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdminMailThread extends Model
{
    use HasFactory;

    protected $fillable = [
        'recipient_user_id',
        'created_by_admin_id',
        'recipient_name',
        'recipient_email',
        'subject',
        'status',
        'sync_status',
        'last_message_at',
        'last_direction',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_admin_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AdminMailMessage::class, 'thread_id');
    }
}
