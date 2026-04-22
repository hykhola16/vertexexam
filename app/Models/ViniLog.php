<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ViniLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'exam_id',
        'classification',
        'outcome',
        'source_layer',
        'model_used',
        'credits_charged',
        'cache_hit',
        'kb_hit',
        'message_hash',
        'message_preview',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'credits_charged' => 'integer',
            'cache_hit' => 'boolean',
            'kb_hit' => 'boolean',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
