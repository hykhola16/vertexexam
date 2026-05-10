<?php

namespace App\Services;

use App\Models\User;

class StudentExamScopeService
{
    public function __construct(
        protected ExamCatalogBridgeService $examCatalogBridge,
        protected AnalyticsService $analyticsService,
        protected CoachRecommendationService $coachRecommendationService,
    ) {
    }

    public function forUser(User $user): array
    {
        return $this->buildScope($user);
    }

    public function getScope(User $user): array
    {
        return $this->buildScope($user);
    }

    public function scopeForUser(User $user): array
    {
        return $this->buildScope($user);
    }

    public function resolve(User $user): array
    {
        return $this->buildScope($user);
    }

    protected function buildScope(User $user): array
    {
        $examName = $this->examCatalogBridge->resolveDisplayName($user->selected_exam_id);

        try {
            $overview = $this->analyticsService->overview($user);
            $subjectPerformance = collect($this->analyticsService->subjectPerformance($user));
            $coach = $this->coachRecommendationService->build($user);

            return [
                'exam_id' => $user->selected_exam_id,
                'exam_name' => $examName,
                'target_exam' => $examName,
                'weak_subjects' => $subjectPerformance
                    ->filter(fn (array $subject) => (int) ($subject['attempts'] ?? 0) > 0)
                    ->sortBy('accuracy')
                    ->take(3)
                    ->pluck('name')
                    ->filter()
                    ->values()
                    ->all(),
                'recent_topics' => array_values(array_filter([
                    $coach['target_topic_name'] ?? null,
                ])),
                'language_preference' => $user->preferred_language,
                'overview' => $overview,
            ];
        } catch (\Throwable) {
            return [
                'exam_id' => $user->selected_exam_id,
                'exam_name' => $examName,
                'target_exam' => $examName,
                'weak_subjects' => [],
                'recent_topics' => [],
                'language_preference' => $user->preferred_language,
            ];
        }
    }
}
