<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UserPresenceService
{
    public function touch(?User $user, ?Request $request = null): void
    {
        if (! $user) {
            return;
        }

        $now = now();
        $today = $now->toDateString();

        if (! $user->last_seen_at || $user->last_seen_at->lt($now->copy()->subMinutes(5))) {
            $user->forceFill([
                'last_seen_at' => $now,
            ])->saveQuietly();
        }

        $payload = array_filter([
            'ip' => $request?->ip(),
            'user_agent' => $request ? (string) $request->userAgent() : null,
        ], static fn ($value) => $value !== null && $value !== '');

        $row = [
            'user_id' => $user->id,
            'action' => 'daily_seen',
            'payload' => $payload === [] ? null : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (Schema::hasColumn('user_activity_logs', 'activity_date')) {
            $row['activity_date'] = $today;
        }

        DB::table('user_activity_logs')->insertOrIgnore($row);
    }
}
