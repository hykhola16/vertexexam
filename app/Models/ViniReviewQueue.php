<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ViniReviewQueue extends Model
{
    use HasFactory;

    protected $table = 'vini_review_queue';

    protected $fillable = [
        'user_id',
        'request_id',
        'session_id',
        'query_hash',
        'message_preview',
        'generated_answer',
        'intent',
        'confidence',
        'answer_basis',
        'sources',
        'reason',
        'status',
        'admin_notes',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'sources' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
