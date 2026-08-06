<?php

namespace App\Services;

use App\Models\HomeExamCategory;
use App\Models\MarketingAsset;
use App\Models\PaymentTransaction;
use App\Models\PricingPlan;
use App\Models\PurchaseTransaction;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomySubject;
use App\Models\User;
use App\Services\Payments\CoinWalletService;
use App\Services\Payments\UpgradeCatalogService;
use App\Support\Mocks\MockExamRules;
use App\Support\Mocks\MockSubmitLock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StudentDashboardService
{
    public function __construct(
        protected ExamCatalogBridgeService $examCatalogBridge,
        protected StudentDashboardCacheService $dashboardCache,
    ) {}

    public function bootstrap(User $user, string $platform = 'web'): array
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
        $catalogSubjects = $selectedExam
            ? collect($this->dashboardCache->rememberCatalogSubjects(
                $selectedExam->id,
                fn () => $this->buildCatalogSubjectsForExam($selectedExam)
            ))->values()
            : collect();

        $mockLibrary = $this->buildMockLibrary($user, $selectedExam, $catalogSubjects);
        $diagnosticState = $this->buildDiagnosticState($user, $mockLibrary);
        $mockAttemptHistory = $this->buildMockAttemptHistory($user, $selectedExam, 6);
        $mockCenterAttemptHistory = $this->buildMockAttemptHistoryPage($user, $selectedExam, 10, null, false);
        $campaigns = $this->buildCampaigns();
        $coinBalance = $coinWalletService->balanceFor($user);
        $latestTransaction = PaymentTransaction::query()->where('user_id', $user->id)->latest('id')->first();
        $pendingDeletionRequest = $accountDeletionService->pendingForUser($user);
        $pendingProfileUpdateVerification = $profileUpdateVerificationService->pendingForUser($user);
        $notificationFeed = $user->notificationsFeed()
            ->latest('published_at')
            ->latest('id')
            ->take(20)
            ->get(['id', 'title', 'body', 'type', 'action_url', 'is_read', 'published_at']);
        $unreadNotificationCount = $user->notificationsFeed()->where('is_read', false)->count();
        $plans = $this->buildPricingPayload($user);

        $referral = [
            'invited' => $user->referrals()->count(),
            'converted' => $user->referrals()->whereNotNull('premium_converted_at')->count(),
            'coins' => $coinBalance,
            'premium_days_earned' => $user->referrals()->with('rewards')->get()->flatMap->rewards->where('reward_type', 'premium_days')->sum('value'),
            'reward_rules' => [
                'signup_coins' => ReferralRewardService::SIGNUP_REWARD_COINS,
                'half_yearly_premium_days' => ReferralRewardService::HALF_YEARLY_PREMIUM_REWARD_DAYS,
                'yearly_premium_days' => ReferralRewardService::YEARLY_PREMIUM_REWARD_DAYS,
            ],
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
                'billing_last_synced_at' => $this->billingLastSyncedAt($user),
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
            'notifications' => $notificationFeed->values()->all(),
            'notifications_meta' => [
                'unread_count' => $unreadNotificationCount,
            ],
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
                'cta_label' => $plan === 'premium' ? 'Plan History' : 'Upgrade Plan',
            ],
            'referral' => $referral,
            'platform' => [
                'branding' => $platformSettings->publicBranding(),
                'vini' => [
                    'enabled' => (bool) config('vini.enabled', true),
                ],
                'onesignal' => [
                    'enabled' => (bool) config('services.onesignal.enabled')
                        && filled((string) config('services.onesignal.app_id')),
                    'app_id' => filled((string) config('services.onesignal.app_id'))
                        ? (string) config('services.onesignal.app_id')
                        : null,
                ],
                'jobs_alerts' => [
                    'enabled' => (bool) config('jobs_alerts.enabled'),
                    'mobile_push_enabled' => (bool) config('jobs_alerts.mobile_push_enabled'),
                    'manage_url' => route('jobs.alerts.manage'),
                ],
            ],
            'ui' => [
                'home' => [
                    'banners' => $this->buildHomeBanners($user, $recommendation, $mockLibrary, $selectedExam, $catalogSubjects, $diagnosticState, $freeModeExperience, $ongoingSession, $notificationFeed, $readiness, $platform),
                    'exam_categories' => $this->buildExamCategories(
                        $user,
                        HomeExamCategory::query()
                            ->with('exam')
                            ->orderByRaw("CASE state WHEN 'current' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")
                            ->orderBy('id')
                            ->get()
                    ),
                ],
                'mentor' => $this->buildMentorUi($catalogSubjects, $subjectPerformance, $user, $diagnosticState, $selectedExam),
                'mock_center' => $this->buildMockCenterUi(
                    $user,
                    $selectedExam,
                    $catalogSubjects,
                    $mockLibrary,
                    $mockCenterAttemptHistory['items'],
                    $mockCenterAttemptHistory['pagination'],
                ),
                'trial_experience' => $this->buildTrialExperienceUi($user, $diagnosticState),
                'free_mode_experience' => $freeModeExperience,
            ],
        ];
    }

    public function shell(User $user, string $platform = 'web'): array
    {
        $planService = app(PlanService::class);
        $platformSettings = app(PlatformSettingsService::class);
        $accountDeletionService = app(AccountDeletionService::class);
        $profileUpdateVerificationService = app(ProfileUpdateVerificationService::class);
        $context = $this->buildCatalogContext($user);
        $plan = $planService->syncUserPlan($user);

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
                'preferred_language' => $user->preferred_language,
                'referral_code' => $user->referral_code,
                'target_exam_date' => optional($user->target_exam_date)->toDateString(),
                'premium_ends_at' => optional($user->premium_ends_at)->toDateString(),
                'trial_ends_at' => optional($user->trial_ends_at)->toDateString(),
                'billing_last_synced_at' => $this->billingLastSyncedAt($user),
                'selected_exam_id' => $context['selected_exam']?->id,
                'selected_exam' => $context['selected_exam'] ? [
                    'id' => $context['selected_exam']->id,
                    'name' => $context['selected_exam']->name,
                ] : null,
                'account_deletion_request' => $accountDeletionService->payload($accountDeletionService->pendingForUser($user)),
                'profile_update_verification' => $profileUpdateVerificationService->payload($profileUpdateVerificationService->pendingForUser($user)),
            ],
            'catalog' => [
                'exam_id' => $context['selected_exam']?->id,
                'exams' => $context['exams']->map(fn ($exam) => [
                    'id' => $exam->id,
                    'name' => $exam->name,
                    'subjects_count' => (int) ($exam->subjects_count ?? 0),
                    'questions_count' => (int) ($context['exam_question_counts'][$exam->id] ?? 0),
                ])->values()->all(),
            ],
            'notifications_meta' => [
                'unread_count' => $user->notificationsFeed()->where('is_read', false)->count(),
            ],
            'upgrade' => [
                'manage_url' => route('billing.plans'),
                'cta_label' => $plan === 'premium' ? 'Plan History' : 'Upgrade Plan',
            ],
            'feature_flags' => [
                'vini_enabled' => (bool) config('vini.enabled', true),
                'jobs_alerts_enabled' => (bool) config('jobs_alerts.enabled'),
                'alternative_billing_enabled' => (bool) config('alternative_billing.enabled'),
            ],
            'platform' => [
                'branding' => $platformSettings->publicBranding(),
                'vini' => [
                    'enabled' => (bool) config('vini.enabled', true),
                ],
                'onesignal' => [
                    'enabled' => (bool) config('services.onesignal.enabled')
                        && filled((string) config('services.onesignal.app_id')),
                    'app_id' => filled((string) config('services.onesignal.app_id'))
                        ? (string) config('services.onesignal.app_id')
                        : null,
                ],
                'jobs_alerts' => [
                    'enabled' => (bool) config('jobs_alerts.enabled'),
                    'mobile_push_enabled' => (bool) config('jobs_alerts.mobile_push_enabled'),
                    'manage_url' => route('jobs.alerts.manage'),
                ],
            ],
        ];
    }

    public function catalog(User $user): array
    {
        $context = $this->buildCatalogContext($user);

        return [
            'exam_id' => $context['selected_exam']?->id,
            'exams' => $context['exams']->map(fn ($exam) => [
                'id' => $exam->id,
                'name' => $exam->name,
                'subjects_count' => (int) ($exam->subjects_count ?? 0),
                'questions_count' => (int) ($context['exam_question_counts'][$exam->id] ?? 0),
            ])->values()->all(),
            'subjects' => $context['subjects']->values()->all(),
            'question_bank_count' => $context['selected_exam']
                ? (int) ($context['exam_question_counts'][$context['selected_exam']->id] ?? 0)
                : 0,
        ];
    }

    public function pricing(User $user): array
    {
        return [
            'plans' => $this->buildPricingPayload($user)->values()->all(),
        ];
    }

    public function mockCenter(User $user, int $historyLimit = 10, ?string $historyCursor = null): array
    {
        $context = $this->buildCatalogContext($user);
        $mockLibrary = $this->buildMockLibrary($user, $context['selected_exam'], $context['subjects']);
        $mockCenterAttemptHistory = $this->buildMockAttemptHistoryPage(
            $user,
            $context['selected_exam'],
            max(1, min(20, $historyLimit)),
            $historyCursor,
            false,
        );

        return [
            'active_attempt' => TaxonomyMockAttempt::query()
                ->with(['mockTest:id,duration_minutes'])
                ->where('user_id', $user->id)
                ->whereIn('status', ['in_progress', 'paused'])
                ->latest('updated_at')
                ->latest('id')
                ->first([
                    'id',
                    'taxonomy_mock_id',
                    'status',
                    'started_at',
                    'paused_at',
                    'submitted_at',
                    'total_paused_seconds',
                    'updated_at',
                ]),
            'mock_center' => $this->buildMockCenterUi(
                $user,
                $context['selected_exam'],
                $context['subjects'],
                $mockLibrary,
                $mockCenterAttemptHistory['items'],
                $mockCenterAttemptHistory['pagination'],
            ),
        ];
    }

    public function campaigns(): array
    {
        return $this->buildCampaigns()->values()->all();
    }

    public function billingLastSyncedAt(User $user): ?string
    {
        $transaction = PurchaseTransaction::query()
            ->where('user_id', $user->id)
            ->where('source', 'google_play')
            ->orderByDesc('last_verified_at')
            ->orderByDesc('updated_at')
            ->latest('id')
            ->first(['last_verified_at', 'updated_at']);

        return optional($transaction?->last_verified_at ?? $transaction?->updated_at)->toIso8601String();
    }

    public function homeSummarySupplement(User $user, array $summaryContext): array
    {
        $planService = app(PlanService::class);
        $platformSettings = app(PlatformSettingsService::class);
        $analyticsService = app(AnalyticsService::class);
        $coinWalletService = app(CoinWalletService::class);
        $freeModeExperienceService = app(FreeModeExperienceService::class);
        $context = $this->buildCatalogContext($user);
        $selectedExam = $context['selected_exam'];
        $catalogSubjects = $context['subjects'];
        $plan = $planService->syncUserPlan($user);
        $planRule = $planService->ruleFor($user);
        $freeModeExperience = $freeModeExperienceService->payload($user, $plan);
        $summaryRecommendation = is_array($summaryContext['recommendation'] ?? null) ? $summaryContext['recommendation'] : [];
        $summaryReadiness = is_array($summaryContext['readiness'] ?? null) ? $summaryContext['readiness'] : [];
        $summarySubjects = collect($summaryContext['subjects'] ?? [])->values();
        $ongoingSession = $user->taxonomyPracticeSessions()->where('status', 'in_progress')->latest()->first();
        $mockLibrary = $this->buildMockLibrary($user, $selectedExam, $catalogSubjects);
        $diagnosticState = $this->buildDiagnosticState($user, $mockLibrary);
        $notificationFeed = $user->notificationsFeed()
            ->latest('published_at')
            ->latest('id')
            ->take(10)
            ->get(['id', 'is_read', 'published_at']);
        $coinBalance = $coinWalletService->balanceFor($user);
        $latestTransaction = PaymentTransaction::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first(['status', 'type']);

        $referral = [
            'invited' => $user->referrals()->count(),
            'converted' => $user->referrals()->whereNotNull('premium_converted_at')->count(),
            'coins' => $coinBalance,
            'premium_days_earned' => $user->referrals()->with('rewards')->get()->flatMap->rewards->where('reward_type', 'premium_days')->sum('value'),
            'reward_rules' => [
                'signup_coins' => ReferralRewardService::SIGNUP_REWARD_COINS,
                'half_yearly_premium_days' => ReferralRewardService::HALF_YEARLY_PREMIUM_REWARD_DAYS,
                'yearly_premium_days' => ReferralRewardService::YEARLY_PREMIUM_REWARD_DAYS,
            ],
        ];

        return [
            'plan_rule' => $planRule,
            'milestones' => $analyticsService->milestones($user),
            'mock_attempt_history' => $this->buildMockAttemptHistory($user, $selectedExam, 6)->values()->all(),
            'campaigns' => $this->buildCampaigns()->values()->all(),
            'referral' => $referral,
            'wallet' => [
                'coins_balance' => $coinBalance,
                'last_transaction_status' => $latestTransaction?->status,
                'last_transaction_type' => $latestTransaction?->type,
            ],
            'ui' => [
                'home' => [
                    'banners' => $this->buildHomeBanners(
                        $user,
                        $summaryRecommendation,
                        $mockLibrary,
                        $selectedExam,
                        $catalogSubjects,
                        $diagnosticState,
                        $freeModeExperience,
                        $ongoingSession,
                        $notificationFeed,
                        $summaryReadiness
                    ),
                    'exam_categories' => $this->buildExamCategories(
                        $user,
                        HomeExamCategory::query()
                            ->with('exam')
                            ->orderByRaw("CASE state WHEN 'current' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")
                            ->orderBy('id')
                            ->get()
                    ),
                ],
                'mentor' => $this->buildMentorUi($catalogSubjects, $summarySubjects, $user, $diagnosticState, $selectedExam),
                'trial_experience' => $this->buildTrialExperienceUi($user, $diagnosticState),
                'free_mode_experience' => $freeModeExperience,
            ],
            'platform' => [
                'branding' => $platformSettings->publicBranding(),
            ],
        ];
    }

    protected function buildCatalogContext(User $user): array
    {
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

        return [
            'exams' => $taxonomyExams,
            'exam_question_counts' => $examQuestionCounts,
            'selected_exam' => $selectedExam,
            'subjects' => $catalogSubjects,
        ];
    }

    protected function buildPricingPayload(User $user): Collection
    {
        $partnerPricingService = app(PartnerPricingService::class);
        $pricingState = $partnerPricingService->pricingStateForUser($user);
        $upgradeCatalog = app(UpgradeCatalogService::class);
        $catalogPlans = $upgradeCatalog->subscriptionPlans();
        $featuredPlanSlug = $upgradeCatalog->featuredPlanSlug($catalogPlans);
        $mobileProductMap = $upgradeCatalog->googlePlayProductsByPlanSlug();
        $monthlyAiCredits = (int) app(PlatformSettingsService::class)->get('vini.premium_monthly_credits', 50);

        $plans = $this->dashboardCache->rememberPricing($pricingState, function () use (
            $catalogPlans,
            $featuredPlanSlug,
            $mobileProductMap,
            $monthlyAiCredits,
            $partnerPricingService,
            $pricingState,
            $upgradeCatalog
        ) {
            return $catalogPlans
                ->values()
                ->map(function (PricingPlan $planItem, int $index) use (
                    $partnerPricingService,
                    $pricingState,
                    $upgradeCatalog,
                    $mobileProductMap,
                    $featuredPlanSlug,
                    $monthlyAiCredits
                ) {
                    $pricing = $partnerPricingService->websitePriceForPlan($planItem, $pricingState);
                    $mobileProduct = $mobileProductMap[$planItem->slug] ?? null;
                    $isFeatured = $planItem->slug === $featuredPlanSlug;

                    return [
                        'id' => $planItem->id,
                        'slug' => $planItem->slug,
                        'name' => $planItem->name,
                        'display_title' => $planItem->name,
                        'price' => $planItem->price,
                        'discount_price' => $planItem->discount_price,
                        'mrp_price' => $pricing['base_amount'] ?? $planItem->price,
                        'standard_price' => $pricing['standard_amount'] ?? ($planItem->discount_price ?? $planItem->price),
                        'referral_price' => $pricing['referral_amount'] ?? ($planItem->discount_price ?? $planItem->price),
                        'current_price' => $pricing['final_amount'] ?? ($planItem->discount_price ?? $planItem->price),
                        'pricing_rule' => $pricing['rule'] ?? 'standard_price',
                        'pricing_source' => $pricing['source'] ?? 'default_discount',
                        'billing_cycle' => $planItem->billing_cycle,
                        'billing_cycle_label' => $planItem->billingCycleLabel(),
                        'duration_days' => $planItem->duration_days,
                        'duration_label' => $planItem->durationLabel(),
                        'period_label' => $upgradeCatalog->periodLabel($planItem),
                        'features' => $planItem->features ?? [],
                        'monthly_ai_credits' => $monthlyAiCredits,
                        'badge_label' => $isFeatured ? 'Best Value' : ($index === 0 ? 'Popular Choice' : null),
                        'highlight_theme' => $isFeatured ? 'orange' : 'violet',
                        'is_featured' => $isFeatured,
                        'google_play_product_id' => $mobileProduct['product_id'] ?? null,
                        'cashfree_subscription_type' => $mobileProduct['external_subscription_type'] ?? null,
                        'google_play_subscription_type' => $mobileProduct['google_play_subscription_type'] ?? 'AUTO_RENEWING',
                        'mobile_purchase_supported' => $mobileProduct !== null,
                        'website_upgrade_url' => route('billing.plans'),
                    ];
                })
                ->values()
                ->all();
        });

        return collect($plans);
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

        return $this->dashboardCache->rememberCatalogQuestionCounts($examIds->all(), function () use ($examIds) {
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
        });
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
        $aiMockGenerationService = app(AiMockGenerationService::class);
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
            ->filter(fn (TaxonomyMock $mock) => $aiMockGenerationService->canUserAccessMock($user, $mock))
            ->map(function (TaxonomyMock $mock) use ($subjectNameMap, $activeAttempts, $completedAttempts, $submittedAttemptCounts, $submittedAttemptWindows) {
                $aiMockGenerationService = app(AiMockGenerationService::class);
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
                $category = $isPyq
                    ? 'pyq'
                    : (in_array((string) $mock->mock_type, ['full', 'expert'], true) ? 'full' : 'sectional');
                $categoryLabel = match ($mock->mock_type) {
                    'full' => 'Full Mock',
                    'expert' => 'Expert Mock',
                    'subject' => 'Subject Mock',
                    'topic' => 'Topic Mock',
                    'pyq' => 'PYQ Mock',
                    default => ucfirst($mock->mock_type),
                };

                $isAiGenerated = $aiMockGenerationService->isAiGeneratedMock($mock);
                $aiSequence = $aiMockGenerationService->aiSequence($mock);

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
                    'is_ai_generated' => $isAiGenerated,
                    'ai_mock_sequence' => $aiSequence,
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
        return $this->buildMockAttemptHistoryPage(
            $user,
            $selectedExam,
            $limit ?? 6,
            null,
            $perMockLimit,
        )['items'];
    }

    protected function buildMockAttemptHistoryPage(
        User $user,
        ?TaxonomyExam $selectedExam,
        int $limit = 10,
        ?string $cursor = null,
        bool $perMockLimit = false
    ): array {
        $attempts = TaxonomyMockAttempt::query()
            ->with('mockTest')
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->when($selectedExam, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $selectedExam->id)))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get()
            ->values();

        $this->primePublishedMockStandings($attempts);

        $attempts = TaxonomyMockAttempt::query()
            ->with('mockTest')
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->when($selectedExam, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $selectedExam->id)))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get()
            ->values();

        $submittedAttemptCounts = $attempts
            ->groupBy('taxonomy_mock_id')
            ->map(fn (Collection $group) => $group->count());
        $visibleAttempts = $perMockLimit
            ? $this->limitMockAttemptsPerMock($attempts, 2, true)
            : $attempts->values();
        $attemptMeta = $this->buildMockAttemptMetaMap($visibleAttempts, $submittedAttemptCounts);
        $normalizedLimit = max(1, min(20, $limit));
        $offset = $this->decodeOffsetCursor($cursor);
        $window = $visibleAttempts->slice($offset, $normalizedLimit)->values();
        $nextOffset = $offset + $window->count();
        $hasMore = $nextOffset < $visibleAttempts->count();

        return [
            'items' => $this->serializeMockAttemptHistoryItems($window, $attemptMeta, $visibleAttempts, $offset),
            'pagination' => [
                'limit' => $normalizedLimit,
                'has_more' => $hasMore,
                'next_cursor' => $hasMore ? $this->encodeOffsetCursor($nextOffset) : null,
                'total_visible' => $visibleAttempts->count(),
            ],
        ];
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

        return in_array($mockType, ['full', 'expert', 'pyq'], true) ? $mockType : null;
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
        return collect($this->dashboardCache->rememberCampaigns(function () {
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
                ->values()
                ->all();
        }));
    }

    protected function buildCatalogSubjectsForExam(TaxonomyExam $selectedExam): array
    {
        $selectedExam->load([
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

        return collect($selectedExam->subjects ?? [])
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
            ->values()
            ->all();
    }

    protected function buildHomeBanners(
        User $user,
        array $recommendation,
        Collection $mockLibrary,
        ?TaxonomyExam $selectedExam,
        Collection $catalogSubjects,
        array $diagnosticState,
        array $freeModeExperience,
        $ongoingSession,
        Collection $notificationFeed,
        array $readiness,
        string $platform = 'web'
    ): array {
        $homeBannerService = app(HomeBannerService::class);
        $homeBannerContext = $this->buildHomeBannerContext(
            $user,
            $recommendation,
            $mockLibrary,
            $selectedExam,
            $catalogSubjects,
            $diagnosticState,
            $freeModeExperience,
            $ongoingSession,
            $notificationFeed,
            $readiness
        );

        $managedBanners = $homeBannerService->resolveForUser($user, [
            'selected_exam_id' => $selectedExam?->id,
            'mentor_locked' => (bool) ($diagnosticState['mentor_locked'] ?? false),
            'free_mode' => (bool) ($freeModeExperience['enabled'] ?? false),
            'has_ongoing_mock' => $mockLibrary->contains(fn (array $item) => ($item['action_type'] ?? null) === 'resume_mock'),
            'has_submitted_mock' => $mockLibrary->contains(fn (array $item) => ($item['action_type'] ?? null) === 'submitted_mock'),
            'has_ongoing_practice' => $ongoingSession !== null,
            'subject_count' => $catalogSubjects->count(),
            'unread_notification_count' => $notificationFeed->where('is_read', false)->count(),
            'readiness_score' => (int) ($readiness['score'] ?? 0),
        ], $platform);

        $defaultBanners = $this->buildDefaultStateHomeBanners($homeBannerContext);
        $limit = max(1, min(8, (int) ($homeBannerService->settings()['limit'] ?? 4)));

        return collect($managedBanners)
            ->concat($defaultBanners)
            ->map(fn (array $banner) => $this->sanitizeHomeBanner($banner, $homeBannerContext))
            ->filter()
            ->unique(fn (array $banner) => (string) ($banner['id'] ?? 'banner-'.md5(json_encode($banner))))
            ->take($limit)
            ->values()
            ->all();
    }

    protected function buildHomeBannerContext(
        User $user,
        array $recommendation,
        Collection $mockLibrary,
        ?TaxonomyExam $selectedExam,
        Collection $catalogSubjects,
        array $diagnosticState,
        array $freeModeExperience,
        mixed $ongoingSession,
        Collection $notificationFeed,
        array $readiness
    ): array {
        $prioritizedFullMocks = $this->prioritizeFullMocks($mockLibrary);
        $resumeMock = $prioritizedFullMocks->first(fn (array $item) => ($item['action_type'] ?? null) === 'resume_mock');
        $submittedMock = $prioritizedFullMocks->first(fn (array $item) => ($item['action_type'] ?? null) === 'submitted_mock');
        $firstMock = $prioritizedFullMocks->first();
        $subjectCount = $catalogSubjects->count();
        $unreadCount = $notificationFeed->where('is_read', false)->count();
        $readinessScore = (int) ($readiness['score'] ?? 0);
        $readinessBand = $readinessScore >= 70
            ? 'high_readiness'
            : ($readinessScore >= 40 ? 'medium_readiness' : 'low_readiness');
        $freeHomeBanner = is_array($freeModeExperience['home_banner'] ?? null) ? $freeModeExperience['home_banner'] : null;
        $freeHomePrimary = is_array($freeModeExperience['home']['primary_cta'] ?? null) ? $freeModeExperience['home']['primary_cta'] : null;
        $freePracticePayload = is_array($freeHomePrimary['payload'] ?? null)
            ? $freeHomePrimary['payload']
            : (is_array($freeHomeBanner['payload'] ?? null) ? $freeHomeBanner['payload'] : null);
        $freeUpgradeNotice = (string) ($freeModeExperience['upgrade_notice'] ?? '');

        return [
            'plan_type' => strtolower(trim((string) ($user->plan_type ?? ''))),
            'mentor_locked' => (bool) ($diagnosticState['mentor_locked'] ?? false),
            'mentor_unlocked' => (bool) ($diagnosticState['completed'] ?? false),
            'diagnostic_card' => is_array($diagnosticState['card'] ?? null) ? $diagnosticState['card'] : null,
            'free_mode' => (bool) ($freeModeExperience['enabled'] ?? false),
            'free_home_banner' => $freeHomeBanner,
            'free_practice_payload' => $freePracticePayload,
            'free_upgrade_notice' => $freeUpgradeNotice,
            'resume_mock' => $resumeMock,
            'submitted_mock' => $submittedMock,
            'first_mock' => $firstMock,
            'has_ongoing_mock' => $resumeMock !== null,
            'has_submitted_mock' => $submittedMock !== null,
            'has_ongoing_practice' => $ongoingSession !== null,
            'ongoing_practice_session_id' => $ongoingSession?->id,
            'selected_exam' => $selectedExam,
            'selected_exam_name' => $selectedExam?->name ?: 'Choose your exam',
            'subject_count' => $subjectCount,
            'no_subjects' => $subjectCount <= 0,
            'unread_notification_count' => $unreadCount,
            'has_notifications' => $unreadCount > 0,
            'readiness_score' => $readinessScore,
            'readiness_band' => $readinessBand,
            'recommendation' => $recommendation,
        ];
    }

    protected function buildDefaultStateHomeBanners(array $context): array
    {
        $recommendation = is_array($context['recommendation'] ?? null) ? $context['recommendation'] : [];
        $focusValue = trim((string) ($recommendation['topic'] ?? $recommendation['action_label'] ?? 'Next Best Step'));
        $readinessScore = (int) ($context['readiness_score'] ?? 0);
        $unreadCount = (int) ($context['unread_notification_count'] ?? 0);
        $subjectCount = (int) ($context['subject_count'] ?? 0);
        $trialUnlocked = ($context['plan_type'] ?? '') === 'trial' && ! ($context['mentor_locked'] ?? false);

        $candidates = collect([
            ($context['mentor_locked'] ?? false) && ! empty($context['diagnostic_card']) ? [
                'id' => 'state-mentor-locked',
                'priority' => 1000,
                'eyebrow' => 'Unlock AI Mentor',
                'title' => (string) (($context['diagnostic_card']['title'] ?? '') ?: 'Complete 1 Mock to Unlock Mentor'),
                'subtitle' => $this->mentorUnlockRuleText(),
                'cta' => (string) (($context['diagnostic_card']['cta_label'] ?? '') ?: 'Open Mock'),
                'tone' => 'orange',
                'image_url' => null,
                'action_type' => (string) (($context['diagnostic_card']['action_type'] ?? '') ?: 'mock_center'),
                'payload' => is_array($context['diagnostic_card']['payload'] ?? null) ? $context['diagnostic_card']['payload'] : [],
                'focus_value' => '1 mock required',
                'trend_value' => 'Mentor locked',
            ] : null,
            ($context['has_ongoing_mock'] ?? false) && ! empty($context['resume_mock']) ? [
                'id' => 'state-resume-mock',
                'priority' => 940,
                'eyebrow' => 'Mock In Progress',
                'title' => (string) (($context['resume_mock']['title'] ?? '') ?: 'Resume your full mock'),
                'subtitle' => 'Jahan chhoda tha wahi se continue karo aur result unlock karo.',
                'cta' => 'Resume Test',
                'tone' => 'blue',
                'image_url' => null,
                'action_type' => 'resume_mock',
                'payload' => is_array($context['resume_mock']['payload'] ?? null) ? $context['resume_mock']['payload'] : [],
                'focus_value' => 'Pending mock',
                'trend_value' => 'Resume now',
            ] : null,
            ($context['has_ongoing_practice'] ?? false) && filled($context['ongoing_practice_session_id'] ?? null) ? [
                'id' => 'state-resume-practice',
                'priority' => 900,
                'eyebrow' => 'Practice Paused',
                'title' => 'Resume your guided practice set',
                'subtitle' => 'Momentum break mat hone do. Last practice session ko complete karo.',
                'cta' => 'Resume Practice',
                'tone' => 'violet',
                'image_url' => null,
                'action_type' => 'practice_resume',
                'payload' => ['session_id' => $context['ongoing_practice_session_id']],
                'focus_value' => 'Pending practice',
                'trend_value' => 'Continue',
            ] : null,
            ($context['free_mode'] ?? false) ? [
                'id' => 'state-free-mode',
                'priority' => 860,
                'eyebrow' => (string) (($context['free_home_banner']['eyebrow'] ?? '') ?: 'Free Mode'),
                'title' => (string) (($context['free_home_banner']['title'] ?? '') ?: 'Your 2-day trial has ended'),
                'subtitle' => (string) (($context['free_home_banner']['subtitle'] ?? '') ?: 'Keep practicing for free while your progress stays safe.'),
                'cta' => (string) (($context['free_home_banner']['cta'] ?? '') ?: (($context['free_practice_payload'] ?? null) ? 'Start Free Practice' : 'Upgrade Plan')),
                'tone' => (string) (($context['free_home_banner']['tone'] ?? '') ?: 'green'),
                'image_url' => $context['free_home_banner']['image_url'] ?? null,
                'action_type' => (string) (($context['free_home_banner']['action_type'] ?? '') ?: (($context['free_practice_payload'] ?? null) ? 'practice' : 'profile')),
                'payload' => is_array($context['free_home_banner']['payload'] ?? null) ? $context['free_home_banner']['payload'] : (($context['free_practice_payload'] ?? null) ?: ['notice' => $context['free_upgrade_notice']]),
                'focus_value' => '10 Q / Day',
                'trend_value' => '1 mock / week',
            ] : null,
            ($context['has_submitted_mock'] ?? false) && ! empty($context['submitted_mock']) ? [
                'id' => 'state-submitted-mock',
                'priority' => 820,
                'eyebrow' => 'Result Ready',
                'title' => (string) (($context['submitted_mock']['title'] ?? '') ?: 'Your mock result is ready'),
                'subtitle' => 'Analysis kholo aur weak areas par targeted improvement start karo.',
                'cta' => 'Analyse Result',
                'tone' => 'green',
                'image_url' => null,
                'action_type' => 'submitted_mock',
                'payload' => is_array($context['submitted_mock']['payload'] ?? null) ? $context['submitted_mock']['payload'] : [],
                'focus_value' => $focusValue,
                'trend_value' => 'Review now',
            ] : null,
            ($context['no_subjects'] ?? false) ? [
                'id' => 'state-no-subjects',
                'priority' => 780,
                'eyebrow' => 'Setup Needed',
                'title' => 'Complete your exam setup',
                'subtitle' => 'Exam select karte hi personalized subjects, mocks, aur AI recommendations unlock ho jayenge.',
                'cta' => 'Complete Profile',
                'tone' => 'violet',
                'image_url' => null,
                'action_type' => 'profile',
                'payload' => ['notice' => 'Select your exam first to unlock personalized practice and mocks.'],
                'focus_value' => 'Exam mapping',
                'trend_value' => 'Required',
            ] : null,
            ($context['has_notifications'] ?? false) ? [
                'id' => 'state-notifications',
                'priority' => 740,
                'eyebrow' => 'New Updates',
                'title' => $unreadCount === 1 ? '1 new update is waiting' : $unreadCount.' new updates are waiting',
                'subtitle' => 'Exam alerts, community replies, aur important reminders check karo.',
                'cta' => 'View Updates',
                'tone' => 'blue',
                'image_url' => null,
                'action_type' => 'notifications',
                'payload' => ['count' => $unreadCount],
                'focus_value' => 'Inbox',
                'trend_value' => 'Unread',
            ] : null,
            ($context['readiness_band'] ?? null) === 'low_readiness' ? [
                'id' => 'state-low-readiness',
                'priority' => 700,
                'eyebrow' => 'Recovery Plan',
                'title' => (string) (($recommendation['title'] ?? '') ?: 'AI recovery practice is ready'),
                'subtitle' => 'Weakest areas se start karo aur accuracy ko stable banao.',
                'cta' => 'Improve Now',
                'tone' => 'orange',
                'image_url' => null,
                'action_type' => (string) (($recommendation['action_type'] ?? '') ?: 'practice'),
                'payload' => is_array($recommendation['payload'] ?? null) ? $recommendation['payload'] : [],
                'focus_value' => $focusValue,
                'trend_value' => 'Low readiness',
            ] : null,
            ($context['readiness_band'] ?? null) === 'medium_readiness' ? [
                'id' => 'state-medium-readiness',
                'priority' => 660,
                'eyebrow' => 'On Track',
                'title' => (string) (($recommendation['title'] ?? '') ?: 'Keep building your momentum'),
                'subtitle' => 'Consistency aur focused practice tumhe strong zone me le ja sakti hai.',
                'cta' => 'Continue Practice',
                'tone' => 'blue',
                'image_url' => null,
                'action_type' => (string) (($recommendation['action_type'] ?? '') ?: 'practice'),
                'payload' => is_array($recommendation['payload'] ?? null) ? $recommendation['payload'] : [],
                'focus_value' => $focusValue,
                'trend_value' => 'Readiness '.$readinessScore.'%',
            ] : null,
            ($context['readiness_band'] ?? null) === 'high_readiness' ? [
                'id' => 'state-high-readiness',
                'priority' => 620,
                'eyebrow' => 'Strong Readiness',
                'title' => ! empty($context['first_mock']) ? 'You are ready for a full mock' : 'You are building strong exam readiness',
                'subtitle' => ! empty($context['first_mock'])
                    ? 'Ab performance ko mock environment me test karo.'
                    : 'Consistency maintain rakho aur next challenge lo.',
                'cta' => ! empty($context['first_mock']) ? $this->mockPrimaryCtaLabel($context['first_mock']) : 'Keep Improving',
                'tone' => 'green',
                'image_url' => null,
                'action_type' => ! empty($context['first_mock']) ? (string) (($context['first_mock']['action_type'] ?? '') ?: 'mock_center') : (string) (($recommendation['action_type'] ?? '') ?: 'practice'),
                'payload' => ! empty($context['first_mock'])
                    ? (is_array($context['first_mock']['payload'] ?? null) ? $context['first_mock']['payload'] : [])
                    : (is_array($recommendation['payload'] ?? null) ? $recommendation['payload'] : []),
                'focus_value' => 'Readiness '.$readinessScore.'%',
                'trend_value' => 'Exam ready',
            ] : null,
            $trialUnlocked ? [
                'id' => 'state-trial',
                'priority' => 580,
                'eyebrow' => 'Trial Active',
                'title' => 'Use your trial while premium tools are live',
                'subtitle' => 'AI mentor, smart practice, aur full test library ka maximum use karo.',
                'cta' => 'Use Mentor Now',
                'tone' => 'violet',
                'image_url' => null,
                'action_type' => (string) (($recommendation['action_type'] ?? '') ?: 'practice'),
                'payload' => is_array($recommendation['payload'] ?? null) ? $recommendation['payload'] : [],
                'focus_value' => $focusValue,
                'trend_value' => 'Trial active',
            ] : null,
            ($context['plan_type'] ?? '') === 'premium' ? [
                'id' => 'state-premium',
                'priority' => 540,
                'eyebrow' => 'Premium Active',
                'title' => (string) (($recommendation['title'] ?? '') ?: 'AI Mentor is ready for today'),
                'subtitle' => 'Personalized practice, smart revision, aur full mock access abhi available hai.',
                'cta' => 'Continue Prep',
                'tone' => 'violet',
                'image_url' => null,
                'action_type' => (string) (($recommendation['action_type'] ?? '') ?: 'practice'),
                'payload' => is_array($recommendation['payload'] ?? null) ? $recommendation['payload'] : [],
                'focus_value' => $focusValue,
                'trend_value' => 'Premium',
            ] : null,
            ! empty($context['first_mock']) ? [
                'id' => 'state-generic-mock',
                'priority' => (($context['first_mock']['action_type'] ?? null) === 'mock') ? 840 : 320,
                'eyebrow' => 'Live from your library',
                'title' => (string) (($context['first_mock']['title'] ?? '') ?: 'Full mock ready'),
                'subtitle' => trim(((string) ($context['first_mock']['meta'] ?? '')).' with '.((string) ($context['first_mock']['difficulty'] ?? 'adaptive')).' difficulty.'),
                'cta' => $this->mockPrimaryCtaLabel($context['first_mock']),
                'tone' => 'blue',
                'image_url' => null,
                'action_type' => (string) (($context['first_mock']['action_type'] ?? '') ?: 'mock_center'),
                'payload' => is_array($context['first_mock']['payload'] ?? null) ? $context['first_mock']['payload'] : [],
                'focus_value' => $focusValue,
                'trend_value' => 'Mock ready',
            ] : null,
            [
                'id' => 'state-generic-exam',
                'priority' => 260,
                'eyebrow' => 'Active Exam',
                'title' => (string) ($context['selected_exam_name'] ?? 'Choose your exam'),
                'subtitle' => $subjectCount > 0
                    ? $subjectCount.' subjects mapped and ready for study.'
                    : 'No active subject mapping available yet.',
                'cta' => 'Explore',
                'tone' => 'violet',
                'image_url' => null,
                'action_type' => 'mock_center',
                'payload' => [],
                'focus_value' => $focusValue,
                'trend_value' => 'Building',
            ],
        ]);

        return $candidates
            ->filter()
            ->sortByDesc('priority')
            ->values()
            ->all();
    }

    protected function sanitizeHomeBanner(array $banner, array $context): ?array
    {
        $title = trim((string) ($banner['title'] ?? ''));
        if ($title === '') {
            return null;
        }

        $actionType = strtolower(trim((string) ($banner['action_type'] ?? 'mock_center')));
        $payload = is_array($banner['payload'] ?? null) ? $banner['payload'] : [];
        $cta = trim((string) ($banner['cta'] ?? 'Explore')) ?: 'Explore';

        if (($context['mentor_locked'] ?? false) && ! $this->isMentorLockedBannerActionAllowed($actionType)) {
            ['action_type' => $actionType, 'payload' => $payload, 'cta' => $cta] = $this->mentorLockedFallbackAction($context);
        } elseif (($context['no_subjects'] ?? false) && ! in_array($actionType, ['profile', 'notifications'], true)) {
            ['action_type' => $actionType, 'payload' => $payload, 'cta' => $cta] = $this->noSubjectsFallbackAction();
        } elseif (($context['free_mode'] ?? false) && ! $this->isFreeModeBannerActionAllowed($actionType, $payload, $context)) {
            ['action_type' => $actionType, 'payload' => $payload, 'cta' => $cta] = $this->freeModeFallbackAction($context);
        }

        return [
            'id' => trim((string) ($banner['id'] ?? Str::slug($title))),
            'image_only' => (bool) ($banner['image_only'] ?? false),
            'eyebrow' => trim((string) ($banner['eyebrow'] ?? 'Active Exam')) ?: 'Active Exam',
            'title' => $title,
            'subtitle' => trim((string) ($banner['subtitle'] ?? '')) ?: 'Keep moving with the next best action for your prep.',
            'cta' => $cta,
            'tone' => trim((string) ($banner['tone'] ?? 'violet')) ?: 'violet',
            'image_url' => $banner['image_url'] ?? null,
            'action_type' => $actionType,
            'payload' => $payload,
            'focus_value' => trim((string) ($banner['focus_value'] ?? '')),
            'trend_value' => trim((string) ($banner['trend_value'] ?? '')),
        ];
    }

    protected function isMentorLockedBannerActionAllowed(string $actionType): bool
    {
        return in_array($actionType, ['mock', 'resume_mock', 'submitted_mock', 'mock_center', 'profile', 'notifications'], true);
    }

    protected function mentorLockedFallbackAction(array $context): array
    {
        $diagnosticCard = is_array($context['diagnostic_card'] ?? null) ? $context['diagnostic_card'] : null;

        if ($diagnosticCard) {
            return [
                'action_type' => (string) (($diagnosticCard['action_type'] ?? '') ?: 'mock_center'),
                'payload' => is_array($diagnosticCard['payload'] ?? null) ? $diagnosticCard['payload'] : [],
                'cta' => (string) (($diagnosticCard['cta_label'] ?? '') ?: 'Open Mock'),
            ];
        }

        return [
            'action_type' => 'mock_center',
            'payload' => [],
            'cta' => 'Open Mock Center',
        ];
    }

    protected function isFreeModeBannerActionAllowed(string $actionType, array $payload, array $context): bool
    {
        if (in_array($actionType, ['mock', 'resume_mock', 'submitted_mock', 'mock_center', 'profile', 'notifications'], true)) {
            return true;
        }

        if ($actionType === 'practice') {
            $freePayload = is_array($context['free_practice_payload'] ?? null) ? $context['free_practice_payload'] : null;

            return $freePayload !== null && $payload === $freePayload;
        }

        return false;
    }

    protected function freeModeFallbackAction(array $context): array
    {
        $freePayload = is_array($context['free_practice_payload'] ?? null) ? $context['free_practice_payload'] : null;
        $upgradeNotice = (string) ($context['free_upgrade_notice'] ?? '');

        if (! ($context['no_subjects'] ?? false) && $freePayload !== null) {
            return [
                'action_type' => 'practice',
                'payload' => $freePayload,
                'cta' => 'Start Free Practice',
            ];
        }

        return [
            'action_type' => 'profile',
            'payload' => ['notice' => $upgradeNotice ?: 'Upgrade your plan to unlock more practice options.'],
            'cta' => ($context['no_subjects'] ?? false) ? 'Complete Profile' : 'Upgrade Plan',
        ];
    }

    protected function noSubjectsFallbackAction(): array
    {
        return [
            'action_type' => 'profile',
            'payload' => ['notice' => 'Select your exam first to unlock personalized practice and mocks.'],
            'cta' => 'Complete Profile',
        ];
    }

    protected function buildExamCategories(User $user, Collection $categories): array
    {
        $currentExamId = $this->examCatalogBridge->resolveTaxonomyExamId($user->selected_exam_id);

        if ($categories->isEmpty()) {
            $fallbackExams = TaxonomyExam::query()
                ->where('is_active', true)
                ->withCount('subjects')
                ->orderBy('name')
                ->get();
            $fallbackQuestionCounts = $this->questionCountMapForExams($fallbackExams);

            return $fallbackExams
                ->map(function (TaxonomyExam $exam, int $index) use ($currentExamId, $fallbackQuestionCounts) {
                    $isCurrent = $currentExamId !== null && (int) $exam->id === (int) $currentExamId;
                    $subjectCount = (int) ($exam->subjects_count ?? 0);
                    $questionCount = (int) ($fallbackQuestionCounts[$exam->id] ?? 0);

                    return [
                        'id' => sprintf('fallback-exam-%d', $exam->id),
                        'title' => $exam->name ?: 'Exam Category',
                        'subtitle' => trim(sprintf(
                            '%s%s',
                            $subjectCount > 0 ? sprintf('%d subjects', $subjectCount) : 'Exam available',
                            $questionCount > 0 ? sprintf(' • %d questions', $questionCount) : ''
                        )),
                        'description' => '',
                        'status' => $isCurrent ? 'Current Exam' : 'Active Exam',
                        'tone' => $isCurrent ? 'current' : 'active',
                        'active' => true,
                        'is_current' => $isCurrent,
                        'exam_id' => (int) $exam->id,
                        'exam_name' => $exam->name,
                        'exam_slug' => $exam->slug,
                        'cta_label' => $isCurrent ? null : 'Change Now',
                        'action_type' => $isCurrent ? 'none' : 'switch_exam',
                        'payload' => $isCurrent ? null : [
                            'selected_exam_id' => (int) $exam->id,
                            'selected_exam_name' => $exam->name,
                            'selected_exam_slug' => $exam->slug,
                        ],
                        'subject_count' => $subjectCount,
                        'question_count' => $questionCount,
                        'logo_url' => null,
                        '_sort_priority' => $isCurrent ? 0 : 1,
                        '_index' => $index,
                    ];
                })
                ->sort(function (array $left, array $right) {
                    $leftTuple = [
                        (int) ($left['_sort_priority'] ?? 9),
                        (int) ($left['_index'] ?? 0),
                    ];
                    $rightTuple = [
                        (int) ($right['_sort_priority'] ?? 9),
                        (int) ($right['_index'] ?? 0),
                    ];

                    return $leftTuple <=> $rightTuple;
                })
                ->map(function (array $card) {
                    unset($card['_sort_priority'], $card['_index']);

                    return $card;
                })
                ->values()
                ->all();
        }

        $cards = $categories
            ->values()
            ->map(function (HomeExamCategory $category, int $index) {
                $linkedExam = $category->exam;
                $linkedExamId = $linkedExam?->id ? (int) $linkedExam->id : null;
                $hasLinkedExam = $linkedExamId !== null;
                $state = (string) ($category->state ?: 'coming');
                $title = trim((string) $category->name);
                $subtitle = trim((string) ($category->subtitle ?: ''));

                return [
                    '_index' => $index,
                    '_state' => $state,
                    'id' => $category->id,
                    'title' => $title !== '' ? $title : 'Exam Category',
                    'subtitle' => $subtitle,
                    'description' => '',
                    'status' => 'Coming Soon',
                    'tone' => 'coming',
                    'active' => false,
                    'is_current' => false,
                    'exam_id' => $linkedExamId,
                    'exam_name' => $linkedExam?->name,
                    'exam_slug' => $linkedExam?->slug,
                    'cta_label' => null,
                    'action_type' => 'none',
                    'payload' => null,
                    'subject_count' => 0,
                    'question_count' => 0,
                    'logo_url' => $this->assetUrl($category->logoUrl()),
                ];
            })
            ->values();

        $hasSelectedLinkedCategory = $currentExamId !== null && $cards->contains(function (array $card) use ($currentExamId) {
            return (int) ($card['exam_id'] ?? 0) === $currentExamId && ($card['_state'] ?? 'coming') !== 'coming';
        });

        return $cards
            ->map(function (array $card) use ($currentExamId, $hasSelectedLinkedCategory) {
                $state = (string) ($card['_state'] ?? 'coming');
                $hasLinkedExam = $card['exam_id'] !== null;
                $isSelectedExamCard = $currentExamId !== null
                    && $hasLinkedExam
                    && (int) $card['exam_id'] === $currentExamId
                    && $state !== 'coming';

                if ($isSelectedExamCard) {
                    $tone = 'current';
                    $status = 'Current Exam';
                    $isCurrent = true;
                    $isActive = true;
                } elseif ($state === 'coming') {
                    $tone = 'coming';
                    $status = 'Coming Soon';
                    $isCurrent = false;
                    $isActive = false;
                } elseif ($hasSelectedLinkedCategory) {
                    $tone = 'active';
                    $status = 'Active Exam';
                    $isCurrent = false;
                    $isActive = true;
                } else {
                    $tone = $state === 'current' ? 'current' : 'active';
                    $status = $tone === 'current' ? 'Current Exam' : 'Active Exam';
                    $isCurrent = $tone === 'current';
                    $isActive = true;
                }

                $subtitleFallback = $tone === 'current'
                    ? 'Your current preparation track'
                    : ($tone === 'active'
                        ? 'Available exam category'
                        : 'Category coming soon');

                $card['subtitle'] = trim((string) ($card['subtitle'] ?? '')) !== ''
                    ? $card['subtitle']
                    : $subtitleFallback;
                $card['status'] = $status;
                $card['tone'] = $tone;
                $card['active'] = $isActive;
                $card['is_current'] = $isCurrent;
                $card['cta_label'] = $hasLinkedExam && $tone === 'active' ? 'Change Now' : null;
                $card['action_type'] = $hasLinkedExam && $tone === 'active' ? 'switch_exam' : 'none';
                $card['payload'] = $hasLinkedExam && $tone === 'active' ? [
                    'selected_exam_id' => $card['exam_id'],
                    'selected_exam_name' => $card['exam_name'],
                    'selected_exam_slug' => $card['exam_slug'],
                ] : null;
                $card['_sort_priority'] = $isSelectedExamCard
                    ? 0
                    : ($tone === 'current' ? 1 : ($tone === 'active' ? 2 : 3));

                return $card;
            })
            ->sort(function (array $left, array $right) {
                $leftTuple = [
                    (int) ($left['_sort_priority'] ?? 9),
                    (int) ($left['_index'] ?? 0),
                    (int) ($left['id'] ?? 0),
                ];
                $rightTuple = [
                    (int) ($right['_sort_priority'] ?? 9),
                    (int) ($right['_index'] ?? 0),
                    (int) ($right['id'] ?? 0),
                ];

                return $leftTuple <=> $rightTuple;
            })
            ->map(function (array $card) {
                unset($card['_index'], $card['_state'], $card['_sort_priority']);

                return $card;
            })
            ->values()
            ->all();
    }

    protected function buildMentorUi(Collection $catalogSubjects, Collection $subjectPerformance, User $user, array $diagnosticState, ?TaxonomyExam $selectedExam = null): array
    {
        $coverageGapService = app(TaxonomyCoverageGapService::class);
        $mentorPracticeService = app(TaxonomyMentorPracticeService::class);
        $heroRecommendation = $mentorPracticeService->heroRecommendation($user);
        $heroCards = $mentorPracticeService->heroRecommendations($user, 4);
        $heroMaster = $heroRecommendation['master'] ?? null;
        $heroPayload = is_array($heroRecommendation['payload'] ?? null) ? $heroRecommendation['payload'] : [];
        $heroQuestionCount = (int) ($heroPayload['question_count'] ?? 20);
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
                ->when($selectedExam, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $selectedExam->id)))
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
                $subjectHeroPayload = is_array($subjectHero['payload'] ?? null) ? $subjectHero['payload'] : null;
                $subjectHeroQuestionIds = collect($subjectHeroPayload['taxonomy_question_ids'] ?? $subjectHeroPayload['question_ids'] ?? [])
                    ->filter()
                    ->values();
                $subjectHeroPrimaryMasterId = (int) ($subjectHeroPayload['mentor']['master_topic_id'] ?? $subjectHeroPayload['topic_id'] ?? 0);

                $subjectHeroPrimaryCard = [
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
                    'payload' => $subjectHeroQuestionIds->isNotEmpty() ? $subjectHeroPayload : null,
                ];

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
                    ->reject(function (array $card) use ($subjectHeroPrimaryMasterId) {
                        if ($subjectHeroPrimaryMasterId <= 0) {
                            return false;
                        }

                        $cardPayload = $card['payload'] ?? [];
                        $cardMasterId = (int) ($cardPayload['mentor']['master_topic_id'] ?? $cardPayload['topic_id'] ?? 0);

                        return $cardMasterId === $subjectHeroPrimaryMasterId;
                    })
                    ->values()
                    ->all();

                $subjectHeroCards = collect([$subjectHeroPrimaryCard])
                    ->merge($subjectHeroCards)
                    ->filter()
                    ->values()
                    ->take(4)
                    ->all();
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
                    'readiness' => (int) ($stats['subject_readiness'] ?? 0),
                    'readinessMeta' => ($stats['subject_readiness_meta'] ?? 'Starts at 0 until you build evidence in this subject.'),
                    'trendLabel' => $trend['label'] ?? ($stats['mastery'] ?? 'Recovering'),
                    'trendDirection' => $trend['direction'] ?? 'flat',
                    'studyTime' => $studyTimeDisplay,
                    'recentAccuracy' => round($recentAccuracy, 1),
                    'heroMeta' => $subjectHero['meta'] ?? '20 Questions | Weakest master topic focus',
                    'hero_cards' => $subjectHeroCards,
                    'hero_progress' => $subjectHero['progress'] ?? null,
                    'hero_progress_display' => $subjectHero['progress_display'] ?? '--',
                    'hero_progress_caption' => $subjectHero['progress_caption'] ?? 'Start your recovery',
                    'hero_state' => $subjectHero['state'] ?? $subjectHero['progress_state'] ?? 'identified',
                    'discoverySystem' => $this->discoveryLaneNote($subjectDiscovery),
                    'coverageSystem' => $this->coverageGapNote($subjectCoverage),
                    'fullMeta' => $subjectImprovement['meta'] ?? '20 Questions | Improvement mix',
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
                    'meta' => $improvementSet['meta'] ?? '~20 min | 20 questions',
                    'cta' => $improvementSet['cta'] ?? 'Start Practice',
                    'tone' => 'violet',
                    'payload' => $improvementSet['payload'],
                ],
            ],
            'subject_cards' => $subjectCards,
        ];
    }

    protected function buildMockCenterUi(
        User $user,
        ?TaxonomyExam $selectedExam,
        Collection $catalogSubjects,
        Collection $mockLibrary,
        Collection $mockAttemptHistory,
        array $mockAttemptHistoryPagination = []
    ): array {
        $fullMocks = $this->sortMockCenterFullItems(
            $mockLibrary->where('category', 'full')
        )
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
            ->pipe(fn (Collection $items) => $this->sortMockCenterLibraryItemsBySequence($items))
            ->values()
            ->all();

        return [
            'ai_mock' => app(AiMockGenerationService::class)->buildGeneratorCard($user, $selectedExam),
            'ai_subject_mock' => app(AiMockGenerationService::class)->buildSubjectGeneratorCard($user, $selectedExam),
            'ai_topic_mock' => app(AiMockGenerationService::class)->buildTopicGeneratorCard($user, $selectedExam),
            'catalog_subjects' => $catalogSubjects->values()->all(),
            'full_mocks' => $fullMocks,
            'subject_groups' => $subjectGroups,
            'topic_groups' => $topicGroups,
            'pyq_mocks' => $pyqMocks,
            'previous_attempts' => $mockAttemptHistory->values()->all(),
            'previous_attempts_pagination' => array_merge([
                'limit' => $mockAttemptHistory->count(),
                'has_more' => false,
                'next_cursor' => null,
                'total_visible' => $mockAttemptHistory->count(),
            ], $mockAttemptHistoryPagination),
        ];
    }

    protected function serializeMockAttemptHistoryItems(
        Collection $visibleAttempts,
        Collection $attemptMeta,
        ?Collection $fullVisibleAttempts = null,
        int $baseOffset = 0
    ): Collection {
        $comparisonSource = $fullVisibleAttempts ?? $visibleAttempts;

        return $visibleAttempts
            ->values()
            ->map(function (TaxonomyMockAttempt $attempt, int $index) use ($attemptMeta, $comparisonSource, $baseOffset) {
                $scorePercent = $this->resolveMockAttemptScorePercent($attempt);
                $trend = $this->buildMockAttemptTrendPayload($attempt, $comparisonSource, $baseOffset + $index, $scorePercent);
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
                    'category_label' => match ((string) ($attempt->mockTest?->mock_type ?? '')) {
                        'pyq' => 'PYQ Mock',
                        'expert' => 'Expert Mock',
                        default => null,
                    },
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
            })
            ->values();
    }

    protected function encodeOffsetCursor(int $offset): string
    {
        return base64_encode(json_encode([
            'offset' => max(0, $offset),
        ], JSON_THROW_ON_ERROR));
    }

    protected function decodeOffsetCursor(?string $cursor): int
    {
        if (! is_string($cursor) || trim($cursor) === '') {
            return 0;
        }

        try {
            $decoded = json_decode(base64_decode($cursor, true) ?: '', true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return 0;
        }

        return max(0, (int) ($decoded['offset'] ?? 0));
    }

    protected function buildDiagnosticState(User $user, Collection $mockLibrary): array
    {
        $requiresMentorUnlock = in_array($user->plan_type, ['free', 'trial', 'premium'], true);
        $unlockingAttempt = $this->resolveMentorUnlockingAttempt($user);
        $completed = $unlockingAttempt !== null;
        $mentorLocked = $requiresMentorUnlock && ! $completed;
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
                'title' => 'Complete 1 Mock to Unlock Mentor',
                'subtitle' => $this->mentorUnlockRuleText(),
                'cta' => $mentorLocked ? ($card['cta_label'] ?? 'Open Mock') : 'Mentor Unlocked',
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
            ->whereHas('mockTest', fn ($query) => $query->whereIn('mock_type', ['full', 'expert', 'pyq']))
            ->latest('submitted_at')
            ->latest('id')
            ->first();
    }

    protected function mentorUnlockRuleText(): string
    {
        return 'Mentor unlocks after you submit one Full, Expert, or PYQ Mock with at least 10 minutes spent in that test.';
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

    protected function sortMockCenterLibraryItemsBySequence(Collection $items): Collection
    {
        return $items
            ->sort(function (array $left, array $right) {
                $leftTuple = $this->mockCenterSequenceSortTuple($left);
                $rightTuple = $this->mockCenterSequenceSortTuple($right);

                foreach (['missing_sequence', 'sequence', 'library_order', 'title'] as $key) {
                    if ($leftTuple[$key] === $rightTuple[$key]) {
                        continue;
                    }

                    return $leftTuple[$key] <=> $rightTuple[$key];
                }

                return 0;
            })
            ->values();
    }

    protected function sortMockCenterFullItems(Collection $items): Collection
    {
        return $items
            ->sort(function (array $left, array $right) {
                $leftTuple = $this->mockCenterFullSortTuple($left);
                $rightTuple = $this->mockCenterFullSortTuple($right);

                foreach (['lane', 'missing_sequence', 'sequence', 'library_order', 'title'] as $key) {
                    if ($leftTuple[$key] === $rightTuple[$key]) {
                        continue;
                    }

                    return $leftTuple[$key] <=> $rightTuple[$key];
                }

                return 0;
            })
            ->values();
    }

    protected function mockCenterFullSortTuple(array $item): array
    {
        $isAiGenerated = (bool) ($item['is_ai_generated'] ?? false);
        $statusKey = (string) ($item['attempt_status'] ?? '');
        $actionType = (string) ($item['action_type'] ?? '');
        $lane = ! $isAiGenerated
            ? 1
            : (($statusKey === 'submitted' || $actionType === 'submitted_mock') ? 2 : 0);
        $sequence = $isAiGenerated
            ? (is_numeric($item['ai_mock_sequence'] ?? null) ? (int) $item['ai_mock_sequence'] : null)
            : $this->extractMockDisplaySequence((string) ($item['title'] ?? ''));

        return [
            'lane' => $lane,
            'missing_sequence' => $sequence === null ? 1 : 0,
            'sequence' => $sequence ?? PHP_INT_MAX,
            'library_order' => (int) ($item['library_order'] ?? $item['id'] ?? PHP_INT_MAX),
            'title' => Str::lower(trim((string) ($item['title'] ?? ''))),
        ];
    }

    protected function mockCenterSequenceSortTuple(array $item): array
    {
        $sequence = $this->extractMockDisplaySequence((string) ($item['title'] ?? ''));

        return [
            'missing_sequence' => $sequence === null ? 1 : 0,
            'sequence' => $sequence ?? PHP_INT_MAX,
            'library_order' => (int) ($item['library_order'] ?? $item['id'] ?? PHP_INT_MAX),
            'title' => Str::lower(trim((string) ($item['title'] ?? ''))),
        ];
    }

    protected function extractMockDisplaySequence(string $title): ?int
    {
        if (! preg_match('/(\d+)(?!.*\d)/', $title, $matches)) {
            return null;
        }

        return max(0, (int) $matches[1]);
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

        $request = request();
        $baseUrl = null;

        if ($request) {
            $requestRoot = trim((string) $request->root());
            if ($requestRoot !== '') {
                $baseUrl = rtrim($requestRoot, '/');
            }
        }

        if (! $baseUrl) {
            $configuredAppUrl = trim((string) config('app.url'));
            if ($configuredAppUrl !== '') {
                $baseUrl = rtrim($configuredAppUrl, '/');
            }
        }

        if (! $baseUrl) {
            return $this->appendAssetVersion('/'.ltrim($path, '/'), $version);
        }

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
