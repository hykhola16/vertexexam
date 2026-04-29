<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxonomyMockQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'taxonomy_mock_id',
        'taxonomy_question_id',
        'position',
        'selection_meta',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'selection_meta' => 'array',
        ];
    }

    public function mock(): BelongsTo
    {
        return $this->belongsTo(TaxonomyMock::class, 'taxonomy_mock_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TaxonomyQuestion::class, 'taxonomy_question_id');
    }
}
