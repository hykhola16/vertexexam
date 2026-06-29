<?php

namespace App\Support\Mocks;

class MockExamRules
{
    public const OPTIONS_PER_QUESTION = 5;

    public const MARK_PER_QUESTION = 1.0;

    public const NEGATIVE_MARK_ENABLED = false;

    public const NEGATIVE_MARK = 0.0;

    public const UNSELECTED_PENALTY = 1.0;

    public const SCORING_RULE = 'explicit_not_attempted_option';

    public const FULL_MOCK_DURATION_MINUTES = 105;

    public const NOT_ATTEMPTED_OPTION_KEY = 'E';

    public const NOT_ATTEMPTED_TEXT_EN = 'Not attempted';

    public const NOT_ATTEMPTED_TEXT_HI = 'अप्रयासित';

    public const NOT_WILLING_TO_ANSWER_TEXT_EN = 'Not attempted';

    public const NOT_WILLING_TO_ANSWER_TEXT_HI = 'अप्रयासित';

    public static function durationMinutesFor(?string $mockType, ?int $fallbackMinutes = null): int
    {
        if (in_array(strtolower((string) $mockType), ['full', 'expert'], true)) {
            return self::FULL_MOCK_DURATION_MINUTES;
        }

        return max(1, (int) ($fallbackMinutes ?? 1));
    }
}
