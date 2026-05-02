<?php

namespace App\Services\Vini;

use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\CoachRecommendationService;
use App\Services\CoverageGapService;
use App\Services\RevisionService;

class ViniPersonalizedStudyService
{
    public function __construct(
        protected AnalyticsService $analyticsService,
        protected CoachRecommendationService $coachRecommendationService,
        protected CoverageGapService $coverageGapService,
        protected RevisionService $revisionService,
    ) {
    }

    public function answer(string $message, User $user, array $userContext = []): array
    {
        $text = mb_strtolower(trim($message), 'UTF-8');
        $scope = $this->resolveExamScope($user, $userContext);
        $overview = $this->resolveOverview($user);
        $subjects = collect($this->resolveSubjectPerformance($user));
        $mocksCount = (int) ($overview['recent_mock_count'] ?? 0);
        $attempted = (int) ($overview['attempted'] ?? 0);

        if ($attempted < 20 && $mocksCount < 2 && $subjects->isEmpty()) {
            return $this->response(
                'Abhi aapka enough data available nahi hai. 2-3 mock tests complete karke Vini AI se dobara puchhiye, main aapki weakness aur improvement plan accurately bata paungi.',
                'low'
            );
        }

        $weakest = $subjects
            ->filter(fn (array $subject) => (int) ($subject['attempts'] ?? 0) > 0)
            ->sortBy('accuracy')
            ->first();

        if ($this->containsAny($text, ['weak', 'weakness', 'weak subject', 'meri weakness'])) {
            $weakness = $this->resolveWeaknessPlan($user, $weakest);

            return $this->response($weakness, $weakest ? 'high' : 'low');
        }

        if ($this->containsAny($text, ['score', 'rank improve', 'improve', 'bdhau', 'badhega'])) {
            $revisionCount = count($this->resolveRevisionQueue($user));

            return $this->response(sprintf(
                "Score improve karne ke liye abhi 3 cheezein sabse important hain:\n- Weak subject: %s\n- Due revision items: %d\n- Recent mock average: %s%%\nPehle weak area par 20-25 questions, phir revision, phir ek timed mock rakhiye.",
                $weakest['name'] ?? 'N/A',
                $revisionCount,
                $overview['recent_mock_average'] ?? 0
            ), 'high');
        }

        if ($this->containsAny($text, ['kya padhna', 'focus karna', 'mock ke baad kya karu', 'galti kaha ho rhi', 'galti kahan ho rahi'])) {
            $coverageTopics = collect($this->resolveCoverageTopics($user))->take(3)->implode(', ');
            $recentTopic = collect($scope['recent_topics'] ?? [])->filter()->first();

            return $this->response(
                "Abhi best focus ".($recentTopic ?: ($weakest['name'] ?? 'weak areas'))." par hai. Suggested topics: ".($coverageTopics ?: ($recentTopic ?: 'recent weak areas')).". Mock ke baad galtiyon ko revise karke 15-20 targeted questions practice kijiye.",
                'medium'
            );
        }

        if ($this->containsAny($text, ['plan', 'aaj', 'today'])) {
            $plan = $this->resolveDailyPlan($user);

            return $this->response(sprintf(
                "Aaj ke liye suggested focus:\n- %s\n- %s\n- Estimated time: %d min\nIske baad short revision ya mock follow-up rakhiye.",
                $plan['headline'] ?? 'Focused recovery practice',
                $plan['summary'] ?? 'Weakness-based guided practice',
                $plan['estimated_minutes'] ?? 15
            ), 'high');
        }

        if ($this->containsAny($text, ['revision', 'revise'])) {
            $queue = collect($this->resolveRevisionQueue($user))->take(3);
            if ($queue->isEmpty()) {
                return $this->response('Abhi aapki revision queue light hai. Naye mistakes capture karne ke liye ek practice set ya mock dijiye.', 'medium');
            }

            $lines = $queue
                ->map(fn (array $item) => sprintf('%s (%s)', $item['topic'] ?? ($item['title'] ?? 'Topic'), $item['due_at'] ?? 'due'))
                ->implode("\n- ");

            return $this->response("Abhi revision priority ye hai:\n- ".$lines."\nPehle inhe clear kijiye, retention better hogi.", 'high');
        }

        $coverageTopics = collect($this->resolveCoverageTopics($user))->take(3)->implode(', ');

        return $this->response(
            "Aapke current data ke basis par best next step focused practice + revision hai. Suggested topics: ".($coverageTopics ?: 'weak areas').".",
            'medium'
        );
    }

    protected function resolveExamScope(User $user, array $userContext): array
    {
        $service = $this->resolveOptionalService(\App\Services\StudentExamScopeService::class);
        if ($service) {
            foreach (['forUser', 'getScope', 'scopeForUser', 'resolve'] as $method) {
                if (method_exists($service, $method)) {
                    try {
                        $result = $service->{$method}($user);
                        if (is_array($result)) {
                            return $result + $userContext;
                        }
                    } catch (\Throwable) {
                    }
                }
            }
        }

        return $userContext;
    }

    protected function resolveOverview(User $user): array
    {
        try {
            return $this->analyticsService->overview($user);
        } catch (\Throwable) {
            return [];
        }
    }

    protected function resolveSubjectPerformance(User $user): array
    {
        try {
            return $this->analyticsService->subjectPerformance($user);
        } catch (\Throwable) {
            return [];
        }
    }

    protected function resolveWeaknessPlan(User $user, ?array $weakest): string
    {
        $service = $this->resolveOptionalService(\App\Services\WeaknessRecoveryService::class);
        if ($service) {
            foreach (['forUser', 'buildPlan', 'getPlan', 'recommend'] as $method) {
                if (method_exists($service, $method)) {
                    try {
                        $result = $service->{$method}($user);
                        if (is_array($result)) {
                            $headline = $result['headline'] ?? ($result['subject'] ?? null);
                            $summary = $result['summary'] ?? ($result['message'] ?? null);

                            if ($headline || $summary) {
                                return trim(($headline ? "Aapki abhi sabse weak area {$headline} lag rahi hai.\n" : '').($summary ?? 'Short recovery practice rakhiye.'));
                            }
                        }
                    } catch (\Throwable) {
                    }
                }
            }
        }

        if (! $weakest) {
            return 'Abhi aapka enough performance data available nahi hai. 2-3 mock tests complete karenge to main aapki weakness accurately bata paungi.';
        }

        return sprintf(
            "Aapki abhi sabse weak subject %s lag rahi hai.\nAccuracy: %s%%\nAttempts: %d\nIs subject par short daily recovery practice rakhiye.",
            $weakest['name'] ?? 'N/A',
            $weakest['accuracy'] ?? 0,
            $weakest['attempts'] ?? 0
        );
    }

    protected function resolveDailyPlan(User $user): array
    {
        $service = $this->resolveOptionalService(\App\Services\DailyPlanService::class);
        if ($service) {
            foreach (['forUser', 'build', 'getPlan', 'todayPlan'] as $method) {
                if (method_exists($service, $method)) {
                    try {
                        $result = $service->{$method}($user);
                        if (is_array($result)) {
                            return [
                                'headline' => $result['headline'] ?? ($result['title'] ?? 'Focused recovery practice'),
                                'summary' => $result['summary'] ?? ($result['message'] ?? 'Weakness-based guided practice'),
                                'estimated_minutes' => (int) ($result['estimated_minutes'] ?? ($result['duration_minutes'] ?? 15)),
                            ];
                        }
                    } catch (\Throwable) {
                    }
                }
            }
        }

        try {
            $coach = $this->coachRecommendationService->build($user);

            return [
                'headline' => $coach['headline'] ?? 'Focused recovery practice',
                'summary' => $coach['summary'] ?? 'Weakness-based guided practice',
                'estimated_minutes' => (int) ($coach['estimated_minutes'] ?? 15),
            ];
        } catch (\Throwable) {
            return [
                'headline' => 'Focused recovery practice',
                'summary' => 'Weakness-based guided practice',
                'estimated_minutes' => 15,
            ];
        }
    }

    protected function resolveRevisionQueue(User $user): array
    {
        $engineService = $this->resolveOptionalService(\App\Services\RevisionEngineService::class);
        if ($engineService) {
            foreach (['queue', 'forUser', 'buildQueue', 'getQueue'] as $method) {
                if (method_exists($engineService, $method)) {
                    try {
                        $result = $engineService->{$method}($user);
                        if (is_iterable($result)) {
                            return collect($result)->map(fn ($item) => (array) $item)->values()->all();
                        }
                    } catch (\Throwable) {
                    }
                }
            }
        }

        try {
            return array_map(fn ($item) => (array) $item, $this->revisionService->queue($user));
        } catch (\Throwable) {
            return [];
        }
    }

    protected function resolveCoverageTopics(User $user): array
    {
        try {
            $coverage = $this->coverageGapService->getCoverageGap($user);

            return collect($coverage['top_topics'] ?? [])
                ->pluck('topic_name')
                ->filter()
                ->values()
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    protected function resolveOptionalService(string $class): ?object
    {
        if (! class_exists($class) || ! app()->bound($class)) {
            return null;
        }

        try {
            return app($class);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($text, $needle)) {
                return true;
            }
        }

        return false;
    }

    protected function response(string $message, string $confidence): array
    {
        return [
            'success' => true,
            'message' => trim($message).' – Vini Ma’am 😊',
            'type' => 'final',
            'credits_used' => 0,
            'meta' => [
                'confidence' => $confidence,
                'answer_basis' => 'personalized',
                'sources' => [],
                'needs_review' => false,
                'grounding_used' => false,
                'cache_hit' => false,
            ],
        ];
    }
}
