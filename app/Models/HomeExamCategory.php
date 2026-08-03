<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class HomeExamCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'subtitle',
        'state',
        'taxonomy_exam_id',
        'logo_path',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TaxonomyExam::class, 'taxonomy_exam_id');
    }

    public function logoUrl(): ?string
    {
        if (! filled($this->logo_path)) {
            return null;
        }

        $normalizedPath = 'storage/'.ltrim($this->logo_path, '/');
        $request = request();

        if ($request) {
            $requestRoot = trim((string) $request->root());
            if ($requestRoot !== '') {
                return rtrim($requestRoot, '/').'/'.ltrim($normalizedPath, '/');
            }
        }

        $configuredAppUrl = trim((string) config('app.url'));
        if ($configuredAppUrl !== '') {
            return rtrim($configuredAppUrl, '/').'/'.ltrim($normalizedPath, '/');
        }

        return '/'.ltrim($normalizedPath, '/');
    }
}
