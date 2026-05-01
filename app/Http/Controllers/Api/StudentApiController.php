<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Subscription;
use App\Models\TaxonomyExam;
use App\Services\AvatarImageService;
use App\Services\Payments\CoinWalletService;
use App\Services\StudentDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;

class StudentApiController extends Controller
{
    public function bootstrap(Request $request, StudentDashboardService $dashboardService): JsonResponse
    {
        $startedAt = microtime(true);
        $payload = $dashboardService->bootstrap($request->user());

        if (app()->isLocal()) {
            Log::info('perf.student.bootstrap', [
                'user_id' => $request->user()?->id,
                'ms' => round((microtime(true) - $startedAt) * 1000, 2),
                'payload_bytes' => strlen((string) json_encode($payload)),
            ]);
        }

        return response()->json($payload);
    }

    public function profile(Request $request, CoinWalletService $coinWalletService): JsonResponse
    {
        $user = $request->user()->load('aiCoinBalance');
        $activeSubscription = Subscription::query()
            ->with('pricingPlan')
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->latest('ends_at')
            ->first();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'plan_type' => $user->plan_type,
                'premium_active' => (bool) $user->premium_ends_at && $user->premium_ends_at->isFuture(),
                'premium_ends_at' => optional($user->premium_ends_at)->toIso8601String(),
            ],
            'subscription' => $activeSubscription ? [
                'id' => $activeSubscription->id,
                'plan_name' => $activeSubscription->pricingPlan?->name,
                'billing_cycle' => $activeSubscription->billing_cycle,
                'status' => $activeSubscription->status,
                'starts_at' => optional($activeSubscription->starts_at)->toIso8601String(),
                'ends_at' => optional($activeSubscription->ends_at)->toIso8601String(),
            ] : null,
            'wallet' => [
                'coins_balance' => $coinWalletService->balanceFor($user),
            ],
        ]);
    }

    public function updateProfile(Request $request, AvatarImageService $avatarImageService): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:25'],
            'state' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'preferred_language' => ['required', 'string', 'max:30'],
            'selected_exam_id' => ['nullable', 'exists:taxonomy_exams,id'],
            'target_exam_date' => ['nullable', 'date'],
            // Mobile gallery images can be large originals even when we later optimize them to <= 50 KB.
            'avatar' => ['nullable', 'file', 'max:12288'],
        ]);

        if (array_key_exists('selected_exam_id', $data) && $data['selected_exam_id']) {
            $selectedExamId = $data['selected_exam_id'];
            $taxonomyExam = TaxonomyExam::query()->find($selectedExamId);
            if ($taxonomyExam) {
                $legacyExam = Exam::query()
                    ->where('slug', $taxonomyExam->slug)
                    ->orWhere('name', $taxonomyExam->name)
                    ->first();

                $data['selected_exam_id'] = $legacyExam?->id
                    ?: Exam::query()->find($selectedExamId)?->id;
            } else {
                $data['selected_exam_id'] = Exam::query()->find($selectedExamId)?->id;
            }
        }

        if ($request->hasFile('avatar')) {
            $data['avatar_url'] = $avatarImageService->storeUploadedAvatar(
                $request->file('avatar'),
                $request->user()->avatar_url
            );
        }

        $request->user()->update($data);

        return response()->json([
            'status' => 'saved',
            'user' => $request->user()->fresh(),
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'old_password' => ['required', 'current_password'],
            'new_password' => [
                'required',
                'confirmed',
                Password::min(8)->letters()->numbers()->symbols(),
            ],
        ], [
            'old_password.current_password' => 'Your current password is incorrect.',
        ]);

        $request->user()->update([
            'password' => Hash::make($data['new_password']),
        ]);

        return response()->json([
            'status' => 'saved',
            'message' => 'Password updated successfully.',
        ]);
    }
}
