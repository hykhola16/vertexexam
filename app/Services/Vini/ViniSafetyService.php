<?php

namespace App\Services\Vini;

class ViniSafetyService
{
    public function redactPII(string $text): string
    {
        $patterns = [
            '/(?<!\d)(?:\+91[\s-]?)?[6-9]\d{4}[\s-]?\d{5}(?!\d)/u',
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/iu',
            '/\b(?:sk|rk|pk|AKIA|AIza|ghp|gho|xoxb|xoxp)[A-Za-z0-9_\-]{8,}\b/u',
            '/\b\d{12,18}\b/u',
            '/\b\d{1,5}\s+(?:(?:[A-Za-z0-9.\'-]+)\s+){0,6}(?:street|st|road|rd|lane|ln|avenue|ave|sector|block|colony|nagar|mohalla|gali)\b[^\n,]*/iu',
        ];

        return trim((string) preg_replace($patterns, '[REDACTED]', $text));
    }

    public function sanitizeForPrompt(string $text): string
    {
        $text = $this->redactPII($text);
        $text = str_replace(["\0", "\r"], ['', "\n"], $text);

        return trim(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    public function sanitizeResponse(string $text): string
    {
        $text = $this->redactPII($text);
        $text = strip_tags($text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }
}
