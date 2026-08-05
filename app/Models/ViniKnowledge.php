<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ViniKnowledge extends Model
{
    use HasFactory;

    protected $table = 'vini_knowledge';

    protected $fillable = [
        'exam_id',
        'subject_id',
        'topic_id',
        'title',
        'question',
        'answer',
        'category',
        'tags',
        'search_text',
        'priority',
        'is_active',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'priority' => 'integer',
            'is_active' => 'boolean',
            'meta' => 'array',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TaxonomyExam::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
