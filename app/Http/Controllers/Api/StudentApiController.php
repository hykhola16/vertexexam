<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Services\AccountDeletionService;
use App\Services\Auth\StudentSingleSessionService;
use App\Services\Payments\CashfreeService;
use App\Services\Payments\CoinWalletService;
use App\Services\ProfileUpdateVerificationService;
use App\Services\StudentDashboardService;
use App\Services\StudentDashboardSnapshotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class StudentApiController extends Controller
{
    public function bootstrap(Request $request, StudentDashboardService $dashboardService): JsonResponse
    {
        $platform = strtolower(trim((string) $request->header('X-Client-Platform', 'app')));
        if (! in_array($platform, ['web', 'app'], true)) {
            $platform = 'app';
        }

        $payload = $dashboardService->bootstrap($request->user(), $platform);
        $payload = $this->appendStudentRuntimeContext($request, $payload);

        return response()->json($payload);
    }

    public function bootstrapShell(Request $request, StudentDashboardService $dashboardService): JsonResponse
    {
        $platform = strtolower(trim((string) $request->header('X-Client-Platform', 'app')));
        if (! in_array($platform, ['web', 'app'], true)) {
            $platform = 'app';
        }

        $payload = $dashboardService->shell($request->user(), $platform);
        $payload = $this->appendStudentRuntimeContext($request, $payload);

        return response()->json($payload);
    }

    public function homeSummary(Request $request, StudentDashboardSnapshotService $snapshotService): JsonResponse
    {
        return response()->json($snapshotService->summaryPayload($request->user()));
    }

    public function catalog(Request $request, StudentDashboardService $dashboardService): JsonResponse
    {
        return response()->json($dashboardService->catalog($request->user()));
    }

    public function mockCenter(Request $request, StudentDashboardService $dashboardService): JsonResponse
    {
        $data = $request->validate([
            'history_cursor' => ['nullable', 'string', 'max:120'],
            'history_limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        return response()->json($dashboardService->mockCenter(
            $request->user(),
            (int) ($data['history_limit'] ?? 10),
            $data['history_cursor'] ?? null,
        ));
    }

    public function pricing(Request $request, StudentDashboardService $dashboardService): JsonResponse
    {
        return response()->json($dashboardService->pricing($request->user()));
    }

    private function resolveViniRealtimeConfig(Request $request): array
    {
        $defaultConnection = (string) config('broadcasting.default', 'null');
        $supportedConnection = in_array($defaultConnection, ['reverb', 'pusher'], true);
        $connection = (array) config("broadcasting.connections.{$defaultConnection}", []);
        $options = (array) ($connection['options'] ?? []);

        $configuredKey = (string) ($connection['key'] ?? '');
        $cluster = (string) (config('vini.realtime.public_cluster') ?: ($options['cluster'] ?? ''));
        $cluster = filled($cluster) ? $cluster : 'mt1';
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
            'cluster' => $enabled ? $cluster : null,
            'auth_endpoint' => $enabled ? url('/broadcasting/auth') : null,
            'with_credentials' => $enabled && ! $request->expectsJson(),
        ];
    }

    public function profile(
        Request $request,
        CoinWalletService $coinWalletService,
        AccountDeletionService $accountDeletionService,
        ProfileUpdateVerificationService $profileUpdateVerificationService,
        StudentDashboardService $dashboardService,
    ): JsonResponse {
        $user = $request->user()->fresh()->load('aiCoinBalance');
        $latestSubscription = Subscription::query()
            ->with('pricingPlan')
            ->where('user_id', $user->id)
            ->orderByDesc('ends_at')
            ->latest('id')
            ->first();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'plan_type' => $user->plan_type,
                'premium_active' => (bool) $user->premium_ends_at && $user->premium_ends_at->isFuture(),
                'premium_ends_at' => optional($user->premium_ends_at)->toIso8601String(),
                'billing_last_synced_at' => $dashboardService->billingLastSyncedAt($user),
                'account_deletion_request' => $accountDeletionService->payload($accountDeletionService->pendingForUser($user)),
                'profile_update_verification' => $profileUpdateVerificationService->payload($profileUpdateVerificationService->pendingForUser($user)),
            ],
            'subscription' => $latestSubscription ? [
                'id' => $latestSubscription->id,
                'plan_name' => $latestSubscription->pricingPlan?->name,
                'billing_cycle' => $latestSubscription->billing_cycle,
                'status' => $latestSubscription->status,
                'source' => data_get($latestSubscription->meta, 'source'),
                'starts_at' => optional($latestSubscription->starts_at)->toIso8601String(),
                'ends_at' => optional($latestSubscription->ends_at)->toIso8601String(),
            ] : null,
            'wallet' => [
                'coins_balance' => $coinWalletService->balanceFor($user),
            ],
        ]);
    }

    public function updateProfile(
        Request $request,
        ProfileUpdateVerificationService $profileUpdateVerificationService,
        StudentDashboardSnapshotService $snapshotService,
    ): JsonResponse {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:25'],
            'state' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'preferred_language' => ['required', 'string', 'max:30'],
            'selected_exam_id' => ['nullable', 'exists:taxonomy_exams,id'],
            'target_exam_date' => ['nullable', 'date'],
            // Mobile gallery images can be large originals even when we later optimize them to <= 50 KB.
            'avatar' => ['nullable', 'file', 'max:12288'],
        ]);

        if (filled($data['email'] ?? null) && strcasecmp((string) $data['email'], (string) $request->user()->email) !== 0) {
            throw ValidationException::withMessages([
                'email' => 'Email address is locked. Contact support to change it.',
            ]);
        }

        if (! $profileUpdateVerificationService->requiresOtp($request->user(), $data)) {
            $user = $profileUpdateVerificationService->applyDirectUpdate(
                $request->user(),
                $data,
                $request->file('avatar')
            );
            $snapshotService->scheduleRebuild($user);

            return response()->json([
                'status' => 'saved',
                'message' => 'Profile updated successfully.',
                'user' => $user,
            ]);
        }

        $verification = $profileUpdateVerificationService->start(
            $request->user(),
            $data,
            $request->is('api/*') ? 'android_app' : 'student_app',
            $request->file('avatar')
        );

        return response()->json([
            'status' => 'otp_sent',
            'message' => sprintf(
                'OTP sent to your WhatsApp number %s. Verify it to save your profile changes.',
                $verification->delivery_destination
            ),
            'verification' => $profileUpdateVerificationService->payload($verification),
        ], 202);
    }

    public function resendProfileUpdateOtp(Request $request, ProfileUpdateVerificationService $profileUpdateVerificationService): JsonResponse
    {
        $verification = $request->validate([
            'verification_token' => ['required', 'string'],
        ]);

        $pendingVerification = $profileUpdateVerificationService->pendingForUserToken($request->user(), $verification['verification_token']);

        if (! $pendingVerification) {
            throw ValidationException::withMessages([
                'verification_token' => 'This profile update session is no longer active. Start again.',
            ]);
        }

        $resent = $profileUpdateVerificationService->resend($pendingVerification);

        return response()->json([
            'status' => 'otp_sent',
            'message' => sprintf(
                'A fresh OTP has been sent to your WhatsApp number %s.',
                $resent->delivery_destination
            ),
            'verification' => $profileUpdateVerificationService->payload($resent),
        ]);
    }

    public function verifyProfileUpdate(Request $request, ProfileUpdateVerificationService $profileUpdateVerificationService): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string'],
            'otp' => ['required', 'digits:6'],
        ]);

        $pendingVerification = $profileUpdateVerificationService->forUserToken($request->user(), $data['verification_token']);

        if (! $pendingVerification) {
            throw ValidationException::withMessages([
                'verification_token' => 'This profile update session is no longer active. Start again.',
            ]);
        }

        if ($pendingVerification->status === 'verified') {
            return response()->json([
                'status' => 'verified',
                'message' => 'Profile updated successfully.',
                'user' => $request->user()->fresh(),
            ]);
        }

        $user = $profileUpdateVerificationService->verify($pendingVerification, $data['otp']);
        app(StudentDashboardSnapshotService::class)->scheduleRebuild($user);

        return response()->json([
            'status' => 'verified',
            'message' => 'Profile updated successfully.',
            'user' => $user,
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

    public function destroyProfile(Request $request, AccountDeletionService $accountDeletionService): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            throw ValidationException::withMessages([
                'current_password' => ['User session is no longer active.'],
            ]);
        }

        $existingRequest = $accountDeletionService->pendingForUser($user);
        if ($existingRequest) {
            return response()->json([
                'status' => 'scheduled',
                'message' => 'Your account deletion is already scheduled. You can still withdraw this request before it is processed.',
                'deletion_request' => $accountDeletionService->payload($existingRequest),
            ]);
        }

        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'confirmation' => ['required', 'in:DELETE'],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
            'confirmation.in' => 'Type DELETE to confirm account deletion.',
        ]);

        $scheduledRequest = $accountDeletionService->request($user, $request->is('api/*') ? 'android_app' : 'student_app', [
            'guard' => $request->is('api/*') ? 'sanctum' : 'web',
        ]);

        return response()->json([
            'status' => 'scheduled',
            'message' => sprintf(
                'Your account will be deleted after %s. You can withdraw this request anytime before then.',
                optional($scheduledRequest->scheduled_for)->toFormattedDateString()
            ),
            'deletion_request' => $accountDeletionService->payload($scheduledRequest),
        ]);
    }

    public function withdrawDeletionRequest(Request $request, AccountDeletionService $accountDeletionService): JsonResponse
    {
        $withdrawnRequest = $accountDeletionService->withdraw($request->user());

        return response()->json([
            'status' => 'withdrawn',
            'message' => 'Your account deletion request has been withdrawn.',
            'deletion_request' => $accountDeletionService->payload($withdrawnRequest),
        ]);
    }

    private function appendStudentRuntimeContext(Request $request, array $payload): array
    {
        $payload['platform'] = is_array($payload['platform'] ?? null) ? $payload['platform'] : [];
        $payload['platform']['realtime'] = array_merge(
            is_array($payload['platform']['realtime'] ?? null) ? $payload['platform']['realtime'] : [],
            ['vini' => $this->resolveViniRealtimeConfig($request)]
        );
        $cashfreeConfigured = app(CashfreeService::class)->configured();
        $alternativeBillingEnabled = (bool) config('alternative_billing.enabled') && $cashfreeConfigured;
        $payload['platform']['billing'] = array_merge(
            is_array($payload['platform']['billing'] ?? null) ? $payload['platform']['billing'] : [],
            [
                'alternative_billing' => [
                    'enabled' => $alternativeBillingEnabled,
                    'server_configured' => $alternativeBillingEnabled,
                    'google_play_user_choice_enabled' => $alternativeBillingEnabled,
                    'program' => (string) config('alternative_billing.program', 'USER_CHOICE_BILLING'),
                    'requested_program' => (string) config('alternative_billing.program', 'USER_CHOICE_BILLING'),
                    'countries' => array_values((array) config('alternative_billing.countries', ['IN'])),
                    'package_name' => (string) config('google_play.package_name', 'in.vertexexam.app'),
                ],
            ]
        );
        $payload['auth'] = array_merge(
            is_array($payload['auth'] ?? null) ? $payload['auth'] : [],
            [
                'session_uuid' => trim((string) $request->user()?->student_active_login_uuid),
                'session_storage_key' => StudentSingleSessionService::WEB_SESSION_KEY,
            ]
        );

        return $payload;
    }
}
