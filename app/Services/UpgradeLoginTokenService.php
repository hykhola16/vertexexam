<?php

namespace App\Services;

use App\Models\UpgradeLoginToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UpgradeLoginTokenService
{
    public function issue(User $user, array $context = []): array
    {
        $source = (string) ($context['source'] ?? 'android');
        $returnUrl = $context['return_url'] ?? null;
        $expiresAt = now()->addMinutes((int) ($context['expires_in_minutes'] ?? 5));
        $plainToken = Str::random(64);

        UpgradeLoginToken::query()
            ->where('user_id', $user->id)
            ->where('source', $source)
            ->whereNull('used_at')
            ->delete();

        UpgradeLoginToken::query()
            ->where('expires_at', '<', now())
            ->delete();

        UpgradeLoginToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plainToken),
            'source' => $source,
            'return_url' => $returnUrl,
            'expires_at' => $expiresAt,
            'meta' => [
                'issued_at' => now()->toIso8601String(),
            ],
        ]);

        return [
            'token' => $plainToken,
            'expires_at' => $expiresAt,
            'upgrade_url' => route('upgrade.access', ['token' => $plainToken]),
        ];
    }

    public function consume(string $plainToken, ?Request $request = null): ?UpgradeLoginToken
    {
        $tokenHash = hash('sha256', $plainToken);

        return DB::transaction(function () use ($tokenHash, $request) {
            $token = UpgradeLoginToken::query()
                ->with('user')
                ->lockForUpdate()
                ->where('token_hash', $tokenHash)
                ->first();

            if (! $token || $token->used_at || $token->expires_at->isPast()) {
                return null;
            }

            $token->forceFill([
                'used_at' => now(),
                'last_ip' => $request?->ip(),
                'last_user_agent' => Str::limit((string) $request?->userAgent(), 255, ''),
            ])->save();

            return $token->fresh('user');
        });
    }
}
