<?php

namespace App\Services\Auth;

use App\Events\StudentSessionUpdated;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

class StudentSingleSessionService
{
    public const WEB_SESSION_KEY = 'student_active_login_uuid';

    public const TOKEN_ABILITY_PREFIX = 'student-session:';

    public function activateWebSession(User $user, Request $request, string $platform = 'web'): string
    {
        if ($user->isAdmin()) {
            return '';
        }

        $loginUuid = $this->rotateActiveLogin($user, $platform);
        $request->session()->put(self::WEB_SESSION_KEY, $loginUuid);

        return $loginUuid;
    }

    public function issueMobileToken(User $user, string $tokenName = 'mobile-app', string $platform = 'android'): NewAccessToken
    {
        if ($user->isAdmin()) {
            return $user->createToken($tokenName);
        }

        $loginUuid = $this->rotateActiveLogin($user, $platform);

        return $user->createToken($tokenName, [
            self::TOKEN_ABILITY_PREFIX.$loginUuid,
        ]);
    }

    public function activeLoginUuid(User $user): string
    {
        return trim((string) $user->student_active_login_uuid);
    }

    public function requestLoginUuid(Request $request): string
    {
        $token = $request->user()?->currentAccessToken();

        if ($token && $this->tokenAllowsBypass($token)) {
            return $this->activeLoginUuid($request->user());
        }

        if ($token) {
            return $this->tokenLoginUuid($token);
        }

        return trim((string) $request->session()->get(self::WEB_SESSION_KEY, ''));
    }

    public function tokenLoginUuid(?PersonalAccessToken $token): string
    {
        foreach ((array) ($token?->abilities ?? []) as $ability) {
            $normalized = trim((string) $ability);
            if (str_starts_with($normalized, self::TOKEN_ABILITY_PREFIX)) {
                return substr($normalized, strlen(self::TOKEN_ABILITY_PREFIX));
            }
        }

        return '';
    }

    public function tokenAllowsBypass(?PersonalAccessToken $token): bool
    {
        return in_array('*', (array) ($token?->abilities ?? []), true);
    }

    protected function rotateActiveLogin(User $user, string $platform): string
    {
        $loginUuid = (string) Str::uuid();

        DB::transaction(function () use ($user, $platform, $loginUuid): void {
            $freshUser = User::query()->lockForUpdate()->find($user->getKey());

            if (! $freshUser || $freshUser->isAdmin()) {
                return;
            }

            $freshUser->tokens()->delete();

            if (config('session.driver') === 'database') {
                DB::table((string) config('session.table', 'sessions'))
                    ->where('user_id', $freshUser->getKey())
                    ->delete();
            }

            $freshUser->forceFill([
                'student_active_login_uuid' => $loginUuid,
                'student_active_login_platform' => $platform,
                'student_active_login_at' => now(),
            ])->saveQuietly();
        });

        $user->forceFill([
            'student_active_login_uuid' => $loginUuid,
            'student_active_login_platform' => $platform,
            'student_active_login_at' => now(),
        ])->syncOriginal();

        $this->dispatchSessionUpdatedEvent($user, $loginUuid, $platform);

        return $loginUuid;
    }

    protected function dispatchSessionUpdatedEvent(User $user, string $loginUuid, string $platform): void
    {
        try {
            event(new StudentSessionUpdated(
                userId: (int) $user->getKey(),
                activeLoginUuid: $loginUuid,
                platform: $platform,
            ));
        } catch (Throwable $exception) {
            Log::warning('student single-session realtime broadcast failed', [
                'user_id' => $user->getKey(),
                'platform' => $platform,
                'broadcast_driver' => (string) config('broadcasting.default', 'null'),
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
