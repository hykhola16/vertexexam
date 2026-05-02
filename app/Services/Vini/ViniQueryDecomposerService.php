<?php

namespace App\Services\Vini;

use Illuminate\Support\Str;

class ViniQueryDecomposerService
{
    public function decompose(string $query): array
    {
        $clean = trim($query);
        if ($clean === '') {
            return [];
        }

        $protected = preg_replace('/(\d)\s*([+\-*\/x×])\s*(\d)/u', '$1__MATH__$2__MATH__$3', $clean) ?? $clean;
        $parts = preg_split('/\s*(?:\?+|\band\b|\baur\b|\bor\b|sath me)\s*/iu', $protected) ?: [];
        $parts = collect($parts)
            ->map(fn (string $part) => str_replace('__MATH__', ' ', trim($part)))
            ->filter()
            ->take(3)
            ->values()
            ->all();

        if (count($parts) <= 1) {
            return [$clean];
        }

        return array_map(fn (string $part) => Str::finish(Str::ucfirst($part), '?'), $parts);
    }
}
