<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionImportBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_user_id',
        'exam_id',
        'subject_id',
        'source_name',
        'format',
        'status',
        'total_rows',
        'valid_rows',
        'imported_rows',
        'failed_rows',
        'duplicate_rows',
        'payload_preview',
        'notes',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'payload_preview' => 'array',
            'notes' => 'array',
            'imported_at' => 'datetime',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
