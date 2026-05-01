<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserModerationProfile;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class UserReputationService
{
    public function profileFor(User $user): UserModerationProfile
    {
        return UserModerationProfile::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['meta' => []],
        );
    }

    public function ensureCanSubmit(User $user): void
    {
        $profile = $this->profileFor($user);
        $now = now();

        if ($profile->banned_until && $profile->banned_until->isFuture()) {
            throw ValidationException::withMessages([
                'community' => 'Your community access is temporarily disabled.',
            ]);
        }

        if ($profile->muted_until && $profile->muted_until->isFuture()) {
            throw ValidationException::withMessages([
                'community' => 'You are temporarily muted from posting in the community.',
            ]);
        }
    }

    public function submissionGuards(User $user): array
    {
        $profile = $this->profileFor($user);
        $forceHold = (bool) $profile->is_force_hold;
        $isNewUser = (int) $profile->approved_posts_count < (int) config('moderation.limits.new_user_force_hold_posts', 3);
        $shadowActive = $profile->shadow_ban_until instanceof CarbonInterface && $profile->shadow_ban_until->isFuture();

        return [
            'force_hold' => $forceHold,
            'force_hold_reason' => $profile->force_hold_reason ?: ($isNewUser ? 'new_user_review' : null),
            'new_user' => $isNewUser,
            'shadow_ban_active' => $shadowActive,
            'profile' => $profile,
        ];
    }

    public function reportWeight(User $user): int
    {
        $profile = $this->profileFor($user);

        return $profile->trusted_score >= 2 && $profile->violation_count === 0 ? 2 : 1;
    }

    public function recordOutcome(User $user, string $action): UserModerationProfile
    {
        $profile = $this->profileFor($user);
        $meta = (array) ($profile->meta ?? []);

        if ($action === 'approve') {
            $profile->approved_posts_count++;
            $profile->trusted_score = min(5, (int) floor($profile->approved_posts_count / 10));
        } elseif ($action === 'hold') {
            $profile->held_posts_count++;
        } elseif ($action === 'block') {
            $profile->blocked_posts_count++;
            $profile->violation_count++;
            $profile->last_violation_at = now();

            if ($profile->violation_count === 1) {
                $profile->warning_count = max(1, (int) $profile->warning_count);
                $meta['latest_penalty'] = 'warning';
            } elseif ($profile->violation_count === 2) {
                $profile->is_force_hold = true;
                $profile->force_hold_reason = 'repeat_violation_force_hold';
                $meta['latest_penalty'] = 'force_hold';
            } elseif ($profile->violation_count === 3) {
                $profile->muted_until = now()->addDay();
                $meta['latest_penalty'] = 'mute_24h';
            } elseif ($profile->violation_count === 4) {
                $profile->banned_until = now()->addDays(7);
                $meta['latest_penalty'] = 'ban_7d';
            } else {
                $profile->banned_until = now()->addYears(10);
                $meta['latest_penalty'] = 'permanent_ban';
            }
        }

        $profile->meta = $meta;
        $profile->save();

        return $profile;
    }
}
