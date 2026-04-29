<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxonomyBookmark extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'taxonomy_question_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TaxonomyQuestion::class, 'taxonomy_question_id');
    }
}
