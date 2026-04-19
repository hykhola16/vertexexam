<?php

namespace App\Services;

use App\Models\PlanAccessRule;
use App\Models\User;
use App\Support\PlanType;
use Carbon\Carbon;

class PlanService
{
    public function syncUserPlan(User $user): string
    {
        if ($user->premium_ends_at && $user->premium_ends_at->isFuture()) {
            $user->forceFill(['plan_type' => PlanType::PREMIUM])->save();

            return PlanType::PREMIUM;
        }

        if ($user->trial_ends_at && $user->trial_ends_at->isPast()) {
            if ($user->plan_type !== PlanType::FREE) {
                $user->forceFill(['plan_type' => PlanType::FREE])->save();
            }

            return PlanType::FREE;
        }

        if ($user->plan_type === PlanType::TRIAL && ! $user->trial_ends_at) {
            $user->forceFill([
                'trial_started_at' => now(),
                'trial_ends_at' => now()->addDays(2),
            ])->save();
        }

        return $user->plan_type ?: PlanType::TRIAL;
    }

    public function ruleFor(User $user): PlanAccessRule
    {
        return PlanAccessRule::query()
            ->where('plan_type', $this->syncUserPlan($user))
            ->firstOrFail();
    }

    public function practiceUsage(User $user): array
    {
        $today = Carbon::today();
        $sessions = $user->practiceSessions()
            ->whereDate('created_at', $today)
            ->get();

        return [
            'today_questions' => $sessions->sum('question_count'),
            'subject_questions' => $sessions->groupBy('subject_id')->map->sum('question_count')->toArray(),
        ];
    }

    public function mockUsage(User $user): array
    {
        $now = Carbon::now();

        return [
            'today' => $user->mockAttempts()->whereDate('created_at', $now->toDateString())->count(),
            'week' => $user->mockAttempts()->whereBetween('created_at', [
                $now->copy()->startOfWeek(),
                $now->copy()->endOfWeek(),
            ])->count(),
        ];
    }

    public function guardPractice(User $user, ?int $subjectId, int $requestedCount, string $mode): array
    {
        $rule = $this->ruleFor($user);
        $usage = $this->practiceUsage($user);
        $plan = $this->syncUserPlan($user);

        if ($plan === PlanType::FREE) {
            $remaining = max(0, $rule->daily_random_practice_limit - $usage['today_questions']);

            return [
                'allowed' => $remaining > 0,
                'count' => min($remaining, $requestedCount, 10),
                'difficulty' => null,
                'message' => $remaining > 0 ? null : 'Daily free practice limit reached.',
            ];
        }

        if ($plan === PlanType::TRIAL) {
            $subjectUsage = $subjectId ? ($usage['subject_questions'][$subjectId] ?? 0) : 0;
            $remaining = max(0, $rule->daily_subject_practice_limit - $subjectUsage);

            return [
                'allowed' => $remaining > 0,
                'count' => min($remaining, $requestedCount, 25),
                'difficulty' => $rule->hard_only ? 'hard' : null,
                'message' => $remaining > 0 ? null : 'Trial practice cap reached for this subject.',
            ];
        }

        return [
            'allowed' => true,
            'count' => min($requestedCount, 60),
            'difficulty' => null,
            'message' => null,
        ];
    }

    public function guardMock(User $user): array
    {
        $rule = $this->ruleFor($user);
        $usage = $this->mockUsage($user);
        $plan = $this->syncUserPlan($user);

        if ($plan === PlanType::FREE) {
            $remaining = max(0, $rule->weekly_mock_limit - $usage['week']);

            return [
                'allowed' => $remaining > 0,
                'message' => $remaining > 0 ? null : 'Weekly mock limit reached for the free plan.',
            ];
        }

        if ($plan === PlanType::TRIAL) {
            $remaining = max(0, $rule->daily_mock_limit - $usage['today']);

            return [
                'allowed' => $remaining > 0,
                'message' => $remaining > 0 ? null : 'Daily mock limit reached for the trial plan.',
            ];
        }

        return [
            'allowed' => true,
            'message' => null,
        ];
    }
}
