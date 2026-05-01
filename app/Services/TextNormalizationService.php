<?php

namespace App\Services;

use Illuminate\Support\Str;
use Normalizer;
use Transliterator;

class TextNormalizationService
{
    public function normalizeText(?string $text): array
    {
        $original = trim((string) $text);
        $withoutInvisible = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $original) ?? $original;
        $nfc = class_exists(Normalizer::class) ? (Normalizer::normalize($withoutInvisible, Normalizer::FORM_C) ?: $withoutInvisible) : $withoutInvisible;
        $latin = $this->toLatinAscii($nfc);
        $lower = Str::lower($latin);
        $leet = strtr($lower, [
            '0' => 'o',
            '1' => 'i',
            '3' => 'e',
            '4' => 'a',
            '5' => 's',
            '7' => 't',
            '@' => 'a',
            '$' => 's',
        ]);
        $collapsed = preg_replace('/(.)\1{2,}/u', '$1', $leet) ?? $leet;
        $symbolStripped = preg_replace('/[^\pL\pN\s]+/u', ' ', $collapsed) ?? $collapsed;
        $normalized = preg_replace('/\s+/u', ' ', trim($symbolStripped)) ?? trim($symbolStripped);
        $compact = preg_replace('/[\s\.\,\-\_\+\=\~\`\!\@\#\$\%\^\&\*\(\)\[\]\{\}\|\/\\\\]+/u', '', $normalized) ?? $normalized;

        return [
            'original' => $original,
            'nfc' => $nfc,
            'latin' => $latin,
            'normalized' => $normalized,
            'compact' => $compact,
            'devanagari' => $this->normalizeDevanagari($nfc),
            'fingerprint' => hash('sha256', $compact !== '' ? $compact : $normalized),
        ];
    }

    public function normalizeFields(array $fields): array
    {
        $joined = collect($fields)
            ->filter(fn ($value) => is_scalar($value) && trim((string) $value) !== '')
            ->map(fn ($value) => trim((string) $value))
            ->implode("\n");

        return $this->normalizeText($joined);
    }

    protected function toLatinAscii(string $value): string
    {
        if (class_exists(Transliterator::class)) {
            $transliterator = Transliterator::create('Any-Latin; Latin-ASCII; NFC');
            if ($transliterator) {
                return (string) $transliterator->transliterate($value);
            }
        }

        return Str::ascii($value);
    }

    protected function normalizeDevanagari(string $value): string
    {
        $clean = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? $value;
        $clean = class_exists(Normalizer::class) ? (Normalizer::normalize($clean, Normalizer::FORM_C) ?: $clean) : $clean;

        return preg_replace('/\s+/u', ' ', trim($clean)) ?? trim($clean);
    }
}
