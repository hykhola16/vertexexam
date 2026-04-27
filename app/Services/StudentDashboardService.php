<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\MarketingAsset;
use App\Models\MockAttempt;
use App\Models\MockTest;
use App\Models\PaymentTransaction;
use App\Models\PricingPlan;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class StudentDashboardService
{
    public function bootstrap(User $user): array
    {
        $planService = app(PlanService::class);
        $analyticsService = app(AnalyticsService::class);
        $readinessService = app(ReadinessService::class);
        $recommendationService = app(RecommendationService::class);
        $coachRecommendationService = app(CoachRecommendationService::class);
        $revisionService = app(RevisionService::class);
        $platformSettings = app(PlatformSettingsService::class);

        $plan = $planService->syncUserPlan($user);
        $rule = $planService->ruleFor($user);
        $freeModeExperience = app(FreeModeExperienceService::class)->payload($user, $plan);
        $overview = $analyticsService->overview($user);
        $readiness = $readinessService->calculate($user);
        $subjectPerformance = collect($analyticsService->subjectPerformance($user));
        $trends = $analyticsService->trends($user);
        $revisionQueue = collect($revisionService->queue($user));
        $ongoingSession = $user->practiceSessions()->where('status', 'in_progress')->latest()->first();
        $coach = $coachRecommendationService->build($user, [
            'plan' => $plan,
            'rule' => $rule,
            'overview' => $overview,
            'readiness' => $readiness,
            'subject_performance' => $subjectPerformance,
            'revision_queue' => $revisionQueue,
            'trends' => $trends,
            'ongoing_session' => $ongoingSession,
        ]);
        $recommendation = $coach['enabled']
            ? $recommendationService->fromCoach($user, $coach)
            : $recommendationService->nextStep($user);
        $target = $coach['enabled']
            ? $recommendationService->todayTargetFromCoach($coach, $overview)
            : $recommendationService->todayTarget($user);

        $exams = Exam::query()
            ->where('status', 'active')
            ->withCount(['subjects', 'questions'])
            ->orderBy('name')
            ->get();

        $selectedExam = $user->selected_exam_id
            ? Exam::query()
                ->with([
                    'subjects' => fn ($query) => $query
                        ->withCount(['topics', 'questions'])
                        ->with([
                            'topics' => fn ($topicQuery) => $topicQuery
                                ->where('is_active', true)
                                ->withCount('questions')
                                ->orderBy('display_order')
                                ->orderBy('name'),
                        ])
                        ->orderBy('sort_order')
                        ->orderBy('name'),
                ])
                ->find($user->selected_exam_id)
            : null;

        $catalogSubjects = collect($selectedExam?->subjects ?? [])
            ->map(fn ($subject) => [
                'id' => $subject->id,
                'name' => $subject->name,
                'icon' => $subject->icon,
                'topics_count' => (int) ($subject->topics_count ?? 0),
                'questions_count' => (int) ($subject->questions_count ?? 0),
                'topics' => collect($subject->topics)->map(fn ($topic) => [
                    'id' => $topic->id,
                    'name' => $topic->name,
                    'questions_count' => (int) ($topic->questions_count ?? 0),
                ])->values()->all(),
            ])
            ->values();

        $diagnosticState = $this->buildDiagnosticState($user, $catalogSubjects);
        $mockLibrary = $this->buildMockLibrary($user, $catalogSubjects);
        $mockAttemptHistory = $this->buildMockAttemptHistory($user);
        $campaigns = $this->buildCampaigns();
        $coinBalance = (int) ($user->aiCoinBalance?->balance ?? $user->walletTransactions()->sum('coins'));
        $latestTransaction = PaymentTransaction::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        $plans = PricingPlan::query()
            ->where('is_active', true)
            ->take(4)
            ->get()
            ->map(fn ($planItem) => [
                'id' => $planItem->id,
                'name' => $planItem->name,
                'price' => $planItem->price,
                'discount_price' => $planItem->discount_price,
                'billing_cycle' => $planItem->billing_cycle,
                'billing_cycle_label' => $planItem->billingCycleLabel(),
                'duration_days' => $planItem->duration_days,
                'duration_label' => $planItem->durationLabel(),
                'features' => $planItem->features ?? [],
                'website_upgrade_url' => route('billing.plans'),
            ])
            ->values();

        $referral = [
            'invited' => $user->referrals()->count(),
            'converted' => $user->referrals()->whereNotNull('premium_converted_at')->count(),
            'coins' => $coinBalance,
            'premium_days_earned' => $user->referrals()->with('rewards')->get()->flatMap->rewards->where('reward_type', 'premium_days')->sum('value'),
        ];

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
                'selected_exam' => $selectedExam?->name,
                'referral_code' => $user->referral_code,
                'preferred_language' => $user->preferred_language,
                'target_exam_date' => optional($user->target_exam_date)->toDateString(),
                'premium_ends_at' => optional($user->premium_ends_at)->toDateString(),
                'trial_ends_at' => optional($user->trial_ends_at)->toDateString(),
            ],
            'plan_rule' => $rule,
            'catalog' => [
                'exam_id' => $user->selected_exam_id,
                'exams' => $exams->map(fn ($exam) => [
                    'id' => $exam->id,
                    'name' => $exam->name,
                    'subjects_count' => (int) ($exam->subjects_count ?? 0),
                    'questions_count' => (int) ($exam->questions_count ?? 0),
                ])->values(),
                'subjects' => $catalogSubjects,
                'question_bank_count' => Question::query()
                    ->when($user->selected_exam_id, fn ($query) => $query->where('exam_id', $user->selected_exam_id))
                    ->count(),
            ],
            'today_target' => $target,
            'overview' => $overview,
            'readiness' => $readiness,
            'coach' => $coach,
            'recommendation' => $recommendation,
            'subjects' => $subjectPerformance->values()->all(),
            'trends' => $trends,
            'revision_queue' => $revisionQueue->values()->all(),
            'ongoing_session' => $ongoingSession,
            'latest_mock_attempt' => $user->mockAttempts()->latest()->first(),
            'mock_attempt_history' => $mockAttemptHistory->values()->all(),
            'notifications' => $user->notificationsFeed()->latest()->take(5)->get(['id', 'title', 'body', 'type', 'action_url']),
            'mock_library' => $mockLibrary->values()->all(),
            'milestones' => $analyticsService->milestones($user),
            'campaigns' => $campaigns->values()->all(),
            'pricing' => $plans,
            'wallet' => [
                'coins_balance' => $coinBalance,
                'last_transaction_status' => $latestTransaction?->status,
                'last_transaction_type' => $latestTransaction?->type,
            ],
            'upgrade' => [
                'manage_url' => route('billing.plans'),
                'cta_label' => $plan === 'premium' ? 'Manage Plan' : 'Upgrade Account',
            ],
            'referral' => $referral,
            'platform' => [
                'branding' => $platformSettings->publicBranding(),
            ],
            'ui' => [
                'home' => [
                    'banners' => $this->buildHomeBanners($user, $campaigns, $recommendation, $mockLibrary, $selectedExam, $catalogSubjects, $referral, $diagnosticState),
                    'exam_categories' => $this->buildExamCategories($exams, $user->selected_exam_id),
                ],
                'mentor' => $this->buildMentorUi($catalogSubjects, $subjectPerformance, $recommendation, $revisionQueue, $user, $diagnosticState),
                'mock_center' => $this->buildMockCenterUi($user, $catalogSubjects, $mockLibrary, $mockAttemptHistory, $diagnosticState),
                'trial_experience' => $this->buildTrialExperienceUi($user, $diagnosticState),
                'free_mode_experience' => $freeModeExperience,
            ],
        ];
    }

    protected function buildMockLibrary(User $user, Collection $catalogSubjects): Collection
    {
        $subjectNameMap = $catalogSubjects->pluck('name', 'id');
        $activeAttempts = MockAttempt::query()
            ->with('mockTest')
            ->where('user_id', $user->id)
            ->whereIn('status', ['in_progress', 'paused'])
            ->get()
            ->filter(fn (MockAttempt $attempt) => $attempt->time_remaining_seconds > 0)
            ->keyBy('mock_test_id');
        $completedAttempts = MockAttempt::query()
            ->with('mockTest')
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->latest('id')
            ->get()
            ->unique('mock_test_id')
            ->keyBy('mock_test_id');

        return MockTest::query()
            ->with('exam')
            ->where('status', 'active')
            ->when($user->selected_exam_id, fn ($query) => $query->where('exam_id', $user->selected_exam_id))
            ->orderByRaw("CASE WHEN category = 'full' THEN 0 ELSE 1 END")
            ->latest('updated_at')
            ->take(120)
            ->get()
            ->map(function (MockTest $mock) use ($subjectNameMap, $activeAttempts, $completedAttempts) {
                $meta = $mock->meta ?? [];
                $subjectId = (int) ($meta['subject_id'] ?? 0);
                $topicId = (int) ($meta['topic_id'] ?? 0);
                $generatedType = (string) ($meta['generated_type'] ?? '');
                $labels = collect($mock->labels ?? [])->filter()->values()->all();
                $activeAttempt = $activeAttempts->get($mock->id);
                $completedAttempt = $completedAttempts->get($mock->id);
                $isPyq = collect($labels)->contains(fn ($label) => Str::contains(Str::lower((string) $label), 'pyq'))
                    || Str::contains(Str::lower($mock->title), 'pyq')
                    || Str::contains(Str::lower((string) ($meta['description'] ?? '')), 'pyq');
                $actionType = $activeAttempt ? 'resume_mock' : ($completedAttempt ? 'submitted_mock' : 'mock');

                return [
                    'id' => $mock->id,
                    'title' => $mock->title,
                    'exam' => $mock->exam?->name,
                    'duration' => (int) $mock->duration_minutes,
                    'question_count' => (int) $mock->question_count,
                    'difficulty' => ucfirst((string) $mock->difficulty),
                    'difficulty_raw' => (string) $mock->difficulty,
                    'category' => (string) $mock->category,
                    'category_label' => ucfirst((string) $mock->category),
                    'labels' => $labels,
                    'subject_id' => $subjectId ?: null,
                    'topic_id' => $topicId ?: null,
                    'subject_name' => $subjectId ? $subjectNameMap->get($subjectId) : null,
                    'generated_type' => $generatedType ?: null,
                    'is_pyq' => $isPyq,
                    'instruction_snapshot' => [
                        'question_count' => (int) $mock->question_count,
                        'options_per_question' => (int) ($meta['options_per_question'] ?? 5),
                        'duration_minutes' => (int) $mock->duration_minutes,
                        'mark_per_question' => (float) ($meta['mark_per_question'] ?? 4),
                        'negative_mark' => (float) ($meta['negative_mark'] ?? 1),
                    ],
                    'meta' => sprintf('%d Qs | %d mins', (int) $mock->question_count, (int) $mock->duration_minutes),
                    'action_type' => $actionType,
                    'cta_label' => $activeAttempt ? 'Resume Test' : ($completedAttempt ? 'Reattempt' : 'Start Test'),
                    'attempt_status' => $activeAttempt?->status ?? $completedAttempt?->status,
                    'payload' => [
                        'mock_id' => $mock->id,
                        'attempt_id' => $activeAttempt?->id,
                        'submitted_attempt_id' => $completedAttempt?->id,
                    ],
                ];
            })
            ->values();
    }

    protected function buildMockAttemptHistory(User $user): Collection
    {
        $attempts = $user->mockAttempts()
            ->with('mockTest')
            ->when($user->selected_exam_id, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('exam_id', $user->selected_exam_id)))
            ->latest('id')
            ->take(6)
            ->get()
            ->values();

        return $attempts->map(function (MockAttempt $attempt, int $index) use ($attempts) {
            $previousScore = (float) ($attempts->get($index + 1)?->score ?? $attempt->score);
            $currentScore = (float) $attempt->score;
            $trend = $currentScore > $previousScore ? 'Improving' : ($currentScore < $previousScore ? 'Needs Work' : 'Stable');

            return [
                'id' => $attempt->id,
                'title' => $attempt->mockTest?->title ?: 'Mock Attempt',
                'date' => optional($attempt->submitted_at ?? $attempt->created_at)->format('d M Y'),
                'score' => rtrim(rtrim(number_format($currentScore, 1), '0'), '.').'%',
                'trend' => $trend,
                'accuracy' => (float) $attempt->accuracy,
                'action_type' => $attempt->mockTest ? 'submitted_mock' : 'none',
                'cta_label' => $attempt->mockTest ? 'Reattempt' : null,
                'attempt_status' => $attempt->status,
                'payload' => $attempt->mockTest ? [
                    'mock_id' => $attempt->mockTest->id,
                    'submitted_attempt_id' => $attempt->id,
                ] : null,
            ];
        })->values();
    }

    protected function buildCampaigns(): Collection
    {
        return MarketingAsset::query()
            ->where('is_active', true)
            ->latest('id')
            ->take(4)
            ->get()
            ->map(function (MarketingAsset $asset) {
                $payload = $asset->payload ?? [];
                if (! empty($payload['image_url'])) {
                    $payload['image_url'] = $this->assetUrl($payload['image_url']);
                }

                return [
                    'id' => $asset->id,
                    'asset_type' => $asset->asset_type,
                    'title' => $asset->title,
                    'subtitle' => $asset->subtitle,
                    'payload' => $payload,
                ];
            })
            ->values();
    }

    protected function buildHomeBanners(User $user, Collection $campaigns, array $recommendation, Collection $mockLibrary, ?Exam $selectedExam, Collection $catalogSubjects, array $referral, array $diagnosticState = []): array
    {
        if (($diagnosticState['mentor_locked'] ?? false) && ! empty($diagnosticState['card'])) {
            $diagnosticCard = $diagnosticState['card'];

            return [[
                'id' => 'diagnostic-banner',
                'eyebrow' => 'Trial setup',
                'title' => $diagnosticCard['title'],
                'subtitle' => 'Complete this 40-minute baseline test to unlock Mentor guidance and your first weak-topic action plan.',
                'cta' => $diagnosticCard['cta_label'] ?? 'Start Diagnostic',
                'tone' => 'orange',
                'image_url' => null,
                'action_type' => $diagnosticCard['action_type'] ?? 'mock',
                'payload' => $diagnosticCard['payload'] ?? [],
            ]];
        }

        $banners = $campaigns
            ->where('asset_type', 'banner')
            ->take(4)
            ->map(function (array $campaign, int $index) {
                $payload = $campaign['payload'] ?? [];

                return [
                    'id' => 'campaign-'.$campaign['id'],
                    'eyebrow' => $payload['eyebrow'] ?? strtoupper($campaign['asset_type']),
                    'title' => $campaign['title'],
                    'subtitle' => $campaign['subtitle'] ?: ($payload['copy'] ?? 'Stay in sync with the latest campaign updates.'),
                    'cta' => $payload['cta'] ?? 'Explore',
                    'tone' => $payload['tone'] ?? ['blue', 'orange', 'violet', 'green'][$index % 4],
                    'image_url' => $payload['image_url'] ?? null,
                    'action_type' => $payload['action_type'] ?? 'mock_center',
                    'payload' => $payload['action_payload'] ?? [],
                ];
            })
            ->values();

        if ($banners->isNotEmpty()) {
            return $banners->all();
        }

        $firstMock = $mockLibrary
            ->reject(fn (array $item) => ($item['generated_type'] ?? null) === 'diagnostic')
            ->first() ?: $mockLibrary->first();
        $subjectCount = $catalogSubjects->count();

        return collect([
            $firstMock ? [
                'id' => 'mock-banner',
                'eyebrow' => 'Live from your library',
                'title' => $firstMock['title'],
                'subtitle' => $firstMock['meta'].' with '.$firstMock['difficulty'].' difficulty.',
                'cta' => 'Start Mock',
                'tone' => 'blue',
                'image_url' => null,
                'action_type' => 'mock',
                'payload' => $firstMock['payload'],
            ] : null,
            [
                'id' => 'recommendation-banner',
                'eyebrow' => 'AI target',
                'title' => $recommendation['title'] ?? 'Focused practice ready',
                'subtitle' => $recommendation['reason'] ?? 'Follow the next guided study action.',
                'cta' => 'Improve Now',
                'tone' => 'orange',
                'image_url' => null,
                'action_type' => $recommendation['action_type'] ?? 'practice',
                'payload' => $recommendation['payload'] ?? [],
            ],
            [
                'id' => 'exam-banner',
                'eyebrow' => 'Active exam',
                'title' => $selectedExam?->name ?: 'Choose your exam',
                'subtitle' => $subjectCount > 0 ? $subjectCount.' subjects mapped and ready for study.' : 'Add exam coverage from the admin panel.',
                'cta' => 'Explore',
                'tone' => 'violet',
                'image_url' => null,
                'action_type' => 'mock_center',
                'payload' => [],
            ],
            [
                'id' => 'referral-banner',
                'eyebrow' => 'Refer and earn',
                'title' => 'Invite your study circle',
                'subtitle' => 'Earn '.$referral['coins'].' coins so far and keep growing your rewards.',
                'cta' => 'Invite Now',
                'tone' => 'green',
                'image_url' => null,
                'action_type' => 'profile',
                'payload' => [],
            ],
        ])->filter()->values()->take(4)->all();
    }

    protected function buildExamCategories(Collection $exams, ?int $selectedExamId): array
    {
        return $exams
            ->take(4)
            ->map(function (Exam $exam) use ($selectedExamId) {
                $active = (int) ($exam->questions_count ?? 0) > 0 && (int) ($exam->subjects_count ?? 0) > 0;

                return [
                    'id' => $exam->id,
                    'title' => $exam->name,
                    'status' => $active ? ((int) $selectedExamId === (int) $exam->id ? 'Current Exam' : 'Active') : 'Coming Soon',
                    'active' => $active,
                    'subject_count' => (int) ($exam->subjects_count ?? 0),
                    'question_count' => (int) ($exam->questions_count ?? 0),
                    'action_type' => $active ? 'mock_center' : 'none',
                    'payload' => ['exam_id' => $exam->id],
                ];
            })
            ->values()
            ->all();
    }

    protected function buildMentorUi(Collection $catalogSubjects, Collection $subjectPerformance, array $recommendation, Collection $revisionQueue, User $user, array $diagnosticState = []): array
    {
        if ($user->topicGlobalWeaknesses()->doesntExist() && $user->mockAttempts()->where('status', 'submitted')->exists()) {
            app(WeaknessMaintenanceService::class)->rebuildForUser($user->fresh());
        } elseif (
            $user->topicGlobalWeaknesses()->whereNotNull('last_practice_date')->doesntExist()
            && ($user->topicPerformances()->exists() || $user->practiceSessions()->where('status', 'completed')->exists())
        ) {
            app(CoverageGapService::class)->syncUserTopicActivity($user->fresh());
        }

        $toneCycle = ['blue', 'orange', 'green', 'violet'];
        $coverageGapService = app(CoverageGapService::class);
        $mentorPracticeService = app(MentorPracticeService::class);
        $weakest = $subjectPerformance->sortBy('accuracy')->first();
        $heroRecommendation = $mentorPracticeService->weakestTopicRecommendation($user);
        $heroTopicRow = $heroRecommendation['topic'];
        $heroSubject = $catalogSubjects->firstWhere('id', (int) ($heroTopicRow?->topic?->subject_id ?? data_get($recommendation, 'payload.subject_id')))
            ?: ($weakest ? $catalogSubjects->firstWhere('id', (int) $weakest['id']) : null)
            ?: $catalogSubjects->first();
        $heroPayload = $heroRecommendation['payload'];
        $heroQuestionCount = (int) ($heroPayload['question_count'] ?? 4);

        $coverageGap = $coverageGapService->getCoverageGap($user);
        $coveragePayload = $coverageGapService->buildPracticePayload($user, $coverageGap);
        $coverageTopTopics = collect($coverageGap['top_topics'] ?? []);
        $coverageTodayPack = collect($coverageGap['today_pack'] ?? []);
        $discoveryLane = $coverageGapService->getDiscoveryLane($user);
        $discoveryPayload = $coverageGapService->buildDiscoveryPayload($user, $discoveryLane);
        $discoveryTopTopics = collect($discoveryLane['top_topics'] ?? []);
        $discoveryTodayPack = collect($discoveryLane['today_pack'] ?? []);
        $trialUnlocked = $user->plan_type === 'trial' && ($diagnosticState['completed'] ?? false);
        $improvementSet = $trialUnlocked
            ? $mentorPracticeService->trialWeakTopicSet($user)
            : $mentorPracticeService->fullImprovementSet($user);

        $subjectCards = $catalogSubjects
            ->take(10)
            ->values()
            ->map(function (array $subject, int $index) use ($subjectPerformance, $toneCycle, $user, $coverageGapService, $mentorPracticeService, $trialUnlocked) {
                $stats = $subjectPerformance->firstWhere('id', $subject['id']);
                $accuracy = (float) ($stats['accuracy'] ?? 0);
                $attempts = (int) ($stats['attempts'] ?? 0);
                $avgTime = (float) ($stats['avg_time'] ?? 0);
                $studyHours = round(($attempts * $avgTime) / 3600, 1);
                $subjectHero = $mentorPracticeService->weakestTopicRecommendation($user, (int) $subject['id']);
                $questionCount = (int) data_get($subjectHero, 'payload.question_count', 4);
                $subjectCoverage = $coverageGapService->getCoverageGap($user, (int) $subject['id']);
                $subjectCoveragePayload = $coverageGapService->buildPracticePayload($user, $subjectCoverage, (int) $subject['id']);
                $subjectTopTopics = collect($subjectCoverage['top_topics'] ?? []);
                $subjectDiscovery = $coverageGapService->getDiscoveryLane($user, (int) $subject['id']);
                $subjectDiscoveryPayload = $coverageGapService->buildDiscoveryPayload($user, $subjectDiscovery, (int) $subject['id']);
                $subjectDiscoveryTopTopics = collect($subjectDiscovery['top_topics'] ?? []);
                $subjectImprovement = $trialUnlocked
                    ? $mentorPracticeService->trialWeakTopicSet($user, 10, (int) $subject['id'])
                    : $mentorPracticeService->fullImprovementSet($user, (int) $subject['id']);

                return [
                    'title' => $subject['name'],
                    'improvement' => max(1, (int) ceil(max(10, 100 - $accuracy) / 20)),
                    'tone' => $toneCycle[$index % count($toneCycle)],
                    'subject_id' => $subject['id'],
                    'subject_name' => $subject['name'],
                    'topic_name' => $subjectHero['label'] ?? 'Focused practice',
                    'readiness' => (int) round(max(25, min(98, $accuracy > 0 ? $accuracy : 48))),
                    'readinessMeta' => $questionCount.' Questions | Focused weakest topic',
                    'trendLabel' => $stats['mastery'] ?? 'Recovering',
                    'studyTime' => ($studyHours > 0 ? rtrim(rtrim(number_format($studyHours, 1), '0'), '.') : '0').' hrs',
                    'heroMeta' => $subjectHero['meta'] ?? ($questionCount.' Questions | Weakest topic focus'),
                    'discoverySystem' => $this->discoveryLaneNote($subjectDiscovery, $subject['name']),
                    'coverageSystem' => $this->coverageGapNote($subjectCoverage, $subject['name']),
                    'fullMeta' => $subjectImprovement['meta'] ?? ($trialUnlocked ? '10 Questions | Weak topic recovery' : '10 Questions | 4 coverage + 6 weak topics'),
                    'hero_payload' => $subjectHero['payload'],
                    'discovery_payload' => $subjectDiscoveryPayload,
                    'discovery_label' => $this->discoveryLaneLabel($subjectDiscoveryTopTopics),
                    'discovery_meta' => $this->discoveryLaneMeta($subjectDiscoveryPayload, $subjectDiscoveryTopTopics),
                    'coverage_payload' => $subjectCoveragePayload,
                    'coverage_label' => $this->coverageGapLabel($subjectTopTopics),
                    'coverage_meta' => $this->coverageGapMeta($subjectCoveragePayload, $subjectTopTopics),
                    'improvement_payload' => $subjectImprovement['payload'],
                ];
            })
            ->all();

        return [
            'hero' => [
                'eyebrow' => 'Recommended for you',
                'title' => 'AI Recommended',
                'copy' => 'Based on your recent performance',
                'subject' => $heroSubject['name'] ?? 'General Practice',
                'topic' => $heroTopicRow?->topic?->name ?? 'Weakest Topic',
                'tag' => $heroTopicRow ? 'Weakest Topic' : 'Next Best Step',
                'meta' => $heroRecommendation['meta'] ?? ($heroQuestionCount.' Questions | Weakest topic focus'),
                'progress' => max(22, min(92, (int) round(($heroTopicRow?->final_rank ?? $recommendation['payload']['count'] ?? data_get($weakest, 'accuracy', 56))))),
                'reason' => $heroTopicRow
                    ? 'This topic is your highest-priority weak area based on the final global index.'
                    : ($recommendation['reason'] ?? 'A guided practice burst will sharpen your score faster.'),
                'payload' => $heroPayload,
            ],
            'mini_cards' => [
                [
                    'eyebrow' => 'Suggested by AI',
                    'title' => 'New Coverage',
                    'description' => $this->discoveryLaneLabel($discoveryTodayPack),
                    'meta' => $this->discoveryLaneMeta($discoveryPayload, $discoveryTopTopics),
                    'cta' => $discoveryPayload ? 'Start New Topics' : 'All Topics Covered',
                    'tone' => 'green',
                    'payload' => $discoveryPayload,
                    'note' => $this->discoveryLaneNote($discoveryLane),
                ],
                [
                    'eyebrow' => 'Suggested by AI',
                    'title' => 'Coverage Gap',
                    'description' => $this->coverageGapLabel($coverageTodayPack),
                    'meta' => $this->coverageGapMeta($coveragePayload, $coverageTopTopics),
                    'cta' => $coveragePayload ? 'Review Gaps' : 'No Gaps Yet',
                    'tone' => 'blue',
                    'payload' => $coveragePayload,
                    'note' => $this->coverageGapNote($coverageGap),
                ],
                [
                    'eyebrow' => 'Suggested by AI',
                    'title' => 'Smart Practice Set',
                    'description' => $trialUnlocked
                        ? '10 focused weak-topic questions'
                        : ($revisionQueue->count() > 0 ? '4 coverage + 6 weak topics' : '10 focused improvement questions'),
                    'meta' => $improvementSet['meta'] ?? ($trialUnlocked ? '10 Questions | Weak topic recovery' : '10 Questions | 4 coverage + 6 weak topics'),
                    'cta' => 'Boost Score',
                    'tone' => 'violet',
                    'payload' => $improvementSet['payload'],
                ],
            ],
            'subject_cards' => $subjectCards,
        ];
    }

    protected function buildMockCenterUi(User $user, Collection $catalogSubjects, Collection $mockLibrary, Collection $mockAttemptHistory, array $diagnosticState = []): array
    {
        $activeAttempts = MockAttempt::query()
            ->with('mockTest')
            ->where('user_id', $user->id)
            ->whereIn('status', ['in_progress', 'paused'])
            ->get()
            ->filter(fn (MockAttempt $attempt) => $attempt->time_remaining_seconds > 0)
            ->keyBy('mock_test_id');
        $completedAttempts = MockAttempt::query()
            ->with('mockTest')
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->latest('id')
            ->get()
            ->unique('mock_test_id')
            ->keyBy('mock_test_id');

        $fullMocks = $mockLibrary
            ->where('category', 'full')
            ->reject(fn (array $item) => ($item['generated_type'] ?? null) === 'diagnostic' && $user->plan_type !== 'trial')
            ->take(8)
            ->map(fn ($item) => [
                'id' => $item['id'],
                'title' => $item['title'],
                'meta' => $item['meta'],
                'difficulty' => $item['difficulty'],
                'action_type' => $item['action_type'],
                'payload' => $item['payload'],
                'cta_label' => $item['cta_label'] ?? null,
                'attempt_status' => $item['attempt_status'] ?? null,
            ])
            ->values();

        if ($user->plan_type === 'trial' && ! empty($diagnosticState['card'])) {
            $diagnosticId = (int) ($diagnosticState['card']['id'] ?? 0);
            $fullMocks = collect([$diagnosticState['card']])
                ->merge($fullMocks->reject(fn (array $item) => (int) ($item['id'] ?? 0) === $diagnosticId))
                ->values();
        }

        $subjectGroups = $mockLibrary
            ->where('category', 'sectional')
            ->filter(fn ($item) => ! empty($item['subject_name']))
            ->filter(fn ($item) => empty($item['topic_id']))
            ->filter(fn ($item) => ($item['generated_type'] ?? null) !== 'topic')
            ->filter(fn ($item) => ! ($item['is_pyq'] ?? false))
            ->groupBy('subject_name')
            ->map(fn (Collection $items) => $items->take(4)->map(fn ($item) => [
                'id' => $item['id'],
                'title' => $item['title'],
                'meta' => $item['meta'],
                'difficulty' => $item['difficulty'],
                'action_type' => $item['action_type'],
                'payload' => $item['payload'],
                'cta_label' => $item['cta_label'] ?? null,
                'attempt_status' => $item['attempt_status'] ?? null,
            ])->values()->all());

        $generatedSubjectGroups = $catalogSubjects
            ->mapWithKeys(function (array $subject) use ($user, $activeAttempts, $completedAttempts, $subjectGroups) {
                if ($subjectGroups->has($subject['name'])) {
                    return [];
                }

                $questionCount = min(30, max(10, (int) ($subject['questions_count'] ?: 10)));
                $duration = max(12, (int) round($questionCount * 0.9));
                $card = $this->resolveGeneratedMockCard(
                    $user,
                    $activeAttempts,
                    $completedAttempts,
                    [
                        'slug' => 'generated-subject-'.$subject['id'],
                        'title' => $subject['name'].' Test',
                        'category' => 'sectional',
                        'difficulty' => 'adaptive',
                        'question_count' => $questionCount,
                        'duration_minutes' => $duration,
                        'labels' => [$subject['name'], 'Sectional'],
                        'meta' => [
                            'subject_id' => $subject['id'],
                            'generated_type' => 'subject',
                            'options_per_question' => 5,
                            'mark_per_question' => 4,
                            'negative_mark' => 1,
                        ],
                        'filters' => [
                            'subject_id' => $subject['id'],
                        ],
                    ]
                );

                return $card ? [$subject['name'] => [$card]] : [];
            });

        $subjectGroups = $subjectGroups->merge($generatedSubjectGroups);

        $topicGroups = $catalogSubjects
            ->filter(fn (array $subject) => ! empty($subject['topics']))
            ->mapWithKeys(function (array $subject) use ($user, $activeAttempts, $completedAttempts) {
                $items = collect($subject['topics'])
                    ->sortByDesc('questions_count')
                    ->take(4)
                    ->map(function (array $topic) use ($user, $subject, $activeAttempts, $completedAttempts) {
                        $questionCount = min(15, max(8, (int) ($topic['questions_count'] ?: 8)));
                        $duration = max(8, (int) round($questionCount * 0.8));

                        return $this->resolveGeneratedMockCard(
                            $user,
                            $activeAttempts,
                            $completedAttempts,
                            [
                                'slug' => 'generated-topic-'.$topic['id'],
                                'title' => $topic['name'],
                                'category' => 'sectional',
                                'difficulty' => 'adaptive',
                                'question_count' => $questionCount,
                                'duration_minutes' => $duration,
                                'labels' => [$subject['name'], $topic['name'], 'Topic'],
                                'meta' => [
                                    'subject_id' => $subject['id'],
                                    'topic_id' => $topic['id'],
                                    'generated_type' => 'topic',
                                    'options_per_question' => 5,
                                    'mark_per_question' => 4,
                                    'negative_mark' => 1,
                                ],
                                'filters' => [
                                    'subject_id' => $subject['id'],
                                    'topic_id' => $topic['id'],
                                ],
                            ]
                        );
                    })
                    ->filter()
                    ->values()
                    ->all();

                return $items ? [$subject['name'] => $items] : [];
            });

        $pyqMocks = Question::query()
            ->when($user->selected_exam_id, fn ($query) => $query->where('exam_id', $user->selected_exam_id))
            ->where('is_active', true)
            ->where('is_pyq', true)
            ->get(['id', 'pyq_year', 'source_name'])
            ->groupBy(fn ($question) => $question->source_name ?: ('PYQ '.($question->pyq_year ?: 'Archive')))
            ->map(function (Collection $items, string $label) use ($user, $activeAttempts, $completedAttempts) {
                $questionCount = min(30, max(10, $items->count()));
                $first = $items->first();

                return $this->resolveGeneratedMockCard(
                    $user,
                    $activeAttempts,
                    $completedAttempts,
                    [
                        'slug' => 'generated-pyq-'.md5($label),
                        'title' => $label,
                        'category' => 'sectional',
                        'difficulty' => 'adaptive',
                        'question_count' => $questionCount,
                        'duration_minutes' => max(12, (int) round($questionCount * 0.9)),
                        'meta_text' => 'Based on real exam',
                        'labels' => ['PYQ', $label],
                        'meta' => [
                            'generated_type' => 'pyq',
                            'pyq_label' => $label,
                            'options_per_question' => 5,
                            'mark_per_question' => 4,
                            'negative_mark' => 1,
                        ],
                        'filters' => [
                            'is_pyq' => true,
                            'source_name' => $first?->source_name,
                            'pyq_year' => $first?->pyq_year,
                        ],
                    ]
                );
            })
            ->filter()
            ->values()
            ->take(8);

        return [
            'previous_attempts' => $mockAttemptHistory->take(3)->values()->all(),
            'full_mocks' => $fullMocks->all(),
            'subject_groups' => $subjectGroups->all(),
            'topic_groups' => $topicGroups->all(),
            'pyq_mocks' => $pyqMocks->all(),
        ];
    }

    protected function resolveGeneratedMockCard(User $user, Collection $activeAttempts, Collection $completedAttempts, array $config): ?array
    {
        $examId = (int) ($user->selected_exam_id ?: 0);

        if ($examId <= 0) {
            return null;
        }

        $filters = $config['filters'] ?? [];
        $questionQuery = Question::query()
            ->where('exam_id', $examId)
            ->where('is_active', true);

        if (! empty($filters['subject_id'])) {
            $questionQuery->where('subject_id', $filters['subject_id']);
        }

        if (! empty($filters['topic_id'])) {
            $questionQuery->where('topic_id', $filters['topic_id']);
        }

        if (! empty($filters['is_pyq'])) {
            $questionQuery->where('is_pyq', true);
        }

        if (! empty($filters['source_name'])) {
            $questionQuery->where('source_name', $filters['source_name']);
        } elseif (! empty($filters['pyq_year'])) {
            $questionQuery->where('pyq_year', $filters['pyq_year']);
        }

        $questionIds = $questionQuery
            ->orderByDesc('id')
            ->limit((int) ($config['question_count'] ?? 30))
            ->pluck('id')
            ->values();

        if ($questionIds->isEmpty()) {
            return null;
        }

        $questionCount = $questionIds->count();
        $durationMinutes = (int) ($config['duration_minutes'] ?? max(10, (int) round($questionCount * 0.9)));
        $difficulty = (string) ($config['difficulty'] ?? 'adaptive');
        $meta = array_merge(
            [
                'generated' => true,
                'options_per_question' => 5,
                'mark_per_question' => 4,
                'negative_mark' => 1,
            ],
            $config['meta'] ?? []
        );

        $mock = MockTest::query()->updateOrCreate(
            ['slug' => $config['slug']],
            [
                'exam_id' => $examId,
                'title' => $config['title'],
                'category' => $config['category'] ?? 'sectional',
                'difficulty' => $difficulty,
                'duration_minutes' => $durationMinutes,
                'question_count' => $questionCount,
                'visibility_plan' => 'all',
                'status' => 'active',
                'labels' => $config['labels'] ?? [],
                'instructions' => $config['instructions'] ?? null,
                'meta' => $meta,
            ]
        );

        $mock->questions()->sync(
            $questionIds
                ->values()
                ->mapWithKeys(fn ($questionId, $index) => [
                    $questionId => ['position' => $index + 1],
                ])
                ->all()
        );

        $activeAttempt = $activeAttempts->get($mock->id);
        $completedAttempt = $completedAttempts->get($mock->id);
        $actionType = $activeAttempt ? 'resume_mock' : ($completedAttempt ? 'submitted_mock' : 'mock');

        return [
            'id' => $mock->id,
            'title' => $mock->title,
            'meta' => $config['meta_text'] ?? sprintf('%d Qs | %d mins', $questionCount, $durationMinutes),
            'difficulty' => ucfirst($difficulty),
            'action_type' => $actionType,
            'payload' => [
                'mock_id' => $mock->id,
                'attempt_id' => $activeAttempt?->id,
                'submitted_attempt_id' => $completedAttempt?->id,
            ],
            'cta_label' => $activeAttempt ? 'Resume Test' : ($completedAttempt ? 'Reattempt' : 'Start Test'),
            'attempt_status' => $activeAttempt?->status ?? $completedAttempt?->status,
        ];
    }

    protected function buildTrialExperienceUi(User $user, array $diagnosticState): array
    {
        $isTrial = $user->plan_type === 'trial';
        $mentorLocked = $isTrial && ! ($diagnosticState['completed'] ?? false);

        return [
            'enabled' => $isTrial,
            'mentor_locked' => $mentorLocked,
            'diagnostic_completed' => (bool) ($diagnosticState['completed'] ?? false),
            'diagnostic_card' => $diagnosticState['card'] ?? null,
            'mentor_lock' => [
                'title' => 'Take Diagnostic Mock',
                'subtitle' => 'Mentor unlocks after your diagnostic baseline. Finish all 40 questions to activate weak-topic guidance.',
                'cta' => $mentorLocked
                    ? (($diagnosticState['card']['cta_label'] ?? null) ?: 'Start Diagnostic')
                    : 'Mentor Ready',
            ],
        ];
    }

    protected function buildDiagnosticState(User $user, Collection $catalogSubjects): array
    {
        if (! $user->selected_exam_id) {
            return [
                'completed' => false,
                'mentor_locked' => $user->plan_type === 'trial',
                'card' => null,
            ];
        }

        $questionIds = $this->diagnosticQuestionIds($user, $catalogSubjects, 40);
        if ($questionIds->isEmpty()) {
            return [
                'completed' => false,
                'mentor_locked' => $user->plan_type === 'trial',
                'card' => null,
            ];
        }

        $mock = MockTest::query()->updateOrCreate(
            ['slug' => 'diagnostic-exam-'.$user->selected_exam_id],
            [
                'exam_id' => $user->selected_exam_id,
                'title' => 'Diagnostic Mock',
                'category' => 'full',
                'difficulty' => 'adaptive',
                'duration_minutes' => 40,
                'question_count' => $questionIds->count(),
                'visibility_plan' => 'all',
                'status' => 'active',
                'labels' => ['Diagnostic', 'Trial'],
                'instructions' => [
                    'question_count' => $questionIds->count(),
                    'duration_minutes' => 40,
                    'options_per_question' => 5,
                    'mark_per_question' => 1,
                    'negative_mark' => 0,
                ],
                'meta' => [
                    'generated' => true,
                    'generated_type' => 'diagnostic',
                    'diagnostic' => true,
                    'force_all_answered' => true,
                    'options_per_question' => 5,
                    'mark_per_question' => 1,
                    'negative_mark' => 0,
                ],
            ]
        );

        $mock->questions()->sync(
            $questionIds
                ->values()
                ->mapWithKeys(fn ($questionId, $index) => [
                    $questionId => ['position' => $index + 1],
                ])
                ->all()
        );

        $activeAttempt = MockAttempt::query()
            ->where('user_id', $user->id)
            ->where('mock_test_id', $mock->id)
            ->whereIn('status', ['in_progress', 'paused'])
            ->latest('id')
            ->first();
        $submittedAttempt = MockAttempt::query()
            ->where('user_id', $user->id)
            ->where('mock_test_id', $mock->id)
            ->where('status', 'submitted')
            ->latest('submitted_at')
            ->latest('id')
            ->first();
        $isCompleted = $submittedAttempt
            ? (((int) $submittedAttempt->correct_count + (int) $submittedAttempt->wrong_count) >= (int) $mock->question_count)
            : false;

        $actionType = $activeAttempt
            ? 'resume_mock'
            : (($submittedAttempt && $isCompleted) ? 'submitted_mock' : 'mock');

        return [
            'completed' => $isCompleted,
            'mentor_locked' => $user->plan_type === 'trial' && ! $isCompleted,
            'card' => [
                'id' => $mock->id,
                'title' => $mock->title,
                'meta' => sprintf('%d Qs | %d mins', (int) $mock->question_count, (int) $mock->duration_minutes),
                'difficulty' => 'Adaptive',
                'action_type' => $actionType,
                'payload' => [
                    'mock_id' => $mock->id,
                    'attempt_id' => $activeAttempt?->id,
                    'submitted_attempt_id' => $submittedAttempt?->id,
                ],
                'cta_label' => $activeAttempt
                    ? 'Resume Diagnostic'
                    : (($submittedAttempt && ! $isCompleted) ? 'Retake Diagnostic' : ($isCompleted ? 'Review Diagnostic' : 'Start Diagnostic')),
                'attempt_status' => $activeAttempt?->status ?? $submittedAttempt?->status,
            ],
        ];
    }

    protected function diagnosticQuestionIds(User $user, Collection $catalogSubjects, int $limit): Collection
    {
        $subjects = $catalogSubjects
            ->filter(fn (array $subject) => (int) ($subject['questions_count'] ?? 0) > 0)
            ->values();

        if ($subjects->isEmpty()) {
            return Question::query()
                ->where('exam_id', $user->selected_exam_id)
                ->where('is_active', true)
                ->orderByDesc('id')
                ->limit($limit)
                ->pluck('id')
                ->values();
        }

        $totalWeight = max(1, $subjects->sum(fn (array $subject) => (int) ($subject['questions_count'] ?? 0)));
        $selectedIds = collect();
        $quotas = [];

        foreach ($subjects as $subject) {
            $weight = (int) ($subject['questions_count'] ?? 0);
            $quota = max(1, (int) floor(($weight / $totalWeight) * $limit));
            $quotas[(int) $subject['id']] = $quota;
        }

        $allocated = array_sum($quotas);
        while ($allocated < $limit) {
            foreach ($subjects as $subject) {
                $subjectId = (int) $subject['id'];
                $quotas[$subjectId]++;
                $allocated++;

                if ($allocated >= $limit) {
                    break;
                }
            }
        }

        foreach ($subjects as $subject) {
            $subjectId = (int) $subject['id'];
            $subjectQuestionIds = Question::query()
                ->where('exam_id', $user->selected_exam_id)
                ->where('subject_id', $subjectId)
                ->where('is_active', true)
                ->orderByDesc('is_pyq')
                ->orderByDesc('id')
                ->limit($quotas[$subjectId] ?? 0)
                ->pluck('id');

            $selectedIds = $selectedIds->merge($subjectQuestionIds);
        }

        if ($selectedIds->count() < $limit) {
            $remainingIds = Question::query()
                ->where('exam_id', $user->selected_exam_id)
                ->where('is_active', true)
                ->whereNotIn('id', $selectedIds->unique()->values())
                ->orderByDesc('is_pyq')
                ->orderByDesc('id')
                ->limit($limit - $selectedIds->count())
                ->pluck('id');

            $selectedIds = $selectedIds->merge($remainingIds);
        }

        return $selectedIds->unique()->take($limit)->values();
    }

    protected function coverageGapLabel(Collection $topics): string
    {
        if ($topics->isEmpty()) {
            return 'No revision gaps right now';
        }

        $names = $topics
            ->pluck('topic_name')
            ->filter()
            ->take(2)
            ->values();

        if ($names->isEmpty()) {
            return 'Top revision topics ready';
        }

        $remaining = max(0, $topics->count() - $names->count());

        return $remaining > 0
            ? $names->implode(', ').' +'.$remaining.' more'
            : $names->implode(', ');
    }

    protected function coverageGapNote(array $coverageGap, ?string $scopeLabel = null): string
    {
        if (! empty($coverageGap['message'])) {
            return (string) $coverageGap['message'];
        }

        $topTopics = collect($coverageGap['top_topics'] ?? []);
        $first = $topTopics->first();
        if (! $first) {
            return 'Practice one mock or revision set first, then this pack will become more specific.';
        }

        $prefix = $scopeLabel ? $scopeLabel.' needs revision in' : 'Revision is due in';

        return sprintf(
            '%s %s after %d days. Pack covers %d revision topics.',
            $prefix,
            (string) ($first['topic_name'] ?? 'this topic'),
            (int) ($first['days_since'] ?? 0),
            max(1, $topTopics->count())
        );
    }

    protected function coverageGapMeta(?array $payload, Collection $topics): string
    {
        if (! $payload) {
            return 'No active revision gap pack';
        }

        return sprintf(
            '%d Questions | Top %d topics',
            (int) ($payload['question_count'] ?? data_get(config('coverage_gap'), 'question_pack.question_count', 20)),
            max(1, $topics->count())
        );
    }

    protected function discoveryLaneLabel(Collection $topics): string
    {
        if ($topics->isEmpty()) {
            return 'All mapped topics are already covered enough';
        }

        $names = $topics
            ->pluck('topic_name')
            ->filter()
            ->take(2)
            ->values();

        if ($names->isEmpty()) {
            return 'New or under-covered topics ready';
        }

        $remaining = max(0, $topics->count() - $names->count());

        return $remaining > 0
            ? $names->implode(', ').' +'.$remaining.' more'
            : $names->implode(', ');
    }

    protected function discoveryLaneNote(array $discoveryLane, ?string $scopeLabel = null): string
    {
        if (! empty($discoveryLane['message'])) {
            return (string) $discoveryLane['message'];
        }

        $topTopics = collect($discoveryLane['top_topics'] ?? []);
        $first = $topTopics->first();
        if (! $first) {
            return 'No fresh topic suggestions are needed right now.';
        }

        $prefix = $scopeLabel ? $scopeLabel.' still has new or lightly covered topics like' : 'New coverage is still pending in';

        return sprintf(
            '%s %s. Pack opens %d new or lightly covered topics first.',
            $prefix,
            (string) ($first['topic_name'] ?? 'this topic'),
            max(1, $topTopics->count())
        );
    }

    protected function discoveryLaneMeta(?array $payload, Collection $topics): string
    {
        if (! $payload) {
            return 'No new-topic pack needed';
        }

        return sprintf(
            '%d Questions | Top %d new or lightly covered topics',
            (int) ($payload['question_count'] ?? data_get(config('coverage_gap'), 'discovery.question_pack.question_count', 20)),
            max(1, $topics->count())
        );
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
