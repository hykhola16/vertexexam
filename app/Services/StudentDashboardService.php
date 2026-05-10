<?php

namespace App\Services;

use App\Models\MarketingAsset;
use App\Models\PaymentTransaction;
use App\Models\PricingPlan;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomySubject;
use App\Models\UserActivityLog;
use App\Models\User;
use App\Support\Mocks\MockExamRules;
use App\Support\Mocks\MockSubmitLock;
use App\Services\Payments\CoinWalletService;
use App\Services\Payments\GooglePlayBillingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StudentDashboardService
{
    public function __construct(
        protected ExamCatalogBridgeService $examCatalogBridge,
    ) {
    }

    public function bootstrap(User $user): array
    {
        $planService = app(PlanService::class);
        $analyticsService = app(AnalyticsService::class);
        $readinessService = app(ReadinessService::class);
        $recommendationService = app(RecommendationService::class);
        $coachRecommendationService = app(CoachRecommendationService::class);
        $revisionService = app(RevisionService::class);
        $platformSettings = app(PlatformSettingsService::class);
        $accountDeletionService = app(AccountDeletionService::class);
        $profileUpdateVerificationService = app(ProfileUpdateVerificationService::class);
        $coinWalletService = app(CoinWalletService::class);
        app(GooglePlayBillingService::class)->refreshLinkedPurchases($user);
        $user->refresh();
        $user->forceFill([
            'last_seen_at' => now(),
        ])->saveQuietly();

        $hasDailySeenLog = UserActivityLog::query()
            ->where('user_id', $user->id)
            ->where('action', 'daily_seen')
            ->whereDate('created_at', now()->toDateString())
            ->exists();

        if (! $hasDailySeenLog) {
            UserActivityLog::query()->create([
                'user_id' => $user->id,
                'action' => 'daily_seen',
                'payload' => [
                    'source' => 'student_bootstrap',
                ],
            ]);
        }

        $plan = $planService->syncUserPlan($user);
        $rule = $planService->ruleFor($user);
        $freeModeExperience = app(FreeModeExperienceService::class)->payload($user, $plan);
        $overview = $analyticsService->overview($user);
        $readiness = $readinessService->calculate($user);
        $subjectPerformance = collect($analyticsService->subjectPerformance($user));
        $trends = $analyticsService->trends($user);
        $revisionQueue = collect($revisionService->queue($user));
        $ongoingSession = $user->taxonomyPracticeSessions()->where('status', 'in_progress')->latest()->first();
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

        $taxonomyExams = TaxonomyExam::query()
            ->where('is_active', true)
            ->withCount('subjects')
            ->orderBy('name')
            ->get();
        $examQuestionCounts = $this->questionCountMapForExams($taxonomyExams);

        $selectedExam = $this->resolveSelectedExam($user, $taxonomyExams);
        $selectedExam?->load([
            'subjects' => fn ($query) => $query
                ->where('is_active', true)
                ->with([
                    'masterTopics' => fn ($masterQuery) => $masterQuery
                        ->where('is_active', true)
                        ->withCount(['categoryTopics', 'categoryTopics as questions_count' => fn ($categoryQuery) => $categoryQuery
                            ->join('taxonomy_questions', 'taxonomy_questions.taxonomy_category_topic_id', '=', 'taxonomy_category_topics.id')
                            ->where('taxonomy_questions.is_active', true)])
                        ->orderBy('sort_order')
                        ->orderBy('name'),
                ])
                ->withCount(['masterTopics', 'masterTopics as questions_count' => fn ($masterQuery) => $masterQuery
                    ->join('taxonomy_category_topics', 'taxonomy_category_topics.taxonomy_master_topic_id', '=', 'taxonomy_master_topics.id')
                    ->join('taxonomy_questions', 'taxonomy_questions.taxonomy_category_topic_id', '=', 'taxonomy_category_topics.id')
                    ->where('taxonomy_master_topics.is_active', true)
                    ->where('taxonomy_category_topics.is_active', true)
                    ->where('taxonomy_questions.is_active', true)])
                ->orderBy('name'),
        ]);

        $catalogSubjects = collect($selectedExam?->subjects ?? [])
            ->map(fn ($subject) => [
                'id' => $subject->id,
                'name' => $subject->name,
                'icon' => $this->subjectIcon($subject->name),
                'topics_count' => (int) ($subject->master_topics_count ?? 0),
                'questions_count' => (int) ($subject->questions_count ?? 0),
                'topics' => collect($subject->masterTopics)->map(fn ($topic) => [
                    'id' => $topic->id,
                    'name' => $topic->name,
                    'questions_count' => (int) ($topic->questions_count ?? 0),
                ])->values()->all(),
            ])
            ->values();

        $mockLibrary = $this->buildMockLibrary($user, $selectedExam, $catalogSubjects);
        $diagnosticState = $this->buildDiagnosticState($user, $mockLibrary);
        $mockAttemptHistory = $this->buildMockAttemptHistory($user, $selectedExam, 6);
        $mockCenterAttemptHistory = $this->buildMockAttemptHistory($user, $selectedExam, null, false);
        $campaigns = $this->buildCampaigns();
        $coinBalance = $coinWalletService->balanceFor($user);
        $latestTransaction = PaymentTransaction::query()->where('user_id', $user->id)->latest('id')->first();
        $pendingDeletionRequest = $accountDeletionService->pendingForUser($user);
        $pendingProfileUpdateVerification = $profileUpdateVerificationService->pendingForUser($user);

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
                'avatar_url' => $this->assetUrl($user->avatar_url, $user->updated_at?->timestamp),
                'plan_type' => $plan,
                'selected_exam' => $selectedExam?->name,
                'referral_code' => $user->referral_code,
                'preferred_language' => $user->preferred_language,
                'target_exam_date' => optional($user->target_exam_date)->toDateString(),
                'premium_ends_at' => optional($user->premium_ends_at)->toDateString(),
                'trial_ends_at' => optional($user->trial_ends_at)->toDateString(),
                'account_deletion_request' => $accountDeletionService->payload($pendingDeletionRequest),
                'profile_update_verification' => $profileUpdateVerificationService->payload($pendingProfileUpdateVerification),
            ],
            'plan_rule' => $rule,
            'catalog' => [
                'exam_id' => $selectedExam?->id,
                'exams' => $taxonomyExams->map(fn ($exam) => [
                    'id' => $exam->id,
                    'name' => $exam->name,
                    'subjects_count' => (int) ($exam->subjects_count ?? 0),
                    'questions_count' => (int) ($examQuestionCounts[$exam->id] ?? 0),
                ])->values(),
                'subjects' => $catalogSubjects,
                'question_bank_count' => $selectedExam ? (int) ($examQuestionCounts[$selectedExam->id] ?? 0) : 0,
            ],
            'today_target' => $target,
            'overview' => $overview,
            'readiness' => $readiness,
            'coach' => $coach,
            'recommendation' => $recommendation,
            'subjects' => $subjectPerformance->values()->all(),
            'trends' => $trends,
            'revision_queue' => $revisionQueue->values()->all(),
            'ongoing_session' => $ongoingSession ? app(PracticeService::class)->serializeSession($ongoingSession) : null,
            'latest_mock_attempt' => $user->taxonomyMockAttempts()->latest()->first(),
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
                    'banners' => $this->buildHomeBanners($recommendation, $mockLibrary, $selectedExam, $catalogSubjects, $diagnosticState),
                    'exam_categories' => $this->buildExamCategories($taxonomyExams, $selectedExam?->id),
                ],
                'mentor' => $this->buildMentorUi($catalogSubjects, $subjectPerformance, $user, $diagnosticState),
                'mock_center' => $this->buildMockCenterUi($mockLibrary, $mockCenterAttemptHistory),
                'trial_experience' => $this->buildTrialExperienceUi($user, $diagnosticState),
                'free_mode_experience' => $freeModeExperience,
            ],
        ];
    }

    protected function questionCountMapForExams(Collection $taxonomyExams): array
    {
        $examIds = $taxonomyExams
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        if ($examIds->isEmpty()) {
            return [];
        }

        return DB::table('taxonomy_subjects')
            ->join('taxonomy_master_topics', 'taxonomy_master_topics.taxonomy_subject_id', '=', 'taxonomy_subjects.id')
            ->join('taxonomy_category_topics', 'taxonomy_category_topics.taxonomy_master_topic_id', '=', 'taxonomy_master_topics.id')
            ->join('taxonomy_questions', 'taxonomy_questions.taxonomy_category_topic_id', '=', 'taxonomy_category_topics.id')
            ->whereIn('taxonomy_subjects.taxonomy_exam_id', $examIds->all())
            ->where('taxonomy_subjects.is_active', true)
            ->where('taxonomy_master_topics.is_active', true)
            ->where('taxonomy_category_topics.is_active', true)
            ->where('taxonomy_questions.is_active', true)
            ->groupBy('taxonomy_subjects.taxonomy_exam_id')
            ->selectRaw('taxonomy_subjects.taxonomy_exam_id, COUNT(taxonomy_questions.id) as questions_count')
            ->pluck('questions_count', 'taxonomy_subjects.taxonomy_exam_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    protected function resolveSelectedExam(User $user, Collection $taxonomyExams): ?TaxonomyExam
    {
        if ($user->selected_exam_id) {
            $resolvedExamId = $this->examCatalogBridge->resolveTaxonomyExamId($user->selected_exam_id);
            $matched = $resolvedExamId ? $taxonomyExams->firstWhere('id', $resolvedExamId) : null;
            if ($matched) {
                return $matched;
            }
        }

        return $taxonomyExams->first();
    }

    protected function buildMockLibrary(User $user, ?TaxonomyExam $selectedExam, Collection $catalogSubjects): Collection
    {
        $subjectNameMap = $catalogSubjects->pluck('name', 'id');
        $attemptTimeline = TaxonomyMockAttempt::query()
            ->with(['mockTest', 'answers'])
            ->where('user_id', $user->id)
            ->whereIn('status', ['in_progress', 'paused', 'submitted'])
            ->when($selectedExam, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $selectedExam->id)))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->values()
            ->groupBy('taxonomy_mock_id')
            ->map(fn (Collection $group) => $group->values());

        $activeAttempts = $attemptTimeline
            ->map(function (Collection $group) {
                return $group
                    ->filter(fn (TaxonomyMockAttempt $attempt) => in_array($attempt->status, ['in_progress', 'paused'], true) && $attempt->time_remaining_seconds > 0)
                    ->sortByDesc(fn (TaxonomyMockAttempt $attempt) => sprintf(
                        '%010d-%010d',
                        optional($attempt->updated_at ?? $attempt->paused_at ?? $attempt->started_at ?? $attempt->created_at)?->timestamp ?? 0,
                        (int) $attempt->id
                    ))
                    ->first();
            })
            ->filter();

        $submittedAttemptWindows = $attemptTimeline
            ->map(fn (Collection $group) => $group
                ->filter(fn (TaxonomyMockAttempt $attempt) => $attempt->status === 'submitted' && $attempt->submitted_at !== null)
                ->sortBy(fn (TaxonomyMockAttempt $attempt) => sprintf(
                    '%010d-%010d',
                    $attempt->submitted_at?->timestamp ?? 0,
                    (int) $attempt->id
                ))
                ->take(2)
                ->values());

        $submittedAttemptCounts = $attemptTimeline
            ->map(fn (Collection $group) => $group
                ->filter(fn (TaxonomyMockAttempt $attempt) => $attempt->status === 'submitted' && $attempt->submitted_at !== null)
                ->count())
            ->filter(fn (int $count) => $count > 0);

        $this->primePublishedMockStandings(
            $submittedAttemptWindows->flatMap(fn (Collection $group) => $group)->values()
        );

        $completedAttempts = $submittedAttemptWindows
            ->map(fn (Collection $group) => $group->last())
            ->filter()
            ->values()
            ->keyBy('taxonomy_mock_id');

        return TaxonomyMock::query()
            ->with('exam')
            ->where('is_active', true)
            ->when($selectedExam, fn ($query) => $query->where('taxonomy_exam_id', $selectedExam->id))
            ->latest('updated_at')
            ->get()
            ->map(function (TaxonomyMock $mock) use ($subjectNameMap, $activeAttempts, $completedAttempts, $submittedAttemptCounts, $submittedAttemptWindows) {
                $summary = $mock->summary_payload ?? [];
                $builder = $mock->builder_payload ?? [];
                $primarySubject = collect($builder['subjects'] ?? [])->first();
                $subjectId = (int) ($primarySubject['subject_id'] ?? 0);
                $primaryMaster = collect($primarySubject['masters'] ?? [])->first();
                $topicId = (int) ($primaryMaster['master_topic_id'] ?? 0);
                $activeAttempt = $activeAttempts->get($mock->id);
                $completedAttempt = $completedAttempts->get($mock->id);
                $submittedWindow = $submittedAttemptWindows->get($mock->id, collect());
                $resultAttempt = $completedAttempt ?: $submittedWindow->last();
                $resultAttemptIndex = $submittedWindow->count() > 1 && $resultAttempt
                    ? $submittedWindow->search(fn (TaxonomyMockAttempt $candidate) => (int) $candidate->id === (int) $resultAttempt->id)
                    : false;
                $displayAttemptNumber = $resultAttemptIndex !== false ? ($resultAttemptIndex + 1) : null;
                $displayAttemptLabel = $displayAttemptNumber ? 'Attempt '.$displayAttemptNumber : null;
                $submittedAttemptCount = (int) ($submittedAttemptCounts->get($mock->id) ?? 0);
                $actionType = $activeAttempt ? 'resume_mock' : ($completedAttempt ? 'submitted_mock' : 'mock');
                $activeAttemptTimestamp = $activeAttempt?->paused_at
                    ?? $activeAttempt?->updated_at
                    ?? $activeAttempt?->started_at
                    ?? $activeAttempt?->created_at;
                $completedAttemptTimestamp = $completedAttempt?->submitted_at
                    ?? $completedAttempt?->updated_at
                    ?? $completedAttempt?->created_at;
                $mockMeta = $mock->meta;
                $instructionSnapshot = [
                    'question_count' => (int) $mock->total_questions,
                    'options_per_question' => (int) ($mockMeta['options_per_question'] ?? MockExamRules::OPTIONS_PER_QUESTION),
                    'duration_minutes' => (int) $mock->duration_minutes,
                    'mark_per_question' => (float) ($mockMeta['mark_per_question'] ?? MockExamRules::MARK_PER_QUESTION),
                    'negative_mark' => (float) ($mockMeta['negative_mark'] ?? MockExamRules::NEGATIVE_MARK),
                    'negative_mark_enabled' => (bool) ($mockMeta['negative_mark_enabled'] ?? MockExamRules::NEGATIVE_MARK_ENABLED),
                    'unselected_penalty' => (float) ($mockMeta['unselected_penalty'] ?? MockExamRules::UNSELECTED_PENALTY),
                    'scoring_rule' => (string) ($mockMeta['scoring_rule'] ?? MockExamRules::SCORING_RULE),
                ];
                $answeredProgressCount = $activeAttempt
                    ? $activeAttempt->answers
                        ->filter(fn ($answer) => $answer->selected_option_key !== null || $answer->is_marked_for_review || (int) $answer->time_spent_seconds > 0)
                        ->count()
                    : 0;
                $progressPercent = $activeAttempt && (int) $mock->total_questions > 0
                    ? (int) round(($answeredProgressCount / max(1, (int) $mock->total_questions)) * 100)
                    : 0;
                $lastQuestionIndex = $activeAttempt && $answeredProgressCount > 0
                    ? min((int) $mock->total_questions, $answeredProgressCount + 1)
                    : null;
                $totalMarks = (int) round(((float) ($instructionSnapshot['mark_per_question'] ?? 1)) * max(1, (int) $mock->total_questions));
                $attemptCards = $this->buildMockAttemptCards($mock, $submittedWindow, $activeAttempt, $totalMarks);
                $isPyq = (bool) ($mock->meta['is_pyq'] ?? false);
                $category = $isPyq ? 'pyq' : ($mock->mock_type === 'full' ? 'full' : 'sectional');
                $categoryLabel = match ($mock->mock_type) {
                    'full' => 'Full Mock',
                    'subject' => 'Subject Mock',
                    'topic' => 'Topic Mock',
                    'pyq' => 'PYQ Mock',
                    default => ucfirst($mock->mock_type),
                };

                return [
                    'id' => $mock->id,
                    'title' => $mock->name,
                    'exam' => $mock->exam?->name,
                    'duration' => (int) $mock->duration_minutes,
                    'question_count' => (int) $mock->total_questions,
                    'difficulty' => ucfirst((string) data_get($summary, 'difficulty', 'Adaptive')),
                    'difficulty_raw' => (string) data_get($summary, 'difficulty', 'adaptive'),
                    'category' => $category,
                    'category_label' => $categoryLabel,
                    'labels' => [$categoryLabel],
                    'subject_id' => $subjectId ?: null,
                    'topic_id' => $topicId ?: null,
                    'subject_name' => $subjectId ? $subjectNameMap->get($subjectId) : null,
                    'generated_type' => $mock->mock_type,
                    'is_pyq' => $isPyq,
                    'instruction_snapshot' => $instructionSnapshot,
                    'submit_lock' => MockSubmitLock::buildPayload($mock->mock_type),
                    'meta' => sprintf('%d Qs | %d mins', (int) $mock->total_questions, (int) $mock->duration_minutes),
                    'action_type' => $actionType,
                    'cta_label' => $activeAttempt ? 'Resume Test' : ($completedAttempt ? 'Analyse Result' : 'Start Test'),
                    'attempt_status' => $activeAttempt?->status ?? $resultAttempt?->status,
                    'progress_percent' => $progressPercent,
                    'last_question_index' => $lastQuestionIndex,
                    'answered_count' => $answeredProgressCount,
                    'score' => $resultAttempt?->score,
                    'accuracy' => $resultAttempt ? $this->resolveMockAttemptAccuracy($resultAttempt) : null,
                    'rank' => $resultAttempt?->rank,
                    'percentile' => $resultAttempt?->percentile,
                    'correct_count' => $resultAttempt?->correct_count,
                    'wrong_count' => $resultAttempt?->wrong_count,
                    'skipped_count' => $resultAttempt?->skipped_count,
                    'attempt_number' => $displayAttemptNumber,
                    'attempt_label' => $displayAttemptLabel,
                    'display_attempt_label' => $displayAttemptLabel,
                    'submitted_attempt_count' => $submittedAttemptCount,
                    'can_reattempt' => $submittedAttemptCount < 2,
                    'marks_obtained' => $resultAttempt?->score,
                    'total_marks' => $totalMarks,
                    'total_candidates' => data_get($resultAttempt?->analysis, 'ui.total_candidates'),
                    'library_order' => (int) $mock->id,
                    'active_attempt_at' => $activeAttemptTimestamp?->toIso8601String(),
                    'active_attempt_ts' => $activeAttemptTimestamp?->timestamp,
                    'submitted_attempt_at' => optional($resultAttempt?->submitted_at ?? $completedAttemptTimestamp)?->toIso8601String(),
                    'submitted_attempt_ts' => optional($resultAttempt?->submitted_at ?? $completedAttemptTimestamp)?->timestamp,
                    'attempt_cards' => $attemptCards,
                    'attempt_card_count' => count($attemptCards),
                    'payload' => [
                        'mock_id' => $mock->id,
                        'attempt_id' => $activeAttempt?->id,
                        'submitted_attempt_id' => $resultAttempt?->id,
                    ],
                ];
            })
            ->values();
    }

    protected function buildMockAttemptHistory(User $user, ?TaxonomyExam $selectedExam, ?int $limit = 6, bool $perMockLimit = true): Collection
    {
        $normalizedLimit = $limit !== null ? max(1, $limit) : null;
        $contextLimit = $normalizedLimit !== null ? max($normalizedLimit * 6, 60) : null;
        $attemptsQuery = TaxonomyMockAttempt::query()
            ->with('mockTest')
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->when($selectedExam, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $selectedExam->id)))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');

        if ($contextLimit !== null) {
            $attemptsQuery->take($contextLimit);
        }

        $attempts = $attemptsQuery->get()->values();

        $this->primePublishedMockStandings($attempts);

        $attemptsQuery = TaxonomyMockAttempt::query()
            ->with('mockTest')
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->when($selectedExam, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $selectedExam->id)))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');

        if ($contextLimit !== null) {
            $attemptsQuery->take($contextLimit);
        }

        $attempts = $attemptsQuery->get()->values();
        $submittedAttemptCounts = $attempts
            ->groupBy('taxonomy_mock_id')
            ->map(fn (Collection $group) => $group->count());
        $visibleAttempts = $perMockLimit
            ? $this->limitMockAttemptsPerMock($attempts, 2, true)
            : $attempts->values();
        $attemptMeta = $this->buildMockAttemptMetaMap($visibleAttempts, $submittedAttemptCounts);

        if ($normalizedLimit !== null) {
            $visibleAttempts = $visibleAttempts->take($normalizedLimit)->values();
        }

        return $visibleAttempts
            ->values()
            ->map(function (TaxonomyMockAttempt $attempt, int $index) use ($visibleAttempts, $attemptMeta) {
                $scorePercent = $this->resolveMockAttemptScorePercent($attempt);
                $trend = $this->buildMockAttemptTrendPayload($attempt, $visibleAttempts, $index, $scorePercent);
                $meta = $attemptMeta->get((int) $attempt->id, [
                    'attempt_number' => null,
                    'attempt_label' => null,
                    'attempt_total' => 1,
                    'can_reattempt' => true,
                ]);

                return [
                    'id' => $attempt->id,
                    'title' => $attempt->mockTest?->name ?: 'Mock Attempt',
                    'date' => optional($attempt->submitted_at ?? $attempt->created_at)->format('d M Y'),
                    'created_at' => optional($attempt->created_at)->toIso8601String(),
                    'submitted_at' => optional($attempt->submitted_at)->toIso8601String(),
                    'mock_id' => $attempt->taxonomy_mock_id,
                    'question_count' => (int) ($attempt->mockTest?->total_questions ?? 0),
                    'duration' => (int) ($attempt->mockTest?->duration_minutes ?? 0),
                    'difficulty' => ucfirst((string) data_get($attempt->mockTest?->summary_payload ?? [], 'difficulty', 'Adaptive')),
                    'meta' => $attempt->mockTest
                        ? sprintf('%d Qs | %d mins', (int) $attempt->mockTest->total_questions, (int) $attempt->mockTest->duration_minutes)
                        : null,
                    'generated_type' => (string) ($attempt->mockTest?->mock_type ?? ''),
                    'category' => (string) ($attempt->mockTest?->category ?? ''),
                    'category_label' => $attempt->mockTest?->mock_type === 'pyq' ? 'PYQ Mock' : null,
                    'is_pyq' => (bool) data_get($attempt->mockTest?->meta ?? [], 'is_pyq', false),
                    'score' => (float) $attempt->score,
                    'score_percent' => $scorePercent,
                    'result_percentage' => $scorePercent,
                    'trend' => $trend['label'],
                    'trend_payload' => $trend,
                    'accuracy' => $this->resolveMockAttemptAccuracy($attempt),
                    'rank' => $attempt->rank,
                    'percentile' => $attempt->percentile,
                    'total_candidates' => data_get($attempt->analysis, 'ui.total_candidates'),
                    'attempt_number' => $meta['attempt_number'],
                    'attempt_label' => $meta['attempt_label'],
                    'attempt_total' => $meta['attempt_total'],
                    'can_reattempt' => $meta['can_reattempt'],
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

    protected function limitMockAttemptsPerMock(Collection $attempts, int $maxPerMock = 2, bool $preferEarliest = false): Collection
    {
        $counts = [];

        $orderedAttempts = $preferEarliest
            ? $attempts
                ->sortBy(fn (TaxonomyMockAttempt $attempt) => sprintf(
                    '%010d-%010d-%010d',
                    (int) $attempt->taxonomy_mock_id,
                    optional($attempt->submitted_at ?? $attempt->created_at)?->timestamp ?? 0,
                    (int) $attempt->id
                ))
                ->values()
            : $attempts->values();

        return $orderedAttempts
            ->filter(function (TaxonomyMockAttempt $attempt) use (&$counts, $maxPerMock) {
                $mockId = (int) $attempt->taxonomy_mock_id;
                $counts[$mockId] = ($counts[$mockId] ?? 0) + 1;

                return $counts[$mockId] <= $maxPerMock;
            })
            ->sortByDesc(fn (TaxonomyMockAttempt $attempt) => sprintf(
                '%010d-%010d',
                optional($attempt->submitted_at ?? $attempt->created_at)?->timestamp ?? 0,
                (int) $attempt->id
            ))
            ->values();
    }

    protected function primePublishedMockStandings(Collection ...$attemptCollections): void
    {
        $attempts = collect($attemptCollections)
            ->flatMap(fn (Collection $collection) => $collection)
            ->filter(fn ($attempt) => $attempt instanceof TaxonomyMockAttempt)
            ->filter(function (TaxonomyMockAttempt $attempt) {
                return $attempt->status === 'submitted'
                    && $attempt->submitted_at
                    && (
                        $attempt->rank === null
                        || $attempt->percentile === null
                        || data_get($attempt->analysis, 'ui.total_candidates') === null
                    );
            })
            ->unique('taxonomy_mock_id')
            ->values();

        if ($attempts->isEmpty()) {
            return;
        }

        $mockService = app(MockService::class);
        foreach ($attempts as $attempt) {
            $mockService->refreshPublishedStandings($attempt);
        }
    }

    protected function buildMockAttemptMetaMap(Collection $visibleAttempts, Collection $submittedAttemptCounts): Collection
    {
        $meta = collect();

        $visibleAttempts
            ->groupBy('taxonomy_mock_id')
            ->each(function (Collection $group, $mockId) use ($submittedAttemptCounts, $meta) {
                $ordered = $group
                    ->sortBy(function (TaxonomyMockAttempt $attempt) {
                        $timestamp = optional($attempt->submitted_at ?? $attempt->created_at)?->timestamp ?? 0;

                        return sprintf('%010d-%010d', $timestamp, (int) $attempt->id);
                    })
                    ->values();
                $actualCount = (int) ($submittedAttemptCounts->get($mockId) ?? $ordered->count());
                $attemptTotal = $ordered->count();

                $ordered->each(function (TaxonomyMockAttempt $attempt, int $index) use ($attemptTotal, $actualCount, $meta) {
                    $meta->put((int) $attempt->id, [
                        'attempt_number' => $attemptTotal > 1 ? ($index + 1) : null,
                        'attempt_label' => $attemptTotal > 1 ? 'Attempt '.($index + 1) : null,
                        'attempt_total' => $attemptTotal,
                        'can_reattempt' => $actualCount < 2,
                    ]);
                });
            });

        return $meta;
    }

    protected function buildMockAttemptCards(TaxonomyMock $mock, Collection $submittedWindow, ?TaxonomyMockAttempt $activeAttempt, int $totalMarks): array
    {
        $cards = $submittedWindow
            ->values()
            ->map(function (TaxonomyMockAttempt $attempt, int $index) use ($mock, $totalMarks) {
                return $this->buildCompletedMockAttemptCard($mock, $attempt, $index + 1, $totalMarks);
            });

        if ($activeAttempt && $activeAttempt->time_remaining_seconds > 0) {
            $cards->push(
                $this->buildResumeMockAttemptCard($mock, $activeAttempt, $submittedWindow->count() + 1, $totalMarks)
            );
        }

        return $cards
            ->take(2)
            ->values()
            ->all();
    }

    protected function buildCompletedMockAttemptCard(TaxonomyMock $mock, TaxonomyMockAttempt $attempt, int $attemptNumber, int $totalMarks): array
    {
        return [
            'id' => (int) $attempt->id,
            'title' => $mock->name,
            'attempt_number' => $attemptNumber,
            'attempt_label' => 'Attempt '.$attemptNumber,
            'status' => 'completed',
            'status_label' => 'Completed',
            'action_type' => 'submitted_mock',
            'attempt_status' => 'submitted',
            'score' => $attempt->score,
            'accuracy' => $this->resolveMockAttemptAccuracy($attempt),
            'rank' => $attempt->rank,
            'percentile' => $attempt->percentile,
            'correct_count' => $attempt->correct_count,
            'wrong_count' => $attempt->wrong_count,
            'skipped_count' => $attempt->skipped_count,
            'marks_obtained' => $attempt->score,
            'total_marks' => $totalMarks,
            'total_candidates' => data_get($attempt->analysis, 'ui.total_candidates'),
            'submitted_at' => optional($attempt->submitted_at)->toIso8601String(),
            'submitted_attempt_at' => optional($attempt->submitted_at)->toIso8601String(),
            'submitted_attempt_ts' => optional($attempt->submitted_at)->timestamp,
            'payload' => [
                'mock_id' => $mock->id,
                'submitted_attempt_id' => $attempt->id,
            ],
        ];
    }

    protected function buildResumeMockAttemptCard(TaxonomyMock $mock, TaxonomyMockAttempt $attempt, int $attemptNumber, int $totalMarks): array
    {
        $answeredCount = $attempt->answers
            ->filter(fn ($answer) => $answer->selected_option_key !== null || $answer->is_marked_for_review || (int) $answer->time_spent_seconds > 0)
            ->count();
        $progressPercent = (int) round(($answeredCount / max(1, (int) $mock->total_questions)) * 100);
        $lastQuestionIndex = $answeredCount > 0
            ? min((int) $mock->total_questions, $answeredCount + 1)
            : null;
        $activityAt = $attempt->paused_at
            ?? $attempt->updated_at
            ?? $attempt->started_at
            ?? $attempt->created_at;

        return [
            'id' => (int) $attempt->id,
            'title' => $mock->name,
            'attempt_number' => $attemptNumber,
            'attempt_label' => 'Attempt '.$attemptNumber,
            'status' => 'resume',
            'status_label' => 'Resume',
            'action_type' => 'resume_mock',
            'attempt_status' => $attempt->status,
            'progress_percent' => $progressPercent,
            'answered_count' => $answeredCount,
            'last_question_index' => $lastQuestionIndex,
            'time_remaining_seconds' => (int) $attempt->time_remaining_seconds,
            'elapsed_seconds' => (int) $attempt->elapsed_seconds,
            'total_marks' => $totalMarks,
            'active_attempt_at' => optional($activityAt)->toIso8601String(),
            'active_attempt_ts' => optional($activityAt)->timestamp,
            'payload' => [
                'mock_id' => $mock->id,
                'attempt_id' => $attempt->id,
            ],
        ];
    }

    protected function buildMockAttemptTrendPayload(TaxonomyMockAttempt $attempt, Collection $attempts, int $index, ?float $scorePercent): array
    {
        if ($scorePercent === null) {
            return $this->mockAttemptTrendPayload('Building', 'neutral', 'remove-outline', 0.0, 'missing_score');
        }

        $comparableType = $this->resolveComparableMockType($attempt);
        if ($comparableType === null) {
            return $this->mockAttemptTrendPayload('Completed', 'neutral', 'checkmark-circle-outline', 0.0, 'non_comparable_type');
        }

        $previousSameMock = $attempts
            ->slice($index + 1)
            ->first(fn (TaxonomyMockAttempt $candidate) => (int) $candidate->taxonomy_mock_id === (int) $attempt->taxonomy_mock_id);

        if ($previousSameMock) {
            $previousScore = $this->resolveMockAttemptScorePercent($previousSameMock);
            if ($previousScore !== null) {
                return $this->resolveMockAttemptTrendFromDelta($scorePercent - $previousScore, 'same_mock');
            }
        }

        $recentPreviousScores = $attempts
            ->slice($index + 1)
            ->filter(fn (TaxonomyMockAttempt $candidate) => $this->resolveComparableMockType($candidate) === $comparableType)
            ->map(fn (TaxonomyMockAttempt $candidate) => $this->resolveMockAttemptScorePercent($candidate))
            ->filter(fn ($value) => $value !== null)
            ->take(3)
            ->values();

        if ($recentPreviousScores->count() >= 2) {
            $baseline = round((float) $recentPreviousScores->avg(), 1);
            return $this->resolveMockAttemptTrendFromDelta($scorePercent - $baseline, 'recent_average');
        }

        return $this->mockAttemptTrendPayload('Building', 'neutral', 'remove-outline', 0.0, 'low_data');
    }

    protected function resolveComparableMockType(TaxonomyMockAttempt $attempt): ?string
    {
        $mockType = strtolower(trim((string) ($attempt->mockTest?->mock_type ?? '')));

        return in_array($mockType, ['full', 'pyq'], true) ? $mockType : null;
    }

    protected function resolveMockAttemptTrendFromDelta(float $delta, string $basis): array
    {
        if ($delta >= 3) {
            return $this->mockAttemptTrendPayload('Improving', 'success', 'trending-up-outline', $delta, $basis);
        }

        if ($delta <= -3) {
            return $this->mockAttemptTrendPayload('Needs Work', 'danger', 'trending-down-outline', $delta, $basis);
        }

        return $this->mockAttemptTrendPayload('Stable', 'warning', 'remove-outline', $delta, $basis);
    }

    protected function mockAttemptTrendPayload(string $label, string $tone, string $icon, float $delta, string $basis): array
    {
        return [
            'label' => $label,
            'tone' => $tone,
            'icon' => $icon,
            'delta' => round($delta, 1),
            'basis' => $basis,
        ];
    }

    protected function resolveMockAttemptScorePercent(TaxonomyMockAttempt $attempt): ?float
    {
        $accuracy = $this->resolveMockAttemptAccuracy($attempt);
        if ($accuracy !== null) {
            return $accuracy;
        }

        $attempted = (int) (($attempt->correct_count ?? 0) + ($attempt->wrong_count ?? 0));
        if ($attempted > 0) {
            return round((((int) ($attempt->correct_count ?? 0)) / $attempted) * 100, 1);
        }

        if ($attempt->total_marks !== null && (float) $attempt->total_marks > 0) {
            return round((((float) ($attempt->score ?? 0)) / (float) $attempt->total_marks) * 100, 1);
        }

        return null;
    }

    protected function resolveMockAttemptAccuracy(TaxonomyMockAttempt $attempt): ?float
    {
        $attempted = (int) (($attempt->correct_count ?? 0) + ($attempt->wrong_count ?? 0));
        if ($attempted > 0) {
            return round((((int) ($attempt->correct_count ?? 0)) / $attempted) * 100);
        }

        if ($attempt->accuracy !== null) {
            return round((float) $attempt->accuracy);
        }

        return null;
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

    protected function buildHomeBanners(array $recommendation, Collection $mockLibrary, ?TaxonomyExam $selectedExam, Collection $catalogSubjects, array $diagnosticState): array
    {
        if (($diagnosticState['mentor_locked'] ?? false) && ! empty($diagnosticState['card'])) {
            $diagnosticCard = $diagnosticState['card'];

            return [[
                'id' => 'diagnostic-banner',
                'eyebrow' => 'Trial setup',
                'title' => $diagnosticCard['title'],
                'subtitle' => $this->mentorUnlockRuleText(),
                'cta' => $diagnosticCard['cta_label'] ?? 'Start Diagnostic',
                'tone' => 'orange',
                'image_url' => null,
                'action_type' => $diagnosticCard['action_type'] ?? 'mock',
                'payload' => $diagnosticCard['payload'] ?? [],
            ]];
        }

        $firstMock = $this->prioritizeFullMocks($mockLibrary)->first();
        $subjectCount = $catalogSubjects->count();

        return collect([
            $firstMock ? [
                'id' => 'mock-banner',
                'eyebrow' => 'Live from your library',
                'title' => $firstMock['title'],
                'subtitle' => $firstMock['meta'].' with '.$firstMock['difficulty'].' difficulty.',
                'cta' => $this->mockPrimaryCtaLabel($firstMock),
                'tone' => 'blue',
                'image_url' => null,
                'action_type' => $firstMock['action_type'] ?? 'mock',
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
                'subtitle' => $subjectCount > 0 ? $subjectCount.' subjects mapped and ready for study.' : 'No active subject mapping available yet.',
                'cta' => 'Explore',
                'tone' => 'violet',
                'image_url' => null,
                'action_type' => 'mock_center',
                'payload' => [],
            ],
        ])->filter()->values()->take(4)->all();
    }

    protected function buildExamCategories(Collection $exams, ?int $selectedExamId): array
    {
        return $exams
            ->take(4)
            ->map(function (TaxonomyExam $exam) use ($selectedExamId) {
                $active = (int) ($exam->subjects_count ?? 0) > 0;

                return [
                    'id' => $exam->id,
                    'title' => $exam->name,
                    'status' => $active ? ((int) $selectedExamId === (int) $exam->id ? 'Current Exam' : 'Active') : 'Coming Soon',
                    'active' => $active,
                    'subject_count' => (int) ($exam->subjects_count ?? 0),
                    'question_count' => 0,
                    'action_type' => $active ? 'mock_center' : 'none',
                    'payload' => ['exam_id' => $exam->id],
                ];
            })
            ->values()
            ->all();
    }

    protected function buildMentorUi(Collection $catalogSubjects, Collection $subjectPerformance, User $user, array $diagnosticState): array
    {
        $coverageGapService = app(TaxonomyCoverageGapService::class);
        $mentorPracticeService = app(TaxonomyMentorPracticeService::class);
        $heroRecommendation = $mentorPracticeService->heroRecommendation($user);
        $heroCards = $mentorPracticeService->heroRecommendations($user, 4);
        $heroMaster = $heroRecommendation['master'] ?? null;
        $heroPayload = is_array($heroRecommendation['payload'] ?? null) ? $heroRecommendation['payload'] : [];
        $heroQuestionCount = (int) ($heroPayload['question_count'] ?? 10);
        $coverageGap = $coverageGapService->getCoverageGap($user);
        $coveragePayload = $coverageGapService->buildPracticePayload($user, $coverageGap);
        $discoveryLane = $coverageGapService->getDiscoveryLane($user);
        $discoveryPayload = $coverageGapService->buildDiscoveryPayload($user, $discoveryLane);
        $trialUnlocked = $user->plan_type !== 'trial' || ($diagnosticState['completed'] ?? false);
        $improvementSet = $mentorPracticeService->smartPracticeSet($user, null, $trialUnlocked);
        $subjectNameMap = $catalogSubjects->pluck('name', 'id');
        $topicNameMap = $catalogSubjects
            ->flatMap(fn (array $subject) => collect($subject['topics'] ?? [])
                ->mapWithKeys(fn (array $topic) => [(int) ($topic['id'] ?? 0) => $topic['name'] ?? null]))
            ->filter()
            ->all();
        $latestSubmittedAttempt = (! ($heroRecommendation['topic'] ?? null) || ! ($heroRecommendation['subject_name'] ?? null))
            ? TaxonomyMockAttempt::query()
                ->with('mockTest')
                ->where('user_id', $user->id)
                ->where('status', 'submitted')
                ->latest('submitted_at')
                ->latest('id')
                ->first()
            : null;
        $latestSubmittedBuilder = (array) ($latestSubmittedAttempt?->mockTest?->builder_payload ?? []);
        $latestSubmittedSubject = collect($latestSubmittedBuilder['subjects'] ?? [])->first();
        $latestSubmittedMaster = collect($latestSubmittedSubject['masters'] ?? [])->first();
        $fallbackHeroSubjectId = (int) ($latestSubmittedSubject['subject_id'] ?? 0);
        $fallbackHeroTopicId = (int) ($latestSubmittedMaster['master_topic_id'] ?? 0);
        $fallbackHeroSubjectName = $fallbackHeroSubjectId > 0
            ? ($subjectNameMap->get($fallbackHeroSubjectId) ?: TaxonomySubject::query()->whereKey($fallbackHeroSubjectId)->value('name'))
            : null;
        $fallbackHeroTopicName = $fallbackHeroTopicId > 0
            ? (($topicNameMap[$fallbackHeroTopicId] ?? null) ?: TaxonomyMasterTopic::query()->whereKey($fallbackHeroTopicId)->value('name'))
            : null;
        $resolvedHeroSubject = $heroRecommendation['subject_name']
            ?? $heroRecommendation['subject']
            ?? $fallbackHeroSubjectName
            ?? $heroMaster?->subject?->name
            ?? 'General Practice';
        $resolvedHeroTopic = $heroRecommendation['topic']
            ?? $heroRecommendation['topic_name']
            ?? $fallbackHeroTopicName
            ?? $heroMaster?->masterTopic?->name
            ?? 'Weakest Master Topic';
        $resolvedHeroTag = $heroRecommendation['tag']
            ?? (($fallbackHeroTopicId > 0 && ! $heroMaster) ? 'Latest Mock Focus' : ($heroMaster ? 'Weakest Master Topic' : 'Next Best Step'));

        $subjectCards = $catalogSubjects
            ->take(10)
            ->values()
            ->map(function (array $subject, int $index) use ($subjectPerformance, $user, $coverageGapService, $mentorPracticeService, $trialUnlocked) {
                $stats = $subjectPerformance->firstWhere('id', $subject['id']);
                $accuracy = (float) ($stats['accuracy'] ?? 0);
                $recentAccuracy = (float) ($stats['recent_accuracy'] ?? $accuracy);
                $studyHours = (float) ($stats['study_hours'] ?? 0);
                $studyTimeDisplay = (string) ($stats['study_time_display'] ?? (($studyHours > 0 ? rtrim(rtrim(number_format($studyHours, 1), '0'), '.') : '0').' hrs'));
                $trend = (array) ($stats['trend'] ?? []);
                $subjectHero = $mentorPracticeService->heroRecommendation($user, (int) $subject['id']);
                $subjectHeroCards = collect($mentorPracticeService->heroRecommendations($user, 4, (int) $subject['id']))
                    ->filter(function (array $card) {
                        $payload = $card['payload'] ?? null;

                        if (! is_array($payload) || empty($payload)) {
                            return false;
                        }

                        $questionIds = collect($payload['taxonomy_question_ids'] ?? $payload['question_ids'] ?? [])
                            ->filter()
                            ->values();

                        return $questionIds->isNotEmpty();
                    })
                    ->values()
                    ->all();

                $subjectHeroPayload = is_array($subjectHero['payload'] ?? null) ? $subjectHero['payload'] : null;
                $subjectHeroQuestionIds = collect($subjectHeroPayload['taxonomy_question_ids'] ?? $subjectHeroPayload['question_ids'] ?? [])
                    ->filter()
                    ->values();

                if (empty($subjectHeroCards) && $subjectHeroPayload && $subjectHeroQuestionIds->isNotEmpty()) {
                    $subjectHeroCards = [[
                        'id' => 'mentor-hero-subject-'.$subject['id'],
                        'eyebrow' => 'AI Recommended',
                        'subject' => $subject['name'],
                        'subject_name' => $subject['name'],
                        'topic' => $subjectHero['topic'] ?? $subjectHero['topic_name'] ?? 'Focused practice',
                        'topic_name' => $subjectHero['topic'] ?? $subjectHero['topic_name'] ?? 'Focused practice',
                        'tag' => $subjectHero['tag'] ?? 'Next Best Step',
                        'meta' => $subjectHero['meta'] ?? 'Not enough data yet',
                        'progress' => $subjectHero['progress'] ?? null,
                        'progress_display' => $subjectHero['progress_display'] ?? '--',
                        'progress_caption' => $subjectHero['progress_caption'] ?? 'Not enough data',
                        'progress_state' => $subjectHero['progress_state'] ?? $subjectHero['state'] ?? 'no_data',
                        'reason' => $subjectHero['reason'] ?? 'Take a guided practice burst to build your first mentor signal.',
                        'payload' => $subjectHeroPayload,
                    ]];
                }

                if (empty($subjectHeroCards)) {
                    $subjectHeroCards = [[
                        'id' => 'mentor-hero-subject-'.$subject['id'],
                        'eyebrow' => 'AI Recommended',
                        'subject' => $subject['name'],
                        'subject_name' => $subject['name'],
                        'topic' => $subjectHero['topic'] ?? $subjectHero['topic_name'] ?? 'Focused practice',
                        'topic_name' => $subjectHero['topic'] ?? $subjectHero['topic_name'] ?? 'Focused practice',
                        'tag' => $subjectHero['tag'] ?? 'Next Best Step',
                        'meta' => $subjectHero['meta'] ?? 'Not enough data yet',
                        'progress' => $subjectHero['progress'] ?? null,
                        'progress_display' => $subjectHero['progress_display'] ?? '--',
                        'progress_caption' => $subjectHero['progress_caption'] ?? 'Not enough data',
                        'progress_state' => $subjectHero['progress_state'] ?? $subjectHero['state'] ?? 'no_data',
                        'reason' => $subjectHero['reason'] ?? 'Take a guided practice burst to build your first mentor signal.',
                        'payload' => null,
                    ]];
                }
                $subjectCoverage = $coverageGapService->getCoverageGap($user, (int) $subject['id']);
                $subjectCoveragePayload = $coverageGapService->buildPracticePayload($user, $subjectCoverage, (int) $subject['id']);
                $subjectDiscovery = $coverageGapService->getDiscoveryLane($user, (int) $subject['id']);
                $subjectDiscoveryPayload = $coverageGapService->buildDiscoveryPayload($user, $subjectDiscovery, (int) $subject['id']);
                $subjectImprovement = $mentorPracticeService->smartPracticeSet($user, (int) $subject['id'], $trialUnlocked);

                return [
                    'title' => $subject['name'],
                    'improvement' => max(1, (int) ceil(max(10, 100 - $accuracy) / 20)),
                    'tone' => ['blue', 'orange', 'green', 'violet'][$index % 4],
                    'subject_id' => $subject['id'],
                    'subject_name' => $subject['name'],
                    'topic_name' => $subjectHero['topic'] ?? $subjectHero['topic_name'] ?? $subjectHero['label'] ?? 'Focused practice',
                    'readiness' => (int) ($stats['subject_readiness'] ?? round(max(25, min(98, $accuracy > 0 ? $accuracy : 48)))),
                    'readinessMeta' => ($stats['subject_readiness_meta'] ?? 'Built from submitted mocks, subject coverage, revision and recent study.'),
                    'trendLabel' => $trend['label'] ?? ($stats['mastery'] ?? 'Recovering'),
                    'trendDirection' => $trend['direction'] ?? 'flat',
                    'studyTime' => $studyTimeDisplay,
                    'recentAccuracy' => round($recentAccuracy, 1),
                    'heroMeta' => $subjectHero['meta'] ?? '10 Questions | Weakest master topic focus',
                    'hero_cards' => $subjectHeroCards,
                    'hero_progress' => $subjectHero['progress'] ?? null,
                    'hero_progress_display' => $subjectHero['progress_display'] ?? '--',
                    'hero_progress_caption' => $subjectHero['progress_caption'] ?? 'Start your recovery',
                    'hero_state' => $subjectHero['progress_state'] ?? $subjectHero['state'] ?? 'identified',
                    'discoverySystem' => $this->discoveryLaneNote($subjectDiscovery),
                    'coverageSystem' => $this->coverageGapNote($subjectCoverage),
                    'fullMeta' => $subjectImprovement['meta'] ?? '10 Questions | Improvement mix',
                    'hero_payload' => $subjectHero['payload'],
                    'discovery_payload' => $this->withMasterTopicPreview($subjectDiscoveryPayload, collect($subjectDiscovery['top_categories'] ?? [])),
                    'discovery_label' => $this->compactMasterLaneLabel(collect($subjectDiscovery['today_pack'] ?? [])),
                    'discovery_meta' => $this->laneMeta($subjectDiscoveryPayload, collect($subjectDiscovery['top_categories'] ?? [])),
                    'coverage_payload' => $this->withMasterTopicPreview($subjectCoveragePayload, collect($subjectCoverage['top_categories'] ?? [])),
                    'coverage_label' => $this->compactMasterLaneLabel(collect($subjectCoverage['today_pack'] ?? [])),
                    'coverage_meta' => $this->laneMeta($subjectCoveragePayload, collect($subjectCoverage['top_categories'] ?? [])),
                    'improvement_payload' => $subjectImprovement['payload'],
                ];
            })
            ->all();

        return [
            'hero' => [
                'eyebrow' => 'Recommended for you',
                'title' => 'AI Recommended',
                'copy' => 'Based on your recent performance',
                'subject' => $resolvedHeroSubject,
                'topic' => $resolvedHeroTopic,
                'tag' => $resolvedHeroTag,
                'meta' => $heroRecommendation['meta'] ?? ($heroQuestionCount.' Questions | Weakest master topic focus'),
                'progress' => $heroRecommendation['progress'] ?? null,
                'progress_display' => $heroRecommendation['progress_display'] ?? '--',
                'progress_caption' => $heroRecommendation['progress_caption'] ?? 'Start your recovery',
                'progress_state' => $heroRecommendation['progress_state'] ?? 'identified',
                'reason' => $heroRecommendation['reason'] ?? (
                    $heroMaster
                        ? 'This master topic is your highest-priority weak area based on submitted mock performance.'
                        : 'A guided practice burst will sharpen your score faster.'
                ),
                'payload' => $heroPayload,
            ],
            'hero_cards' => $heroCards,
            'mini_cards' => [
                [
                    'eyebrow' => 'Suggested by AI',
                    'title' => 'New Coverage',
                    'description' => $this->compactMasterLaneLabel(collect($discoveryLane['today_pack'] ?? [])),
                    'meta' => $this->laneMeta($discoveryPayload, collect($discoveryLane['top_categories'] ?? [])),
                    'cta' => $discoveryPayload ? 'Start New Topics' : 'All Topics Covered',
                    'tone' => 'green',
                    'payload' => $this->withMasterTopicPreview($discoveryPayload, collect($discoveryLane['top_categories'] ?? [])),
                    'note' => $this->discoveryLaneNote($discoveryLane),
                ],
                [
                    'eyebrow' => 'Suggested by AI',
                    'title' => 'Coverage Gap',
                    'description' => $this->compactMasterLaneLabel(collect($coverageGap['today_pack'] ?? [])),
                    'meta' => $this->laneMeta($coveragePayload, collect($coverageGap['top_categories'] ?? [])),
                    'cta' => $coveragePayload ? 'Review Gaps' : 'No Gaps Yet',
                    'tone' => 'blue',
                    'payload' => $this->withMasterTopicPreview($coveragePayload, collect($coverageGap['top_categories'] ?? [])),
                    'note' => $this->coverageGapNote($coverageGap),
                ],
                [
                    'eyebrow' => 'Suggested by AI',
                    'title' => 'Smart Practice Set',
                    'description' => $improvementSet['description'] ?? 'Focused practice on what matters most right now.',
                    'meta' => $improvementSet['meta'] ?? '~12 min | 12 questions',
                    'cta' => $improvementSet['cta'] ?? 'Start Practice',
                    'tone' => 'violet',
                    'payload' => $improvementSet['payload'],
                ],
            ],
            'subject_cards' => $subjectCards,
        ];
    }

    protected function buildMockCenterUi(Collection $mockLibrary, Collection $mockAttemptHistory): array
    {
        $fullMocks = $this->prioritizeFullMocks($mockLibrary)
            ->take(8)
            ->all();

        $subjectGroups = $mockLibrary
            ->filter(fn (array $item) => ($item['generated_type'] ?? null) === 'subject')
            ->groupBy(fn (array $item) => $item['subject_name'] ?: 'General')
            ->map(fn (Collection $items) => $items->take(4)->values()->all())
            ->all();

        $topicGroups = $mockLibrary
            ->filter(fn (array $item) => ($item['generated_type'] ?? null) === 'topic')
            ->groupBy(fn (array $item) => $item['subject_name'] ?: 'General')
            ->map(fn (Collection $items) => $items->take(6)->values()->all())
            ->all();

        $pyqMocks = $mockLibrary
            ->filter(fn (array $item) => (bool) ($item['is_pyq'] ?? false) || ($item['generated_type'] ?? null) === 'pyq')
            ->sortBy('library_order')
            ->values()
            ->all();

        return [
            'full_mocks' => $fullMocks,
            'subject_groups' => $subjectGroups,
            'topic_groups' => $topicGroups,
            'pyq_mocks' => $pyqMocks,
            'previous_attempts' => $mockAttemptHistory->values()->all(),
        ];
    }

    protected function buildDiagnosticState(User $user, Collection $mockLibrary): array
    {
        $isTrial = $user->plan_type === 'trial';
        $unlockingAttempt = $this->resolveMentorUnlockingAttempt($user);
        $completed = $unlockingAttempt !== null;
        $mentorLocked = $isTrial && ! $completed;
        $card = $mentorLocked
            ? ($this->prioritizeFullMocks($mockLibrary)->first()
                ?? $mockLibrary->first(fn (array $item) => (bool) ($item['is_pyq'] ?? false) || ($item['generated_type'] ?? null) === 'pyq'))
            : null;

        return [
            'mentor_locked' => $mentorLocked,
            'completed' => $completed,
            'card' => $card,
            'unlocking_attempt_id' => $unlockingAttempt?->id,
        ];
    }

    protected function buildTrialExperienceUi(User $user, array $diagnosticState): array
    {
        $card = $diagnosticState['card'] ?? null;
        $mentorLocked = (bool) ($diagnosticState['mentor_locked'] ?? false);

        return [
            'mentor_locked' => $mentorLocked,
            'diagnostic_card' => $card,
            'mentor_lock' => [
                'title' => 'Take Diagnostic Mock',
                'subtitle' => $this->mentorUnlockRuleText(),
                'cta' => $mentorLocked ? ($card['cta_label'] ?? 'Start Diagnostic') : 'Mentor Unlocked',
            ],
        ];
    }

    protected function resolveMentorUnlockingAttempt(User $user): ?TaxonomyMockAttempt
    {
        return TaxonomyMockAttempt::query()
            ->with('mockTest')
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->where('time_spent_seconds', '>=', 600)
            ->whereHas('mockTest', fn ($query) => $query->whereIn('mock_type', ['full', 'pyq']))
            ->latest('submitted_at')
            ->latest('id')
            ->first();
    }

    protected function mentorUnlockRuleText(): string
    {
        return 'Mentor unlocks after you submit one Full Mock or PYQ Mock with at least 10 minutes spent in that test.';
    }

    protected function withMasterTopicPreview(?array $payload, Collection $categories): ?array
    {
        if (! $payload) {
            return null;
        }

        $preview = $categories
            ->pluck('master_topic_name')
            ->filter()
            ->unique()
            ->take(3)
            ->values()
            ->all();

        if (isset($payload['coverage_gap'])) {
            $payload['coverage_gap']['topic_preview'] = $preview;
        }

        if (isset($payload['discovery'])) {
            $payload['discovery']['topic_preview'] = $preview;
        }

        return $payload;
    }

    protected function prioritizeFullMocks(Collection $mockLibrary): Collection
    {
        return $mockLibrary
            ->where('category', 'full')
            ->sort(function (array $left, array $right) {
                $leftPriority = $this->fullMockPriorityTuple($left);
                $rightPriority = $this->fullMockPriorityTuple($right);

                if ($leftPriority['priority'] !== $rightPriority['priority']) {
                    return $leftPriority['priority'] <=> $rightPriority['priority'];
                }

                if ($leftPriority['priority'] === 0) {
                    if ($leftPriority['paused_flag'] !== $rightPriority['paused_flag']) {
                        return $leftPriority['paused_flag'] ? -1 : 1;
                    }

                    if ($leftPriority['activity_ts'] !== $rightPriority['activity_ts']) {
                        return $rightPriority['activity_ts'] <=> $leftPriority['activity_ts'];
                    }
                }

                if ($leftPriority['priority'] === 1 && $leftPriority['library_order'] !== $rightPriority['library_order']) {
                    return $leftPriority['library_order'] <=> $rightPriority['library_order'];
                }

                if ($leftPriority['priority'] === 2 && $leftPriority['submitted_ts'] !== $rightPriority['submitted_ts']) {
                    return $rightPriority['submitted_ts'] <=> $leftPriority['submitted_ts'];
                }

                return $leftPriority['library_order'] <=> $rightPriority['library_order'];
            })
            ->values();
    }

    protected function fullMockPriorityTuple(array $item): array
    {
        $actionType = (string) ($item['action_type'] ?? '');
        $attemptStatus = (string) ($item['attempt_status'] ?? '');

        return [
            'priority' => match (true) {
                $actionType === 'resume_mock' => 0,
                $actionType === 'mock' => 1,
                $actionType === 'submitted_mock' => 2,
                default => 3,
            },
            'paused_flag' => $attemptStatus === 'paused',
            'activity_ts' => (int) ($item['active_attempt_ts'] ?? 0),
            'submitted_ts' => (int) ($item['submitted_attempt_ts'] ?? 0),
            'library_order' => (int) ($item['library_order'] ?? PHP_INT_MAX),
        ];
    }

    protected function mockPrimaryCtaLabel(array $item): string
    {
        return match ((string) ($item['action_type'] ?? '')) {
            'resume_mock' => 'Resume Test',
            'submitted_mock' => 'Analyse Result',
            default => 'Start Mock Test',
        };
    }

    protected function masterLaneLabel(Collection $items): string
    {
        $masters = $items->pluck('master_topic_name')->filter()->unique()->values();
        if ($masters->isEmpty()) {
            return 'No topics available right now';
        }

        return $masters->take(2)->implode(' • ');
    }

    protected function compactMasterLaneLabel(Collection $items): string
    {
        $masters = $items->pluck('master_topic_name')->filter()->unique()->values();
        if ($masters->isEmpty()) {
            return 'No topics available right now';
        }

        if ($masters->count() <= 2) {
            return $masters->implode(' • ');
        }

        return sprintf(
            '%s • %s +%d more',
            $masters->get(0),
            $masters->get(1),
            $masters->count() - 2
        );
    }

    protected function laneMeta(?array $payload, Collection $categories): string
    {
        $questionCount = (int) ($payload['question_count'] ?? 0);
        $masterCount = $categories->pluck('master_topic_name')->filter()->unique()->count();

        if ($questionCount <= 0 || $masterCount <= 0) {
            return 'No live topics right now';
        }

        return sprintf(
            '%d Questions | %d master topic%s',
            $questionCount,
            $masterCount,
            $masterCount === 1 ? '' : 's'
        );
    }

    protected function coverageGapNote(array $coverageGap): string
    {
        $count = count($coverageGap['top_categories'] ?? []);

        return $count > 0
            ? sprintf('Top %d stale categories are feeding this master-topic revision set.', $count)
            : 'No stale coverage gap detected right now.';
    }

    protected function discoveryLaneNote(array $discoveryLane): string
    {
        $count = count($discoveryLane['top_categories'] ?? []);
        $untouchedCount = (int) ($discoveryLane['untouched_pool_count'] ?? 0);
        $lightCount = (int) ($discoveryLane['lightly_covered_pool_count'] ?? 0);

        if ($count <= 0) {
            return 'You are well covered for the moment.';
        }

        if ($untouchedCount > 0 && $lightCount === 0) {
            return sprintf('New coverage is pulling from %d untouched categories and presenting them by master topic.', $untouchedCount);
        }

        if ($untouchedCount > 0) {
            return sprintf(
                'New coverage is pulling from %d untouched and %d lightly covered categories, then presenting them by master topic.',
                $untouchedCount,
                $lightCount
            );
        }

        return sprintf('New coverage is pulling from %d lightly covered categories and presenting them by master topic.', $lightCount);
    }

    protected function subjectIcon(string $name): string
    {
        return strtoupper(Str::substr(trim($name), 0, 1));
    }

    protected function assetUrl(?string $path, int|string|null $version = null): ?string
    {
        if (! $path) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $this->appendAssetVersion($path, $version);
        }

        $baseUrl = request()?->getSchemeAndHttpHost() ?: rtrim((string) config('app.url'), '/');

        return $this->appendAssetVersion(rtrim($baseUrl, '/').'/'.ltrim($path, '/'), $version);
    }

    protected function appendAssetVersion(string $url, int|string|null $version = null): string
    {
        if ($version === null || $version === '') {
            return $url;
        }

        $separator = str_contains($url, '?') ? '&' : '?';

        return $url.$separator.'v='.rawurlencode((string) $version);
    }
}
