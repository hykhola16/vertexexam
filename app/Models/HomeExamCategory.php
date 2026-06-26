<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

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

    public function logoSvgMarkup(): ?string
    {
        if (! filled($this->logo_path) || ! Storage::disk('public')->exists($this->logo_path)) {
            return null;
        }

        $svg = trim((string) Storage::disk('public')->get($this->logo_path));
        if ($svg === '' || ! preg_match('/<svg\b([^>]*)>/i', $svg, $matches)) {
            return null;
        }

        $svgAttributes = $matches[1] ?? '';
        $normalizedAttributes = $svgAttributes;
        $svg = preg_replace('/<\?xml[^>]*\?>/i', '', $svg) ?? $svg;
        $svg = preg_replace('/<!DOCTYPE[^>]*>/i', '', $svg) ?? $svg;

        if (! preg_match('/\bxmlns\s*=/i', $normalizedAttributes)) {
            $normalizedAttributes .= ' xmlns="http://www.w3.org/2000/svg"';
        }

        if (! preg_match('/\bviewBox\s*=/i', $normalizedAttributes)) {
            $width = $this->extractSvgDimension($normalizedAttributes, 'width');
            $height = $this->extractSvgDimension($normalizedAttributes, 'height');

            if ($width !== null && $height !== null) {
                $normalizedAttributes .= sprintf(
                    ' viewBox="0 0 %s %s"',
                    $this->formatSvgDimension($width),
                    $this->formatSvgDimension($height)
                );
            }
        }

        if (! preg_match('/\bpreserveAspectRatio\s*=/i', $normalizedAttributes)) {
            $normalizedAttributes .= ' preserveAspectRatio="xMidYMid meet"';
        }

        $normalizedTag = '<svg'.rtrim($normalizedAttributes).'>';
        $svg = preg_replace('/<svg\b[^>]*>/i', $normalizedTag, $svg, 1) ?? $svg;

        return preg_replace('/>\s+</', '><', trim($svg)) ?? trim($svg);
    }

    protected function extractSvgDimension(string $attributes, string $name): ?float
    {
        if (! preg_match('/\b'.$name.'\s*=\s*["\']?\s*([0-9]+(?:\.[0-9]+)?)\s*(?:px)?\s*["\']?/i', $attributes, $matches)) {
            return null;
        }

        return isset($matches[1]) ? (float) $matches[1] : null;
    }

    protected function formatSvgDimension(float $value): string
    {
        if ((float) ((int) $value) === $value) {
            return (string) ((int) $value);
        }

        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
