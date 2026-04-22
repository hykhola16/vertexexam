<?php

namespace App\Services\Vini;

class ClassifierService
{
    public function classify(array $normalized): string
    {
        $text = (string) ($normalized['normalized'] ?? '');

        if ($text === '') {
            return 'irrelevant';
        }

        if ($this->matchesAnyKeyword($text, config('vini.classifier.greeting_keywords', [])) && count($normalized['tokens'] ?? []) <= 5) {
            return 'greeting';
        }

        if ($this->matchesAnyKeyword($text, config('vini.classifier.current_affairs_keywords', []))) {
            return 'current_affairs';
        }

        if ($this->matchesAnyKeyword($text, config('vini.classifier.semi_related_keywords', []))) {
            return 'semi_related';
        }

        if ($this->matchesAnyKeyword($text, config('vini.classifier.exam_keywords', []))) {
            return 'exam_related';
        }

        return 'irrelevant';
    }

    protected function matchesAnyKeyword(string $text, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            $needle = trim(mb_strtolower((string) $keyword, 'UTF-8'));
            if ($needle !== '' && str_contains($text, $needle)) {
                return true;
            }
        }

        return false;
    }
}
