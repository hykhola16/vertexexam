<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Subscription;
use App\Models\User;
use App\Support\PlanType;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.students.index', [
            'students' => User::query()
                ->with('exam')
                ->where('role', 'student')
                ->when($request->filled('plan_type'), fn ($query) => $query->where('plan_type', $request->string('plan_type')))
                ->latest()
                ->paginate(18),
        ]);
    }

    public function show(User $user): View
    {
        return view('admin.students.show', [
            'student' => $user->load('exam', 'subscriptions.pricingPlan'),
            'exams' => Exam::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'blocked'])],
            'plan_type' => ['required', Rule::in(PlanType::all())],
            'selected_exam_id' => ['nullable', 'exists:exams,id'],
            'premium_duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $selectedExamId = $data['selected_exam_id'] ?? null;
        $planType = $data['plan_type'];
        $premiumDurationDays = isset($data['premium_duration_days']) ? (int) $data['premium_duration_days'] : null;

        if ($planType === PlanType::PREMIUM && ! $premiumDurationDays && ! ($user->premium_ends_at?->isFuture())) {
            return back()
                ->withErrors(['premium_duration_days' => 'Premium upgrade ke liye valid days dena zaroori hai.'])
                ->withInput();
        }

        $statusMessage = DB::transaction(function () use ($user, $data, $selectedExamId, $planType, $premiumDurationDays): string {
            $user->forceFill([
                'status' => $data['status'],
                'selected_exam_id' => $selectedExamId,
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

                    return sprintf('Student upgraded to premium until %s.', $endsAt->toDateString());
                }

                $user->forceFill([
                    'plan_type' => PlanType::PREMIUM,
                ])->save();

                return sprintf('Student premium plan retained until %s.', optional($user->premium_ends_at)->toDateString());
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

                return sprintf('Student moved to trial until %s.', $trialEndsAt->toDateString());
            }

            $user->forceFill([
                'plan_type' => PlanType::FREE,
                'premium_ends_at' => null,
            ])->save();

            return 'Student moved to free plan.';
        });

        return back()->with('status', $statusMessage);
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

        return back()->with('status', 'WhatsApp notice sent to student.');
    }
}
