<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\MarketingAsset;
use App\Models\MockAttempt;
use App\Models\MockTest;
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
        $revisionService = app(RevisionService::class);

        $plan = $planService->syncUserPlan($user);
        $rule = $planService->ruleFor($user);
        $overview = $analyticsService->overview($user);
        $readiness = $readinessService->calculate($user);
        $subjectPerformance = collect($analyticsService->subjectPerformance($user));
        $recommendation = $recommendationService->nextStep($user);
        $target = $recommendationService->todayTarget($user);
        $trends = $analyticsService->trends($user);
        $revisionQueue = collect($revisionService->queue($user));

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

        $mockLibrary = $this->buildMockLibrary($user, $catalogSubjects);
        $mockAttemptHistory = $this->buildMockAttemptHistory($user);
        $campaigns = $this->buildCampaigns();

        $plans = PricingPlan::query()
            ->where('is_active', true)
            ->take(4)
            ->get()
            ->map(fn ($planItem) => [
                'id' => $planItem->id,
                'name' => $planItem->name,
                'price' => $planItem->price,
                'discount_price' => $planItem->discount_price,
                'duration_days' => $planItem->duration_days,
                'features' => $planItem->features ?? [],
            ])
            ->values();

        $referral = [
            'invited' => $user->referrals()->count(),
            'converted' => $user->referrals()->whereNotNull('premium_converted_at')->count(),
            'coins' => $user->walletTransactions()->sum('coins'),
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
            'recommendation' => $recommendation,
            'subjects' => $subjectPerformance->values()->all(),
            'trends' => $trends,
            'revision_queue' => $revisionQueue->values()->all(),
            'ongoing_session' => $user->practiceSessions()->where('status', 'in_progress')->latest()->first(),
            'latest_mock_attempt' => $user->mockAttempts()->latest()->first(),
            'mock_attempt_history' => $mockAttemptHistory->values()->all(),
            'notifications' => $user->notificationsFeed()->latest()->take(5)->get(['id', 'title', 'body', 'type', 'action_url']),
            'mock_library' => $mockLibrary->values()->all(),
            'milestones' => $analyticsService->milestones($user),
            'campaigns' => $campaigns->values()->all(),
            'pricing' => $plans,
            'referral' => $referral,
            'ui' => [
                'home' => [
                    'banners' => $this->buildHomeBanners($user, $campaigns, $recommendation, $mockLibrary, $selectedExam, $catalogSubjects, $referral),
                    'exam_categories' => $this->buildExamCategories($exams, $user->selected_exam_id),
                ],
                'mentor' => $this->buildMentorUi($catalogSubjects, $subjectPerformance, $recommendation, $revisionQueue, $user),
                'mock_center' => $this->buildMockCenterUi($user, $catalogSubjects, $mockLibrary, $mockAttemptHistory),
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

    protected function buildHomeBanners(User $user, Collection $campaigns, array $recommendation, Collection $mockLibrary, ?Exam $selectedExam, Collection $catalogSubjects, array $referral): array
    {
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

        $firstMock = $mockLibrary->first();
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
                'action_type' => 'practice',
                'payload' => $this->practicePayload($user, data_get($recommendation, 'payload.subject_id'), data_get($recommendation, 'payload.topic_id'), 'mixed', $this->practiceQuestionCount($user, 15)),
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

    protected function buildMentorUi(Collection $catalogSubjects, Collection $subjectPerformance, array $recommendation, Collection $revisionQueue, User $user): array
    {
        $toneCycle = ['blue', 'orange', 'green', 'violet'];
        $weakest = $subjectPerformance->sortBy('accuracy')->first();
        $heroSubject = $catalogSubjects->firstWhere('id', (int) data_get($recommendation, 'payload.subject_id'))
            ?: ($weakest ? $catalogSubjects->firstWhere('id', (int) $weakest['id']) : null)
            ?: $catalogSubjects->first();

        $heroTopic = collect($heroSubject['topics'] ?? [])->sortByDesc('questions_count')->first();
        $heroQuestionCount = $this->practiceQuestionCount($user, 10);
        $heroPayload = $this->practicePayload(
            $user,
            $heroSubject['id'] ?? null,
            $heroTopic['id'] ?? null,
            $heroTopic ? 'topic' : 'subject',
            $heroQuestionCount
        );

        $coverageSubject = $catalogSubjects->firstWhere('id', (int) ($weakest['id'] ?? 0)) ?: $heroSubject;
        $coverageTopic = collect($coverageSubject['topics'] ?? [])->sortByDesc('questions_count')->first();

        $subjectCards = $catalogSubjects
            ->take(10)
            ->values()
            ->map(function (array $subject, int $index) use ($subjectPerformance, $toneCycle, $user) {
                $stats = $subjectPerformance->firstWhere('id', $subject['id']);
                $accuracy = (float) ($stats['accuracy'] ?? 0);
                $attempts = (int) ($stats['attempts'] ?? 0);
                $avgTime = (float) ($stats['avg_time'] ?? 0);
                $studyHours = round(($attempts * $avgTime) / 3600, 1);
                $primaryTopic = collect($subject['topics'] ?? [])->sortByDesc('questions_count')->first();
                $questionCount = $this->practiceQuestionCount($user, 10);

                return [
                    'title' => $subject['name'],
                    'improvement' => max(1, (int) ceil(max(10, 100 - $accuracy) / 20)),
                    'tone' => $toneCycle[$index % count($toneCycle)],
                    'subject_id' => $subject['id'],
                    'subject_name' => $subject['name'],
                    'topic_name' => $primaryTopic['name'] ?? 'Focused practice',
                    'readiness' => (int) round(max(25, min(98, $accuracy > 0 ? $accuracy : 48))),
                    'readinessMeta' => $questionCount.' Questions | '.max(8, $questionCount - 1).' mins',
                    'trendLabel' => $stats['mastery'] ?? 'Recovering',
                    'studyTime' => ($studyHours > 0 ? rtrim(rtrim(number_format($studyHours, 1), '0'), '.') : '0').' hrs',
                    'heroMeta' => $questionCount.' Questions | '.max(8, $questionCount - 1).' mins',
                    'coverageSystem' => $attempts > 0
                        ? 'Repeated accuracy drop detected in recent attempts.'
                        : 'Fresh subject, start with one focused pass.',
                    'fullMeta' => $this->practiceQuestionCount($user, 20).' Questions | '.max(14, $this->practiceQuestionCount($user, 20)).' mins',
                    'hero_payload' => $this->practicePayload($user, $subject['id'], $primaryTopic['id'] ?? null, $primaryTopic ? 'topic' : 'subject', $questionCount),
                    'coverage_payload' => $this->practicePayload($user, $subject['id'], $primaryTopic['id'] ?? null, $primaryTopic ? 'topic' : 'subject', $questionCount),
                    'improvement_payload' => $this->practicePayload($user, $subject['id'], null, 'mixed', $this->practiceQuestionCount($user, 20)),
                ];
            })
            ->all();

        return [
            'hero' => [
                'eyebrow' => 'Recommended for you',
                'title' => 'AI Recommended',
                'copy' => 'Based on your recent performance',
                'subject' => $heroSubject['name'] ?? 'General Practice',
                'topic' => $heroTopic['name'] ?? 'Mixed Coverage',
                'tag' => $weakest ? 'Weak Topic' : 'Next Best Step',
                'meta' => $heroQuestionCount.' Questions | '.max(8, $heroQuestionCount - 1).' mins',
                'progress' => max(22, min(92, (int) round($recommendation['payload']['count'] ?? data_get($weakest, 'accuracy', 56)))),
                'reason' => $recommendation['reason'] ?? 'A guided practice burst will sharpen your score faster.',
                'payload' => $heroPayload,
            ],
            'mini_cards' => [
                [
                    'eyebrow' => 'Suggested by AI',
                    'title' => 'Coverage Gap',
                    'description' => $coverageTopic['name'] ?? 'Reviewing missed topics',
                    'meta' => $this->practiceQuestionCount($user, 10).' Questions | '.max(8, $this->practiceQuestionCount($user, 10) - 2).' mins',
                    'cta' => 'Review Gaps',
                    'tone' => 'blue',
                    'payload' => $this->practicePayload($user, $coverageSubject['id'] ?? null, $coverageTopic['id'] ?? null, $coverageTopic ? 'topic' : 'subject', $this->practiceQuestionCount($user, 10)),
                ],
                [
                    'eyebrow' => 'Suggested by AI',
                    'title' => 'Smart Practice Set',
                    'description' => $revisionQueue->count() > 0 ? 'Mix revision and weak areas' : 'Improve overall score',
                    'meta' => $this->practiceQuestionCount($user, 20).' Questions | '.max(15, $this->practiceQuestionCount($user, 20) + 5).' mins',
                    'cta' => 'Boost Score',
                    'tone' => 'violet',
                    'payload' => $this->practicePayload($user, null, null, 'mixed', $this->practiceQuestionCount($user, 20)),
                ],
            ],
            'subject_cards' => $subjectCards,
        ];
    }

    protected function buildMockCenterUi(User $user, Collection $catalogSubjects, Collection $mockLibrary, Collection $mockAttemptHistory): array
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

    protected function practiceQuestionCount(User $user, int $desired): int
    {
        if ($user->plan_type === 'free') {
            return min($desired, 10);
        }

        if ($user->plan_type === 'trial') {
            return min($desired, 25);
        }

        return min($desired, 50);
    }

    protected function practicePayload(User $user, ?int $subjectId, ?int $topicId, string $mode, int $questionCount): array
    {
        return [
            'exam_id' => $user->selected_exam_id,
            'subject_id' => $subjectId,
            'topic_id' => $topicId,
            'mode' => $mode,
            'question_count' => $questionCount,
            'difficulty' => $user->plan_type === 'trial' ? 'hard' : 'medium',
            'timed' => false,
            'language' => $user->preferred_language ?: 'english',
            'explanation_mode' => 'smart',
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
