<?php

namespace App\Support\Taxonomy;

final class StrongTopicIndex
{
    public static function compute(array $stats, array $config): array
    {
        $questionCount = max(0, (int) ($stats['question_count'] ?? 0));
        $attemptedCount = max(0, (int) ($stats['attempted_count'] ?? 0));
        $accuracy = self::clampPercent((float) ($stats['accuracy'] ?? 0.0));
        $skipRatio = self::clampUnit((float) ($stats['skip_ratio'] ?? 1.0));
        $behaviorRatio = self::clampUnit((float) ($stats['behavior_ratio'] ?? 1.0));
        $weaknessIndex = max(0.0, (float) ($stats['weakness_index'] ?? 100.0));
        $confidence = self::clampUnit((float) ($stats['confidence'] ?? 0.0));
        $coverageRatio = self::clampUnit((float) ($stats['coverage_ratio'] ?? 1.0));

        $reasons = [];
        if ($questionCount < (int) ($config['min_question_count'] ?? 3)) {
            $reasons[] = 'low_question_volume';
        }
        if ($attemptedCount < (int) ($config['min_attempted_count'] ?? 2)) {
            $reasons[] = 'low_attempt_volume';
        }
        if ($accuracy < (float) ($config['min_accuracy'] ?? 75.0)) {
            $reasons[] = 'low_accuracy';
        }
        if ($skipRatio > (float) ($config['max_skip_ratio'] ?? 0.20)) {
            $reasons[] = 'high_skip_ratio';
        }
        if ($behaviorRatio > (float) ($config['max_behavior_ratio'] ?? 0.35)) {
            $reasons[] = 'unstable_behavior';
        }
        if ($weaknessIndex > (float) ($config['max_weakness_index'] ?? 25.0)) {
            $reasons[] = 'weakness_too_high';
        }
        if ($confidence < (float) ($config['min_confidence'] ?? 0.45)) {
            $reasons[] = 'low_confidence';
        }
        if ($coverageRatio < (float) ($config['min_coverage_ratio'] ?? 0.34)) {
            $reasons[] = 'low_coverage';
        }

        $accuracyScore = self::scaleFromThreshold(
            $accuracy,
            (float) ($config['min_accuracy'] ?? 75.0),
            100.0
        );
        $skipHealth = self::clampUnit(1 - self::safeDivide(
            $skipRatio,
            max(0.0001, (float) ($config['max_skip_ratio'] ?? 0.20))
        ));
        $behaviorHealth = self::clampUnit(1 - self::safeDivide(
            $behaviorRatio,
            max(0.0001, (float) ($config['max_behavior_ratio'] ?? 0.35))
        ));
        $weaknessRelief = self::clampUnit(1 - self::safeDivide(
            $weaknessIndex,
            max(0.0001, (float) ($config['max_weakness_index'] ?? 25.0))
        ));
        $coverageHealth = self::scaleFromThreshold(
            $coverageRatio,
            (float) ($config['min_coverage_ratio'] ?? 0.34),
            1.0
        );
        $evidenceScore = self::clampUnit(self::safeDivide(
            $questionCount,
            max(1, (int) ($config['evidence_target_questions'] ?? 6))
        ));
        $confidenceScore = self::clampUnit(self::safeDivide(
            $confidence,
            max(0.0001, (float) ($config['confidence_target'] ?? 0.80))
        ));

        $weights = $config['weights'] ?? [];
        $raw = (
            ($accuracyScore * (float) ($weights['accuracy'] ?? 0.45))
            + ($behaviorHealth * (float) ($weights['behavior'] ?? 0.20))
            + ($skipHealth * (float) ($weights['skip'] ?? 0.15))
            + ($weaknessRelief * (float) ($weights['weakness_relief'] ?? 0.10))
            + ($coverageHealth * (float) ($weights['coverage'] ?? 0.10))
        );

        $eligible = $reasons === [];
        $index = $eligible ? round($raw * $evidenceScore * $confidenceScore * 100, 4) : 0.0;

        return [
            'index' => $index,
            'eligible' => $eligible,
            'reasons' => $reasons,
            'components' => [
                'accuracy_score' => round($accuracyScore, 4),
                'behavior_health' => round($behaviorHealth, 4),
                'skip_health' => round($skipHealth, 4),
                'weakness_relief' => round($weaknessRelief, 4),
                'coverage_health' => round($coverageHealth, 4),
                'evidence_score' => round($evidenceScore, 4),
                'confidence_score' => round($confidenceScore, 4),
                'raw_score' => round($raw, 4),
            ],
        ];
    }

    private static function scaleFromThreshold(float $value, float $minimum, float $maximum): float
    {
        if ($maximum <= $minimum) {
            return 0.0;
        }

        return self::clampUnit(($value - $minimum) / ($maximum - $minimum));
    }

    private static function clampPercent(float $value): float
    {
        return max(0.0, min(100.0, $value));
    }

    private static function clampUnit(float $value): float
    {
        return max(0.0, min(1.0, $value));
    }

    private static function safeDivide(float $numerator, float $denominator): float
    {
        return $denominator > 0 ? ($numerator / $denominator) : 0.0;
    }
}
