<?php

namespace App\Services;

use App\Models\User;

class DailyPlanService
{
    public function __construct(
        protected CoachRecommendationService $coachRecommendationService,
    ) {
    }

    public function forUser(User $user): array
    {
        return $this->buildPlan($user);
    }

    public function build(User $user): array
    {
        return $this->buildPlan($user);
    }

    public function getPlan(User $user): array
    {
        return $this->buildPlan($user);
    }

    public function todayPlan(User $user): array
    {
        return $this->buildPlan($user);
    }

    protected function buildPlan(User $user): array
    {
        try {
            $coach = $this->coachRecommendationService->build($user);

            return [
                'headline' => $coach['headline'] ?? 'Focused recovery practice',
                'summary' => $coach['summary'] ?? 'Weakness-based guided practice',
                'estimated_minutes' => (int) ($coach['estimated_minutes'] ?? 15),
                'target_mode' => $coach['target_mode'] ?? null,
                'target_subject_name' => $coach['target_subject_name'] ?? null,
                'target_topic_name' => $coach['target_topic_name'] ?? null,
            ];
        } catch (\Throwable) {
            return [
                'headline' => 'Focused recovery practice',
                'summary' => 'Weakness-based guided practice',
                'estimated_minutes' => 15,
            ];
        }
    }
}
