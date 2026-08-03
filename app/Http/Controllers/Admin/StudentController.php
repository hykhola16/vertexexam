<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminImpersonationLog;
use App\Models\AdminStudentActionLog;
use App\Models\AdminStudentNote;
use App\Models\PurchaseTransaction;
use App\Models\ReadinessSnapshot;
use App\Models\Referral;
use App\Models\Subscription;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\ViniLog;
use App\Models\WalletTransaction;
use App\Services\ExamCatalogBridgeService;
use App\Services\Payments\CoinWalletService;
use App\Services\WhatsApp\WhatsAppManager;
use App\Support\PlanType;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    public function index(Request $request, ExamCatalogBridgeService $examCatalogBridge): View
    {
        $filters = [
            'q' => trim((string) $request->string('q')),
            'plan_type' => trim((string) $request->string('plan_type')),
            'status' => trim((string) $request->string('status')),
            'platform' => trim((string) $request->string('platform')),
            'segment' => trim((string) $request->string('segment')),
        ];

        $students = User::query()
            ->where('role', 'student')
            ->select('users.*')
            ->selectSub($this->coinBalanceSubquery(), 'ai_coin_balance')
            ->selectSub($this->deviceCountSubquery(), 'device_count')
            ->selectSub($this->mockCountSubquery(), 'submitted_mock_count')
            ->selectSub($this->aiUsageCountSubquery(), 'ai_usage_count')
            ->selectSub($this->aiUsageCreditsSubquery(), 'ai_usage_credits')
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $term = $filters['q'];
                $query->where(function ($inner) use ($term) {
                    $inner
                        ->where('users.name', 'like', "%{$term}%")
                        ->orWhere('users.email', 'like', "%{$term}%")
                        ->orWhere('users.phone', 'like', "%{$term}%")
                        ->orWhere('users.referral_code', 'like', "%{$term}%")
                        ->orWhereHas('paymentTransactions', fn ($paymentTransactions) => $paymentTransactions
                            ->where('payment_id', 'like', "%{$term}%")
                            ->orWhere('meta->cf_payment_id', 'like', "%{$term}%"))
                        ->orWhereHas('purchaseTransactions', fn ($purchaseTransactions) => $purchaseTransactions
                            ->where('order_id', 'like', "%{$term}%")
                            ->orWhere('product_id', 'like', "%{$term}%"));
                });
            })
            ->when($filters['plan_type'] !== '', fn ($query) => $query->where('plan_type', $filters['plan_type']))
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['platform'] !== '', function ($query) use ($filters) {
                if ($filters['platform'] === 'android') {
                    $query->where(function ($platformQuery) {
                        $platformQuery
                            ->whereHas('purchaseTransactions', fn ($purchaseTransactions) => $purchaseTransactions->where('source', 'google_play'))
                            ->orWhereHas('upgradeLoginTokens', fn ($upgradeTokens) => $upgradeTokens->where('source', 'android'));
                    });
                }

                if ($filters['platform'] === 'website') {
                    $query->where(function ($platformQuery) {
                        $platformQuery
                            ->whereHas('paymentTransactions')
                            ->orWhereExists(function ($sessions) {
                                $sessions->selectRaw('1')
                                    ->from('sessions')
                                    ->whereColumn('sessions.user_id', 'users.id');
                            });
                    });
                }
            })
            ->when($filters['segment'] !== '', function ($query) use ($filters) {
                match ($filters['segment']) {
                    'premium' => $query->where('plan_type', PlanType::PREMIUM),
                    'expiring' => $query->whereNotNull('premium_ends_at')->whereBetween('premium_ends_at', [now(), now()->addDays(7)]),
                    'free' => $query->where('plan_type', PlanType::FREE),
                    'trial' => $query->where('plan_type', PlanType::TRIAL),
                    'high_ai' => $query->whereExists(fn ($logs) => $logs->selectRaw('1')
                        ->from('vini_logs')
                        ->whereColumn('vini_logs.user_id', 'users.id')
                        ->groupBy('vini_logs.user_id')
                        ->havingRaw('COALESCE(SUM(vini_logs.credits_used), 0) >= 50')),
                    'inactive' => $query->where(function ($inactive) {
                        $inactive
                            ->whereNull('last_seen_at')
                            ->orWhere('last_seen_at', '<', now()->subDays(14));
                    }),
                    'coin_abuser' => $query->whereExists(fn ($logs) => $logs->selectRaw('1')
                        ->from('vini_logs')
                        ->whereColumn('vini_logs.user_id', 'users.id')
                        ->where('needs_review', true)),
                    'android' => $query->whereHas('purchaseTransactions', fn ($purchaseTransactions) => $purchaseTransactions->where('source', 'google_play')),
                    'website' => $query->whereHas('paymentTransactions'),
                    default => null,
                };
            })
            ->latest()
            ->paginate(18)
            ->withQueryString();

        $students->getCollection()->transform(function (User $student) use ($examCatalogBridge) {
            $student->resolved_exam_name = $examCatalogBridge->resolveDisplayName($student->selected_exam_id);
            $student->plan_expiry_label = $this->planExpiryLabel($student);
            $student->platforms_label = $this->platformsLabel($student);
            $student->daily_active_streak = $this->activityStreakForUserId($student->id);
            $student->login_method_label = 'Password';

            return $student;
        });

        return view('admin.students.index', [
            'students' => $students,
            'filters' => $filters,
            'segments' => [
                'premium' => 'Premium users',
                'expiring' => 'Expiring soon',
                'free' => 'Free users',
                'trial' => 'Trial users',
                'high_ai' => 'High AI usage',
                'inactive' => 'Inactive users',
                'coin_abuser' => 'Coin abusers',
                'android' => 'Android users',
                'website' => 'Website users',
            ],
        ]);
    }

    public function show(Request $request, User $user, ExamCatalogBridgeService $examCatalogBridge, CoinWalletService $coinWalletService): View
    {
        $student = $user->load([
            'subscriptions.pricingPlan',
            'aiCoinBalance',
            'moderationProfile',
        ]);

        $student->resolved_exam_name = $examCatalogBridge->resolveDisplayName($student->selected_exam_id);

        $currentSubscription = Subscription::query()
            ->with('pricingPlan')
            ->where('user_id', $student->id)
            ->latest('ends_at')
            ->latest('id')
            ->first();

        $subscriptionHistory = Subscription::query()
            ->with('pricingPlan')
            ->where('user_id', $student->id)
            ->latest('id')
            ->limit(12)
            ->get();

        $coinLedger = WalletTransaction::query()
            ->where('user_id', $student->id)
            ->latest('id')
            ->limit(20)
            ->get();

        $paymentHistory = DB::table('payment_transactions')
            ->leftJoin('pricing_plans', 'pricing_plans.id', '=', 'payment_transactions.pricing_plan_id')
            ->leftJoin('ai_coin_packs', 'ai_coin_packs.id', '=', 'payment_transactions.ai_coin_pack_id')
            ->where('payment_transactions.user_id', $student->id)
            ->orderByDesc('payment_transactions.id')
            ->limit(12)
            ->get([
                'payment_transactions.id',
                'payment_transactions.type',
                'payment_transactions.gateway',
                'payment_transactions.amount',
                'payment_transactions.currency',
                'payment_transactions.payment_id',
                'payment_transactions.status',
                'payment_transactions.paid_at',
                'pricing_plans.name as pricing_plan_name',
                'ai_coin_packs.name as coin_pack_name',
            ]);

        $purchaseHistory = PurchaseTransaction::query()
            ->with('pricingPlan')
            ->where('user_id', $student->id)
            ->latest('id')
            ->limit(12)
            ->get();

        $submittedMocks = TaxonomyMockAttempt::query()
            ->with('mockTest.exam')
            ->where('user_id', $student->id)
            ->where('status', 'submitted')
            ->latest('submitted_at')
            ->latest('id')
            ->get();

        $practiceSessions = TaxonomyPracticeSession::query()
            ->where('user_id', $student->id)
            ->where('status', 'completed')
            ->latest('completed_at')
            ->latest('id')
            ->get();

        $latestReadiness = ReadinessSnapshot::query()
            ->where('user_id', $student->id)
            ->latest('id')
            ->first();

        $weakestSubjects = TaxonomyUserMasterTopicWeakness::query()
            ->with('subject')
            ->where('user_id', $student->id)
            ->orderByDesc('weakness_index')
            ->limit(3)
            ->get();

        $strongestSubjects = DB::table('taxonomy_user_category_progresses as progress')
            ->join('taxonomy_category_topics as category_topics', 'category_topics.id', '=', 'progress.taxonomy_category_topic_id')
            ->join('taxonomy_master_topics as master_topics', 'master_topics.id', '=', 'category_topics.taxonomy_master_topic_id')
            ->join('taxonomy_subjects as subjects', 'subjects.id', '=', 'master_topics.taxonomy_subject_id')
            ->where('progress.user_id', $student->id)
            ->groupBy('subjects.id', 'subjects.name')
            ->selectRaw('subjects.id, subjects.name, SUM(progress.total_questions_practiced) as total_questions_practiced')
            ->orderByDesc('total_questions_practiced')
            ->limit(3)
            ->get();

        $mentorUsage = ViniLog::query()
            ->where('user_id', $student->id)
            ->selectRaw('COUNT(*) as total_questions, COALESCE(SUM(credits_used), 0) as coins_consumed, COALESCE(SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END), 0) as daily_usage, COALESCE(SUM(CASE WHEN needs_review = 1 THEN 1 ELSE 0 END), 0) as abuse_flags', [now()->startOfDay()])
            ->first();

        $activeSessions = DB::table('sessions')
            ->where('user_id', $student->id)
            ->orderByDesc('last_activity')
            ->limit(10)
            ->get();

        $deviceLinks = $student->upgradeLoginTokens()
            ->latest('used_at')
            ->latest('id')
            ->limit(10)
            ->get();

        $referrals = Referral::query()
            ->with('referredUser', 'rewards')
            ->where('referrer_id', $student->id)
            ->latest('id')
            ->get();

        $adminNotes = AdminStudentNote::query()
            ->with('admin')
            ->where('student_id', $student->id)
            ->latest('id')
            ->get();

        $adminActionLogs = AdminStudentActionLog::query()
            ->with('admin')
            ->where('student_id', $student->id)
            ->latest('id')
            ->limit(30)
            ->get();

        $impersonationLogs = AdminImpersonationLog::query()
            ->with('admin')
            ->where('student_id', $student->id)
            ->latest('id')
            ->limit(10)
            ->get();

        return view('admin.students.show', [
            'student' => $student,
            'exams' => $examCatalogBridge->allExams(),
            'selectedTaxonomyExamId' => $examCatalogBridge->resolveTaxonomyExamId($student->selected_exam_id),
            'currentSubscription' => $currentSubscription,
            'subscriptionHistory' => $subscriptionHistory,
            'paymentHistory' => $paymentHistory,
            'purchaseHistory' => $purchaseHistory,
            'coinBalance' => $coinWalletService->balanceFor($student),
            'coinLedger' => $coinLedger,
            'mockStats' => $this->mockStats($student->id, $submittedMocks, $latestReadiness),
            'weeklyAccuracy' => $this->weeklyAccuracy($submittedMocks),
            'practiceConsistency' => $this->practiceConsistency($practiceSessions),
            'subjectPerformance' => $this->subjectPerformance($weakestSubjects, $strongestSubjects),
            'activityTimeline' => $this->activityTimeline($student),
            'activeSessions' => $activeSessions,
            'deviceLinks' => $deviceLinks,
            'securitySummary' => $this->securitySummary($student, $activeSessions, $deviceLinks),
            'referralSummary' => $this->referralSummary($student, $referrals),
            'mentorUsage' => $mentorUsage,
            'adminNotes' => $adminNotes,
            'adminActionLogs' => $adminActionLogs,
            'impersonationLogs' => $impersonationLogs,
        ]);
    }

    public function update(Request $request, User $user, ExamCatalogBridgeService $examCatalogBridge): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'blocked'])],
            'plan_type' => ['required', Rule::in(PlanType::all())],
            'selected_exam_id' => ['nullable', 'exists:taxonomy_exams,id'],
            'premium_duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $selectedExamId = filled($data['selected_exam_id'] ?? null) ? (int) $data['selected_exam_id'] : null;
        $storedSelectedExamId = $examCatalogBridge->prepareStoredSelectedExamId($selectedExamId, 'users');
        $planType = $data['plan_type'];
        $premiumDurationDays = isset($data['premium_duration_days']) ? (int) $data['premium_duration_days'] : null;

        if ($planType === PlanType::PREMIUM && ! $premiumDurationDays && ! ($user->premium_ends_at?->isFuture())) {
            return back()
                ->withErrors(['premium_duration_days' => 'Premium upgrade ke liye valid days dena zaroori hai.'])
                ->withInput();
        }

        $statusMessage = DB::transaction(function () use ($request, $user, $data, $selectedExamId, $storedSelectedExamId, $planType, $premiumDurationDays): string {
            $user->forceFill([
                'status' => $data['status'],
                'selected_exam_id' => $storedSelectedExamId,
            ]);

            if ($planType === PlanType::PREMIUM) {
                if ($premiumDurationDays) {
                    $startsAt = $user->premium_ends_at && $user->premium_ends_at->isFuture()
                        ? $user->premium_ends_at->copy()
                        : now();

                    $endsAt = $startsAt->copy()->addDays($premiumDurationDays);

                    $user->forceFill([
                        'plan_type' => PlanType::PREMIUM,
                        'premium_ends_at' => $endsAt,
                    ])->save();

                    Subscription::query()->create([
                        'user_id' => $user->id,
                        'pricing_plan_id' => null,
                        'status' => 'active',
                        'plan_type' => PlanType::PREMIUM,
                        'exam_ids' => $selectedExamId ? [$selectedExamId] : [],
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'amount_paid' => 0,
                        'meta' => [
                            'source' => 'admin_manual_upgrade',
                            'duration_days' => $premiumDurationDays,
                        ],
                    ]);

                    $message = sprintf('Student upgraded to premium until %s.', $endsAt->toDateString());
                    $this->logAdminAction($request->user(), $user, 'premium_granted', [
                        'status' => $data['status'],
                        'selected_exam_id' => $selectedExamId,
                        'premium_duration_days' => $premiumDurationDays,
                        'premium_ends_at' => $endsAt->toIso8601String(),
                    ]);

                    return $message;
                }

                $user->forceFill([
                    'plan_type' => PlanType::PREMIUM,
                ])->save();

                $message = sprintf('Student premium plan retained until %s.', optional($user->premium_ends_at)->toDateString());
                $this->logAdminAction($request->user(), $user, 'premium_retained', [
                    'status' => $data['status'],
                    'selected_exam_id' => $selectedExamId,
                    'premium_ends_at' => optional($user->premium_ends_at)?->toIso8601String(),
                ]);

                return $message;
            }

            if ($planType === PlanType::TRIAL) {
                $trialStartedAt = $user->trial_started_at ?: now();
                $trialEndsAt = $user->trial_ends_at && $user->trial_ends_at->isFuture()
                    ? $user->trial_ends_at
                    : now()->addDays(2);

                $user->forceFill([
                    'plan_type' => PlanType::TRIAL,
                    'trial_started_at' => $trialStartedAt,
                    'trial_ends_at' => $trialEndsAt,
                    'premium_ends_at' => null,
                ])->save();

                $message = sprintf('Student moved to trial until %s.', $trialEndsAt->toDateString());
                $this->logAdminAction($request->user(), $user, 'trial_granted', [
                    'status' => $data['status'],
                    'selected_exam_id' => $selectedExamId,
                    'trial_ends_at' => $trialEndsAt->toIso8601String(),
                ]);

                return $message;
            }

            $user->forceFill([
                'plan_type' => PlanType::FREE,
                'premium_ends_at' => null,
            ])->save();

            $this->logAdminAction($request->user(), $user, 'moved_to_free', [
                'status' => $data['status'],
                'selected_exam_id' => $selectedExamId,
            ]);

            return 'Student moved to free plan.';
        });

        return back()->with('status', $statusMessage);
    }

    public function adjustCoins(Request $request, User $user, CoinWalletService $coinWalletService): RedirectResponse
    {
        $data = $request->validate([
            'adjustment_type' => ['required', Rule::in(['credit', 'debit'])],
            'coins' => ['required', 'integer', 'min:1', 'max:100000'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $user, $data, $coinWalletService) {
            $currentBalance = $coinWalletService->balanceFor($user);
            $coins = (int) $data['coins'];

            if ($data['adjustment_type'] === 'debit' && $currentBalance < $coins) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'coins' => 'Cannot remove more coins than the current wallet balance.',
                ]);
            }

            $actionLog = AdminStudentActionLog::query()->create([
                'admin_id' => $request->user()->id,
                'student_id' => $user->id,
                'action' => $data['adjustment_type'] === 'credit' ? 'coins_added' : 'coins_removed',
                'payload' => [
                    'coins' => $coins,
                    'reason' => $data['reason'],
                    'before_balance' => $currentBalance,
                ],
            ]);

            WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'admin_adjustment',
                'coins' => $coins,
                'direction' => $data['adjustment_type'],
                'reference_type' => AdminStudentActionLog::class,
                'reference_id' => $actionLog->id,
                'description' => $data['reason'],
            ]);

            $coinWalletService->syncBalanceSnapshot($user);
        });

        return back()->with('status', 'AI coin ledger updated successfully.');
    }

    public function storeNote(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(['support', 'billing', 'abuse', 'refund', 'fraud', 'manual_extension', 'dispute'])],
            'note' => ['required', 'string', 'min:8', 'max:2000'],
        ]);

        $note = AdminStudentNote::query()->create([
            'admin_id' => $request->user()->id,
            'student_id' => $user->id,
            'category' => $data['category'],
            'note' => $data['note'],
        ]);

        $this->logAdminAction($request->user(), $user, 'admin_note_added', [
            'category' => $note->category,
            'note_id' => $note->id,
        ]);

        return back()->with('status', 'Internal admin note saved.');
    }

    public function impersonate(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'student', 404);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:190'],
        ]);

        $admin = $request->user();

        $log = AdminImpersonationLog::query()->create([
            'admin_id' => $admin->id,
            'student_id' => $user->id,
            'reason' => $data['reason'],
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'started_at' => now(),
            'meta' => [
                'original_admin_email' => $admin->email,
            ],
        ]);

        $this->logAdminAction($admin, $user, 'impersonation_started', [
            'reason' => $data['reason'],
            'impersonation_log_id' => $log->id,
        ]);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('admin_impersonation', [
            'active' => true,
            'admin_id' => $admin->id,
            'student_id' => $user->id,
            'log_id' => $log->id,
            'reason' => $data['reason'],
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ]);

        return redirect()->route('student.app');
    }

    public function leaveImpersonation(Request $request): RedirectResponse
    {
        $impersonation = (array) $request->session()->get('admin_impersonation', []);
        abort_unless(! empty($impersonation['active']), 403);

        $studentId = (int) data_get($impersonation, 'student_id');
        $adminId = (int) data_get($impersonation, 'admin_id');
        $logId = data_get($impersonation, 'log_id');

        if ($logId) {
            AdminImpersonationLog::query()
                ->whereKey($logId)
                ->whereNull('ended_at')
                ->update([
                    'ended_at' => now(),
                    'meta->ended_reason' => 'manual_exit',
                ]);
        }

        $request->session()->forget('admin_impersonation');

        Auth::guard('web')->logout();

        $admin = User::query()->findOrFail($adminId);
        Auth::guard('web')->login($admin);
        $request->session()->regenerate();

        $student = User::query()->find($studentId);
        if ($student) {
            $this->logAdminAction($admin, $student, 'impersonation_ended', [
                'impersonation_log_id' => $logId,
            ]);
        }

        return redirect()
            ->route('admin.students.show', $studentId)
            ->with('status', 'Student impersonation session closed.');
    }

    public function sendWhatsAppNotice(Request $request, User $user, WhatsAppManager $whatsAppManager): RedirectResponse
    {
        $data = $request->validate([
            'notice_title' => ['required', 'string', 'max:120'],
        ]);

        $log = $whatsAppManager->sendAdminNotice($user, $data['notice_title'], [
            'sent_by_admin_id' => $request->user()?->id,
        ]);

        if (! $log || $log->status !== 'sent') {
            return back()->withErrors([
                'notice_title' => $log?->error_message ?: 'WhatsApp notice could not be sent.',
            ]);
        }

        $this->logAdminAction($request->user(), $user, 'whatsapp_notice_sent', [
            'notice_title' => $data['notice_title'],
            'whatsapp_log_id' => $log->id,
        ]);

        return back()->with('status', 'WhatsApp notice sent to student.');
    }

    protected function planExpiryLabel(User $student): string
    {
        if ($student->plan_type === PlanType::PREMIUM) {
            return optional($student->premium_ends_at)->toDateString() ?: 'Manual premium';
        }

        if ($student->plan_type === PlanType::TRIAL) {
            return optional($student->trial_ends_at)->toDateString() ?: 'Trial active';
        }

        return 'Free plan';
    }

    protected function platformsLabel(User $student): string
    {
        $labels = [];

        if ($student->purchaseTransactions()->where('source', 'google_play')->exists() || $student->upgradeLoginTokens()->where('source', 'android')->exists()) {
            $labels[] = 'Android';
        }

        if ($student->paymentTransactions()->exists() || DB::table('sessions')->where('user_id', $student->id)->exists()) {
            $labels[] = 'Website';
        }

        return $labels === [] ? 'Unknown' : implode(' / ', array_unique($labels));
    }

    protected function activityStreakForUserId(int $userId): int
    {
        $dates = Schema::hasColumn('user_activity_logs', 'activity_date')
            ? UserActivityLog::query()
                ->where('user_id', $userId)
                ->selectRaw('COALESCE(activity_date, DATE(created_at)) as activity_date')
                ->groupBy('activity_date')
                ->orderByDesc('activity_date')
                ->limit(30)
                ->pluck('activity_date')
                ->map(fn ($value) => (string) $value)
                ->all()
            : UserActivityLog::query()
                ->where('user_id', $userId)
                ->orderByDesc('created_at')
                ->limit(30)
                ->pluck('created_at')
                ->map(fn ($value) => Carbon::parse($value)->toDateString())
                ->unique()
                ->values()
                ->all();

        if ($dates === []) {
            return 0;
        }

        $streak = 0;
        $cursor = now()->toDateString();

        foreach ($dates as $date) {
            if ($date === $cursor) {
                $streak++;
                $cursor = Carbon::parse($cursor)->subDay()->toDateString();
                continue;
            }

            if ($streak === 0 && $date === now()->subDay()->toDateString()) {
                $streak++;
                $cursor = now()->subDays(2)->toDateString();
                continue;
            }

            break;
        }

        return $streak;
    }

    protected function mockStats(int $userId, Collection $submittedMocks, ?ReadinessSnapshot $latestReadiness): array
    {
        $aiConfidenceMap = [
            'low' => 40,
            'medium' => 70,
            'high' => 100,
        ];

        $recentConfidence = ViniLog::query()
            ->where('user_id', $userId)
            ->whereNotNull('confidence')
            ->latest('id')
            ->limit(20)
            ->pluck('confidence')
            ->map(fn ($confidence) => $aiConfidenceMap[(string) $confidence] ?? 0);

        return [
            'total_tests' => $submittedMocks->count(),
            'avg_accuracy' => round((float) $submittedMocks->avg('accuracy'), 1),
            'last_mock_score' => optional($submittedMocks->first())->score,
            'readiness_score' => optional($latestReadiness)->readiness_score,
            'ai_confidence_score' => $recentConfidence->isEmpty() ? null : round((float) $recentConfidence->avg(), 1),
        ];
    }

    protected function weeklyAccuracy(Collection $submittedMocks): Collection
    {
        return $submittedMocks
            ->filter(fn ($mock) => $mock->submitted_at)
            ->groupBy(fn ($mock) => $mock->submitted_at->startOfWeek()->toDateString())
            ->map(function (Collection $mocks, string $week) {
                return [
                    'week' => $week,
                    'accuracy' => round((float) $mocks->avg('accuracy'), 1),
                    'attempts' => $mocks->count(),
                ];
            })
            ->sortBy('week')
            ->slice(-6)
            ->values();
    }

    protected function practiceConsistency(Collection $practiceSessions): Collection
    {
        return $practiceSessions
            ->filter(fn ($session) => $session->completed_at)
            ->groupBy(fn ($session) => $session->completed_at->startOfWeek()->toDateString())
            ->map(function (Collection $sessions, string $week) {
                return [
                    'week' => $week,
                    'sessions' => $sessions->count(),
                    'questions' => (int) $sessions->sum('question_count'),
                ];
            })
            ->sortBy('week')
            ->slice(-6)
            ->values();
    }

    protected function subjectPerformance(Collection $weakestSubjects, Collection $strongestSubjects): array
    {
        return [
            'weakest' => $weakestSubjects->map(fn ($item) => [
                'label' => $item->subject?->name ?? $item->masterTopic?->name ?? 'Unknown',
                'value' => round((float) $item->weakness_index, 2),
                'meta' => sprintf('%d/%d categories touched', (int) $item->touched_categories_count, (int) $item->total_categories_count),
            ])->values(),
            'strongest' => $strongestSubjects->map(fn ($item) => [
                'label' => $item->name ?? 'Unknown',
                'value' => (int) ($item->total_questions_practiced ?? 0),
                'meta' => 'questions practiced',
            ])->values(),
        ];
    }

    protected function activityTimeline(User $student): Collection
    {
        $timeline = collect();

        foreach (UserActivityLog::query()->where('user_id', $student->id)->latest('id')->limit(12)->get() as $log) {
            $timeline->push([
                'timestamp' => $log->created_at,
                'type' => 'activity',
                'title' => str_replace('_', ' ', ucfirst($log->action)),
                'copy' => data_get($log->payload, 'portal') ? 'Portal: '.data_get($log->payload, 'portal') : null,
            ]);
        }

        foreach (WalletTransaction::query()->where('user_id', $student->id)->latest('id')->limit(10)->get() as $wallet) {
            $timeline->push([
                'timestamp' => $wallet->created_at,
                'type' => 'coins',
                'title' => sprintf('%s %d coins', ucfirst($wallet->direction), (int) $wallet->coins),
                'copy' => $wallet->description,
            ]);
        }

        foreach (Subscription::query()->where('user_id', $student->id)->latest('id')->limit(10)->get() as $subscription) {
            $timeline->push([
                'timestamp' => $subscription->created_at,
                'type' => 'subscription',
                'title' => sprintf('%s plan %s', strtoupper((string) $subscription->plan_type), (string) $subscription->status),
                'copy' => sprintf('Coverage until %s', optional($subscription->ends_at)->toDateString() ?? 'open ended'),
            ]);
        }

        foreach (TaxonomyMockAttempt::query()->where('user_id', $student->id)->where('status', 'submitted')->latest('submitted_at')->limit(10)->get() as $mock) {
            $timeline->push([
                'timestamp' => $mock->submitted_at ?: $mock->created_at,
                'type' => 'mock',
                'title' => sprintf('Mock submitted: %s', optional($mock->mockTest)->name ?? 'Taxonomy mock'),
                'copy' => sprintf('Score %d | Accuracy %s%%', (int) $mock->score, number_format((float) $mock->accuracy, 1)),
            ]);
        }

        foreach (AdminStudentActionLog::query()->where('student_id', $student->id)->latest('id')->limit(10)->get() as $adminLog) {
            $timeline->push([
                'timestamp' => $adminLog->created_at,
                'type' => 'admin',
                'title' => str_replace('_', ' ', ucfirst($adminLog->action)),
                'copy' => 'Admin action recorded for this student.',
            ]);
        }

        return $timeline
            ->sortByDesc('timestamp')
            ->take(30)
            ->values();
    }

    protected function securitySummary(User $student, Collection $activeSessions, Collection $deviceLinks): array
    {
        $sessionIps = $activeSessions->pluck('ip_address')->filter()->unique();
        $linkIps = $deviceLinks->pluck('last_ip')->filter()->unique();
        $allIps = $sessionIps->merge($linkIps)->unique();

        return [
            'device_count' => $activeSessions->count(),
            'last_ip' => $activeSessions->first()->ip_address ?? $deviceLinks->first()->last_ip ?? $student->ip_address,
            'last_login_at' => $student->last_seen_at,
            'suspicious' => $allIps->count() >= 4 || (int) ($student->moderationProfile?->violation_count ?? 0) > 0,
        ];
    }

    protected function referralSummary(User $student, Collection $referrals): array
    {
        $rewards = $referrals->flatMap(fn ($referral) => $referral->rewards);

        return [
            'referral_code' => $student->referral_code,
            'total_referred_users' => $referrals->count(),
            'coins_earned' => (int) $rewards->where('reward_type', 'coins')->sum('value'),
            'premium_rewards_earned' => (int) $rewards->where('reward_type', 'premium_days')->sum('value'),
            'referred_by_code' => $student->referred_by_code,
        ];
    }

    protected function coinBalanceSubquery()
    {
        return DB::table('ai_coin_balances')
            ->select('balance')
            ->whereColumn('ai_coin_balances.user_id', 'users.id')
            ->limit(1);
    }

    protected function deviceCountSubquery()
    {
        return DB::table('sessions')
            ->selectRaw('COUNT(*)')
            ->whereColumn('sessions.user_id', 'users.id');
    }

    protected function mockCountSubquery()
    {
        return TaxonomyMockAttempt::query()
            ->selectRaw('COUNT(*)')
            ->whereColumn('taxonomy_mock_attempts.user_id', 'users.id')
            ->where('status', 'submitted');
    }

    protected function aiUsageCountSubquery()
    {
        return ViniLog::query()
            ->selectRaw('COUNT(*)')
            ->whereColumn('vini_logs.user_id', 'users.id');
    }

    protected function aiUsageCreditsSubquery()
    {
        return ViniLog::query()
            ->selectRaw('COALESCE(SUM(vini_logs.credits_used), 0)')
            ->whereColumn('vini_logs.user_id', 'users.id');
    }

    protected function logAdminAction(?User $admin, User $student, string $action, array $payload = []): void
    {
        if (! $admin) {
            return;
        }

        AdminStudentActionLog::query()->create([
            'admin_id' => $admin->id,
            'student_id' => $student->id,
            'action' => $action,
            'payload' => $payload,
        ]);
    }
}
