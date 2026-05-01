<?php

namespace App\Services;

use App\Models\User;

class OcrModerationService
{
    public function __construct(
        protected LocalRuleModerationService $localRuleModerationService,
        protected GeminiModerationService $geminiModerationService,
    ) {
    }

    public function moderateExtractedText(?string $text, User $user): array
    {
        $value = trim((string) $text);
        if ($value === '') {
            return [
                'source' => 'ocr',
                'action' => 'approve',
                'risk_score' => 0,
                'reason' => 'No OCR text found.',
                'categories' => [],
                'matched_terms' => [],
            ];
        }

        $local = $this->localRuleModerationService->moderateText($value, ['kind' => 'image_ocr']);
        if ($local['action'] === 'block') {
            return $local + ['source' => 'ocr_local'];
        }

        $gemini = $this->geminiModerationService->moderate($local['normalized']['normalized'], (int) $user->id, ['kind' => 'image_ocr']);

        return [
            'source' => 'ocr',
            'action' => $this->strictestAction($local['action'], $gemini['action']),
            'risk_score' => max((int) $local['risk_score'], (int) $gemini['risk_score']),
            'reason' => $gemini['action'] !== 'approve' ? $gemini['reason'] : $local['reason'],
            'categories' => array_values(array_unique(array_merge($local['categories'] ?? [], $gemini['categories'] ?? []))),
            'matched_terms' => $local['matched_terms'] ?? [],
            'text' => $value,
            'local' => $local,
            'gemini' => $gemini,
        ];
    }

    protected function strictestAction(string $local, string $gemini): string
    {
        $rank = ['approve' => 0, 'hold' => 1, 'block' => 2];

        return ($rank[$gemini] ?? 0) > ($rank[$local] ?? 0) ? $gemini : $local;
    }
}
