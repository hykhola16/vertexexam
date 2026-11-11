<?php

namespace App\Support;

use App\Domain\Practice\PracticePolicy;
use App\Domain\Recovery\RecoveryRules;
use App\Domain\Weakness\WeaknessEstimator;
use InvalidArgumentException;

/** Single source of truth for the admin rule editor. Runtime validation remains in domain classes. */
final class RuleEditorSchemas
{
    public static function for(string $mode): array
    {
        return match ($mode) {
            'weakness' => self::weakness(),
            'practice' => self::practice(),
            'recovery' => self::recovery(),
            default => throw new InvalidArgumentException('UNKNOWN_RULE_EDITOR_SCHEMA'),
        };
    }

    private static function weakness(): array
    {
        return self::schema('weakness', 'Weakness Analysis Rules', WeaknessEstimator::DEFAULTS, [
            self::number('minimum_independent_questions', 'Minimum independent questions', 1, 3650, 'Evidence required before a concept can be classified.'),
            self::number('minimum_distinct_tests', 'Minimum distinct tests', 1, 3650, 'Evidence must come from this many different tests.'),
            self::number('confidence_half_sample', 'Confidence half-sample', 1, 3650, 'Higher values make confidence increase more slowly.'),
            self::number('recent_days', 'Recent performance window', 1, 3650, 'Days treated as recent while calculating a trend.', 'days'),
            self::number('half_life_days', 'Evidence half-life', 1, 3650, 'Age at which older evidence has roughly half its current weight.', 'days'),
            self::percent('critical_mastery_bps', 'Critical weakness below', 1, 10000, 'Supported mastery below this level is Critical.'),
            self::percent('high_mastery_bps', 'High weakness below', 1, 10000, 'Supported mastery below this level is High.'),
            self::percent('moderate_mastery_bps', 'Moderate weakness below', 1, 10000, 'Supported mastery below this level is Moderate.'),
        ]);
    }

    private static function practice(): array
    {
        return self::schema('practice', 'Smart Practice Rules', PracticePolicy::DEFAULTS, [
            self::number('default_questions', 'Default questions', 1, 50, 'Questions used when the student does not choose a count.'),
            self::number('max_questions', 'Maximum questions', 1, 50, 'Hard maximum for one practice session.'),
            self::percent('mixed_weakness_bps', 'Weakness share in Smart Mixed', 1, 9999, 'Share reserved for supported weak concepts.'),
            self::number('repeat_cooldown_days', 'Repeat cooldown', 0, 365, 'Avoid recently seen identical questions for this many days.', 'days'),
            self::percent('recovery_holdout_bps', 'Recovery reserve', 0, 5000, 'Question pool kept unseen for independent recovery checks.'),
            self::number('max_questions_per_concept', 'Maximum per concept', 1, 50, 'Prevents one concept from dominating a session.'),
            self::number('session_duration_minutes', 'Session duration', 5, 180, 'Time allowed for one practice session.', 'minutes'),
            self::fixed('feedback_mode', 'Feedback timing', 'Answer and explanation are shown only after submission.'),
        ]);
    }

    private static function recovery(): array
    {
        return self::schema('recovery', 'Recovery & Revision Rules', RecoveryRules::DEFAULTS, [
            self::number('verification_questions', 'Verification questions', 6, 30, 'Fresh questions used by a recovery verification test.'),
            self::percent('verification_pass_bps', 'Verification pass score', 5000, 10000, 'Correct answers required across all verification questions.'),
            self::number('minimum_practice_correct', 'Minimum correct practice answers', 1, 20, 'Independent correct practice evidence required before verification.'),
            self::number('minimum_delay_hours', 'Minimum verification delay', 1, 168, 'Waiting time after practice before verification.', 'hours'),
            self::number('revision_questions', 'Revision questions', 3, 30, 'Questions in each scheduled revision check.'),
            self::percent('revision_pass_bps', 'Revision pass score', 5000, 10000, 'Correct answers required across all revision questions.'),
            self::fixed('revision_days', 'Revision schedule', 'Protected spaced-revision schedule.'),
            self::number('session_minutes', 'Recovery session duration', 5, 120, 'Time allowed for recovery and revision tests.', 'minutes'),
            self::number('max_eligible_pool_scan', 'Eligible pool scan limit', 100, 6000, 'Maximum question records inspected while assembling a test.'),
        ]);
    }

    private static function schema(string $mode, string $title, array $defaults, array $fields): array
    {
        foreach ($fields as &$field) {
            $field['default'] = $defaults[$field['key']];
        }
        unset($field);

        return ['mode' => $mode, 'title' => $title, 'schema_version' => 1, 'fields' => $fields];
    }

    private static function number(string $key, string $label, int $min, int $max, string $help, ?string $suffix = null): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'integer', 'min' => $min, 'max' => $max,
            'step' => 1, 'suffix' => $suffix, 'readonly' => false, 'help' => $help];
    }

    private static function percent(string $key, string $label, int $min, int $max, string $help): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'percent_bps', 'min' => $min / 100,
            'max' => $max / 100, 'step' => .01, 'suffix' => '%', 'readonly' => false, 'help' => $help];
    }

    private static function fixed(string $key, string $label, string $help): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'fixed', 'readonly' => true, 'help' => $help];
    }
}
