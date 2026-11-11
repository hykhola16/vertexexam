<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MediaAsset extends Model
{
    protected $fillable = ['uploaded_by','disk','path','original_name','mime_type','size_bytes','sha256','visibility'];
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }
}
