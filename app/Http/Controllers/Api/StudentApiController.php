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
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class StudentApiController extends Controller
{
    public function bootstrap(Request $request, StudentDashboardService $dashboardService): JsonResponse
    {
        $payload = $dashboardService->bootstrap($request->user());
        $payload['platform'] = is_array($payload['platform'] ?? null) ? $payload['platform'] : [];
        $payload['platform']['realtime'] = array_merge(
            is_array($payload['platform']['realtime'] ?? null) ? $payload['platform']['realtime'] : [],
            ['vini' => $this->resolveViniRealtimeConfig($request)]
        );

        return response()->json($payload);
    }

    private function resolveViniRealtimeConfig(Request $request): array
    {
        $defaultConnection = (string) config('broadcasting.default', 'null');
        $supportedConnection = in_array($defaultConnection, ['reverb', 'pusher'], true);
        $connection = (array) config("broadcasting.connections.{$defaultConnection}", []);
        $options = (array) ($connection['options'] ?? []);

        $configuredKey = (string) ($connection['key'] ?? '');
        $cluster = (string) (config('vini.realtime.public_cluster') ?: ($options['cluster'] ?? ''));
        $host = (string) (config('vini.realtime.public_host') ?: ($options['host'] ?? ''));
        $scheme = (string) (config('vini.realtime.public_scheme') ?: ($options['scheme'] ?? 'https'));
        $port = (int) (config('vini.realtime.public_port') ?: ($options['port'] ?? ($scheme === 'https' ? 443 : 80)));
        $forceTls = $scheme === 'https';
        $enabled = (bool) config('vini.realtime.enabled', true)
            && $supportedConnection
            && filled($configuredKey)
            && filled($host);

        return [
            'enabled' => $enabled,
            'driver' => $defaultConnection,
            'broadcaster' => 'pusher',
            'key' => $enabled ? $configuredKey : null,
            'host' => $enabled ? $host : null,
            'ws_port' => $enabled ? $port : null,
            'wss_port' => $enabled ? $port : null,
            'scheme' => $enabled ? $scheme : null,
            'force_tls' => $enabled ? $forceTls : false,
            'cluster' => $enabled && filled($cluster) ? $cluster : null,
            'auth_endpoint' => $enabled ? url('/broadcasting/auth') : null,
            'with_credentials' => $enabled && ! $request->expectsJson(),
        ];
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

    public function destroyProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'confirmation' => ['required', 'in:DELETE'],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
            'confirmation.in' => 'Type DELETE to confirm account deletion.',
        ]);

        $user = $request->user();

        if (! $user) {
            throw ValidationException::withMessages([
                'current_password' => ['User session is no longer active.'],
            ]);
        }

        $user->currentAccessToken()?->delete();
        $user->delete();

        return response()->json([
            'status' => 'deleted',
            'message' => 'Your account has been deleted successfully.',
        ]);
    }
}
