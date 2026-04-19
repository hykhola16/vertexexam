<?php

namespace App\Services;

use App\Models\ReadinessSnapshot;
use App\Models\User;

class ReadinessService
{
    public function calculate(User $user): array
    {
        $analytics = app(AnalyticsService::class)->overview($user);
        $revisionDue = $user->revisionItems()->where('status', 'due')->count();
        $revisionDone = $user->revisionItems()->where('status', 'mastered')->count();
        $mockAverage = $analytics['mock_average'];
        $practiceAccuracy = $analytics['accuracy'];
        $consistency = min(100, $analytics['streak'] * 12);
        $revisionScore = max(0, min(100, 100 - ($revisionDue * 4) + ($revisionDone * 2)));
        $coverage = min(100, $analytics['attempted'] / 6);

        $readiness = round(
            ($practiceAccuracy * 0.35) +
            ($consistency * 0.15) +
            ($revisionScore * 0.2) +
            ($mockAverage * 0.2) +
            ($coverage * 0.1),
            1
        );

        $payload = [
            'score' => $readiness,
            'band' => match (true) {
                $readiness >= 80 => 'Exam Ready',
                $readiness >= 65 => 'Building Momentum',
                $readiness >= 45 => 'Needs Structured Revision',
                default => 'Foundation Mode',
            },
            'breakdown' => [
                'practice' => round($practiceAccuracy, 1),
                'revision' => round($revisionScore, 1),
                'mock' => round($mockAverage, 1),
                'consistency' => round($consistency, 1),
                'coverage' => round($coverage, 1),
            ],
        ];

        ReadinessSnapshot::updateOrCreate(
            [
                'user_id' => $user->id,
                'exam_id' => $user->selected_exam_id,
            ],
            [
                'readiness_score' => $readiness,
                'breakdown' => $payload['breakdown'],
            ]
        );

        return $payload;
    }
}
