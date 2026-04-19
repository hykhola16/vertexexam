<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\MarketingAsset;
use App\Models\MockTest;
use App\Models\PricingPlan;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Str;

class StudentDashboardService
{
    public function bootstrap(User $user): array
    {
        $planService = app(PlanService::class);
        $analyticsService = app(AnalyticsService::class);
        $readinessService = app(ReadinessService::class);
        $recommendationService = app(RecommendationService::class);
        $revisionService = app(RevisionService::class);

        $plan = $planService->syncUserPlan($user);
        $rule = $planService->ruleFor($user);
        $overview = $analyticsService->overview($user);
        $readiness = $readinessService->calculate($user);
        $subjects = $analyticsService->subjectPerformance($user);
        $recommendation = $recommendationService->nextStep($user);
        $target = $recommendationService->todayTarget($user);
        $trends = $analyticsService->trends($user);
        $mocks = MockTest::query()
            ->with('exam')
            ->when($user->selected_exam_id, fn ($query) => $query->where('exam_id', $user->selected_exam_id))
            ->latest()
            ->take(6)
            ->get()
            ->map(fn ($mock) => [
                'id' => $mock->id,
                'title' => $mock->title,
                'exam' => $mock->exam?->name,
                'duration' => $mock->duration_minutes,
                'question_count' => $mock->question_count,
                'difficulty' => ucfirst($mock->difficulty),
                'category' => ucfirst($mock->category),
                'labels' => $mock->labels ?? [],
            ]);

        $plans = PricingPlan::query()
            ->where('is_active', true)
            ->take(4)
            ->get()
            ->map(fn ($plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'price' => $plan->price,
                'discount_price' => $plan->discount_price,
                'duration_days' => $plan->duration_days,
                'features' => $plan->features ?? [],
            ]);

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'state' => $user->state,
                'district' => $user->district,
                'avatar_url' => $this->assetUrl($user->avatar_url),
                'plan_type' => $plan,
                'selected_exam' => $user->exam?->name,
                'referral_code' => $user->referral_code,
                'preferred_language' => $user->preferred_language,
                'target_exam_date' => optional($user->target_exam_date)->toDateString(),
                'premium_ends_at' => optional($user->premium_ends_at)->toDateString(),
                'trial_ends_at' => optional($user->trial_ends_at)->toDateString(),
            ],
            'plan_rule' => $rule,
            'catalog' => [
                'exam_id' => $user->selected_exam_id,
                'exams' => Exam::query()
                    ->where('status', 'active')
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn ($exam) => [
                        'id' => $exam->id,
                        'name' => $exam->name,
                    ]),
                'subjects' => $user->exam?->subjects()
                    ->with('topics')
                    ->orderBy('sort_order')
                    ->get()
                    ->map(fn ($subject) => [
                        'id' => $subject->id,
                        'name' => $subject->name,
                        'icon' => $subject->icon,
                        'topics' => $subject->topics->map(fn ($topic) => [
                            'id' => $topic->id,
                            'name' => $topic->name,
                        ]),
                    ]) ?? [],
                'question_bank_count' => Question::query()
                    ->when($user->selected_exam_id, fn ($query) => $query->where('exam_id', $user->selected_exam_id))
                    ->count(),
            ],
            'today_target' => $target,
            'overview' => $overview,
            'readiness' => $readiness,
            'recommendation' => $recommendation,
            'subjects' => $subjects,
            'trends' => $trends,
            'revision_queue' => $revisionService->queue($user),
            'ongoing_session' => $user->practiceSessions()->where('status', 'in_progress')->latest()->first(),
            'latest_mock_attempt' => $user->mockAttempts()->latest()->first(),
            'notifications' => $user->notificationsFeed()->latest()->take(5)->get(['id', 'title', 'body', 'type', 'action_url']),
            'mock_library' => $mocks,
            'milestones' => $analyticsService->milestones($user),
            'campaigns' => MarketingAsset::query()->where('is_active', true)->take(4)->get(),
            'pricing' => $plans,
            'referral' => [
                'invited' => $user->referrals()->count(),
                'converted' => $user->referrals()->whereNotNull('premium_converted_at')->count(),
                'coins' => $user->walletTransactions()->sum('coins'),
                'premium_days_earned' => $user->referrals()->with('rewards')->get()->flatMap->rewards->where('reward_type', 'premium_days')->sum('value'),
            ],
        ];
    }

    protected function assetUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        $baseUrl = request()?->getSchemeAndHttpHost() ?: rtrim((string) config('app.url'), '/');

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }
}
