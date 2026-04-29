<?php

namespace App\Services;

use App\Models\ReadinessSnapshot;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyPracticeSessionQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\User;

class ReadinessService
{
    public function calculate(User $user): array
    {
        $analytics = app(AnalyticsService::class)->overview($user);
        $revisionDue = $user->taxonomyRevisionItems()->where('status', 'due')->count();
        $revisionDone = $user->taxonomyRevisionItems()->where('status', 'mastered')->count();
        $recentAccuracy = (float) ($analytics['recent_accuracy'] ?? 0);
        $recentAccuracyAttempts = (int) ($analytics['recent_accuracy_attempts'] ?? 0);
        $recentMockAverage = (float) ($analytics['recent_mock_average'] ?? 0);
        $recentMockCount = (int) ($analytics['recent_mock_count'] ?? 0);
        $consistency = min(100, ((int) ($analytics['streak'] ?? 0)) * (100 / 30));
        $revisionScore = $this->revisionHealth($revisionDue, $revisionDone);
        $coverageData = $this->coverageSnapshot($user);
        $coverage = (float) $coverageData['score'];
        $distinctAttempted = (int) $coverageData['distinct_attempted'];
        $accuracyComponent = $this->stabilizeComponent($recentAccuracy, 45, $recentAccuracyAttempts, 60);
        $mockComponent = $this->stabilizeComponent($recentMockAverage, 50, $recentMockCount, 3);
        $computedReadiness =
            ($accuracyComponent * 0.30) +
            ($mockComponent * 0.30) +
            ($revisionScore * 0.20) +
            ($coverage * 0.10) +
            ($consistency * 0.10);
        $evidenceConfidence = min(
            1,
            (min(1, $recentAccuracyAttempts / 120) * 0.45) +
            (min(1, $recentMockCount / 4) * 0.35) +
            (min(1, $distinctAttempted / 180) * 0.20)
        );
        $baselineReadiness = 46.0;

        $readiness = round($baselineReadiness + (($computedReadiness - $baselineReadiness) * $evidenceConfidence), 1);
        $readiness = max(0, min(100, $readiness));

        $payload = [
            'score' => $readiness,
            'band' => match (true) {
                $readiness >= 80 => 'Exam Ready',
                $readiness >= 65 => 'Building Momentum',
                $readiness >= 45 => 'Needs Structured Revision',
                default => 'Foundation Mode',
            },
            'breakdown' => [
                'practice' => round($accuracyComponent, 1),
                'revision' => round($revisionScore, 1),
                'mock' => round($mockComponent, 1),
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

    protected function stabilizeComponent(float $actual, float $baseline, int $count, int $fullConfidenceCount): float
    {
        if ($count <= 0) {
            return $baseline;
        }

        $confidence = min(1, $count / max(1, $fullConfidenceCount));

        return round($baseline + (($actual - $baseline) * $confidence), 1);
    }

    protected function revisionHealth(int $dueCount, int $masteredCount): float
    {
        $total = $dueCount + $masteredCount;

        if ($total <= 0) {
            return 50.0;
        }

        $masteredRatio = $masteredCount / $total;
        $dueRatio = $dueCount / $total;
        $score = ($masteredRatio * 100) - ($dueRatio * 45) + 18;

        return round(max(0, min(100, $score)), 1);
    }

    protected function coverageSnapshot(User $user): array
    {
        $practiceQuestionIds = TaxonomyPracticeSessionQuestion::query()
            ->whereHas('session', fn ($query) => $query->where('user_id', $user->id))
            ->pluck('taxonomy_question_id');

        $mockQuestionIds = TaxonomyMockAttemptAnswer::query()
            ->whereHas('attempt', fn ($query) => $query->where('user_id', $user->id))
            ->pluck('taxonomy_question_id');

        $distinctAttempted = $practiceQuestionIds
            ->concat($mockQuestionIds)
            ->filter()
            ->unique()
            ->count();

        $activeQuestionCount = max(1, (int) TaxonomyQuestion::query()->where('is_active', true)->count());
        $rawCoverage = min(1, $distinctAttempted / $activeQuestionCount);
        $scaledCoverage = sqrt($rawCoverage) * 100;

        return [
            'distinct_attempted' => $distinctAttempted,
            'score' => round(max(0, min(100, $scaledCoverage)), 1),
        ];
    }
}
