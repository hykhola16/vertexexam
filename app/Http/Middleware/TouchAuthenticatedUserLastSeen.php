<?php

namespace App\Http\Middleware;

use App\Models\UserActivityLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TouchAuthenticatedUserLastSeen
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && (! $user->last_seen_at || $user->last_seen_at->lt(now()->subMinutes(5)))) {
            $user->forceFill([
                'last_seen_at' => now(),
            ])->saveQuietly();
        }

        if ($user) {
            $today = now()->toDateString();
            $hasDailySeenLog = UserActivityLog::query()
                ->where('user_id', $user->id)
                ->where('action', 'daily_seen')
                ->whereDate('created_at', $today)
                ->exists();

            if (! $hasDailySeenLog) {
                UserActivityLog::query()->create([
                    'user_id' => $user->id,
                    'action' => 'daily_seen',
                    'payload' => [
                        'ip' => $request->ip(),
                        'user_agent' => (string) $request->userAgent(),
                    ],
                ]);
            }
        }

        return $next($request);
    }
}
