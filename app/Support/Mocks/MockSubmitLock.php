<?php

namespace App\Support\Mocks;

class MockSubmitLock
{
    public const MINIMUM_SECONDS = 600;

    public const RULE_TEXT = 'This mock can be submitted only after at least 10 minutes in this test.';

    public static function appliesToType(?string $mockType): bool
    {
        return in_array(strtolower((string) $mockType), ['full', 'expert', 'pyq'], true);
    }

    public static function buildPayload(?string $mockType, int $elapsedSeconds = 0, ?int $timeRemainingSeconds = null): array
    {
        $required = self::appliesToType($mockType);
        $remainingSeconds = $required
            ? max(0, self::MINIMUM_SECONDS - max(0, $elapsedSeconds))
            : 0;
        $timeIsOver = $timeRemainingSeconds !== null && $timeRemainingSeconds <= 0;

        return [
            'required' => $required,
            'minimum_seconds' => self::MINIMUM_SECONDS,
            'elapsed_seconds' => max(0, $elapsedSeconds),
            'remaining_seconds' => $remainingSeconds,
            'can_submit_now' => ! $required || $remainingSeconds === 0 || $timeIsOver,
            'rule_text' => self::RULE_TEXT,
        ];
    }
}
