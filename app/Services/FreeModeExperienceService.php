<?php

namespace App\Services;

use App\Models\User;

class FreeModeExperienceService
{
    public function appliesTo(User $user, ?string $plan = null): bool
    {
        $resolvedPlan = $plan ?: app(PlanService::class)->syncUserPlan($user);

        if ($resolvedPlan !== 'free') {
            return false;
        }

        return $this->hasExpiredTrial($user);
    }

    public function payload(User $user, ?string $plan = null): array
    {
        $resolvedPlan = $plan ?: app(PlanService::class)->syncUserPlan($user);
        $enabled = $this->appliesTo($user, $resolvedPlan);
        $mockUsage = app(PlanService::class)->mockUsage($user);
        $weeklyRemaining = max(0, 1 - (int) ($mockUsage['week'] ?? 0));
        $freePracticePayload = $this->freePracticePayload($user);
        $upgradeNotice = 'Premium access unlocks only after secure purchase verification.';

        return [
            'enabled' => $enabled,
            'source' => $enabled ? 'expired_trial_default' : null,
            'trial_ended_at' => optional($user->trial_ends_at)->toDateString(),
            'upgrade_notice' => $upgradeNotice,
            'home_banner' => ! $enabled ? null : [
                'id' => 'free-mode-banner',
                'eyebrow' => 'Free Mode',
                'title' => 'Your 2-day trial has ended',
                'subtitle' => sprintf(
                    'Your progress is safe. Continue with %d daily practice questions and %d weekly full mock.',
                    10,
                    1
                ),
                'cta' => $freePracticePayload ? 'Start Free Practice' : 'Complete Profile',
                'tone' => 'green',
                'image_url' => null,
                'action_type' => $freePracticePayload ? 'practice' : 'profile',
                'payload' => $freePracticePayload ?: ['notice' => $upgradeNotice],
            ],
            'home' => [
                'eyebrow' => 'Free Mode',
                'title' => 'Your trial has ended, but your account is still active',
                'subtitle' => 'Keep practicing for free, review your progress, and manage your access anytime when you want Mentor and the full test library back.',
                'chips' => [
                    '10 daily practice questions',
                    '1 weekly full mock',
                    'Progress stays saved',
                ],
                'primary_cta' => [
                    'label' => $freePracticePayload ? 'Start Free Practice' : 'Finish Profile',
                    'action_type' => $freePracticePayload ? 'practice' : 'profile',
                    'payload' => $freePracticePayload ?: ['notice' => $upgradeNotice],
                ],
                'secondary_cta' => [
                    'label' => 'Upgrade Plan',
                    'action_type' => 'profile',
                    'payload' => ['notice' => $upgradeNotice],
                ],
            ],
            'mentor' => [
                'title' => 'AI Mentor is available in Premium',
                'subtitle' => 'Manage your access to unlock weak-topic guidance, smart practice sets, coverage-gap recovery, and personalized AI recommendations.',
                'benefits' => [
                    'Weak-topic guided practice',
                    'Coverage-gap recovery sets',
                    'Smart subject improvement lanes',
                    'Personalized mentor recommendations',
                ],
                'primary_cta' => [
                    'label' => 'Upgrade Plan',
                    'action_type' => 'profile',
                    'payload' => ['notice' => $upgradeNotice],
                ],
                'secondary_cta' => [
                    'label' => $freePracticePayload ? 'Go to Free Practice' : 'Back to Profile',
                    'action_type' => $freePracticePayload ? 'practice' : 'profile',
                    'payload' => $freePracticePayload ?: ['notice' => $upgradeNotice],
                ],
            ],
            'mock' => [
                'title' => 'Free Mode keeps 1 weekly full mock active',
                'subtitle' => 'Use your weekly full mock carefully. Subject, topic, and PYQ tests are locked in free mode.',
                'weekly_remaining' => $weeklyRemaining,
                'allowed_view' => 'full',
                'locked_views' => ['subject', 'topic', 'pyq'],
                'locked_message' => 'Subject, topic, and PYQ tests are locked in free mode. Upgrade your plan to unlock them.',
                'limit_note' => $weeklyRemaining > 0
                    ? sprintf('%d weekly full mock remaining in free mode.', $weeklyRemaining)
                    : 'Your weekly free full mock has been used. Upgrade your plan for more tests or wait for the weekly reset.',
                'upgrade_cta' => [
                    'label' => 'Upgrade Plan',
                    'action_type' => 'profile',
                    'payload' => ['notice' => $upgradeNotice],
                ],
            ],
        ];
    }

    protected function hasExpiredTrial(User $user): bool
    {
        return (bool) $user->trial_ends_at && $user->trial_ends_at->isPast();
    }

    protected function freePracticePayload(User $user): ?array
    {
        $taxonomyExamId = app(ExamCatalogBridgeService::class)->resolveTaxonomyExamId($user->selected_exam_id);

        if (! $taxonomyExamId) {
            return null;
        }

        return [
            'exam_id' => $taxonomyExamId,
            'subject_id' => null,
            'topic_id' => null,
            'mode' => 'mixed',
            'question_count' => 10,
            'difficulty' => null,
            'timed' => false,
            'language' => $user->preferred_language ?: 'english',
            'explanation_mode' => 'smart',
        ];
    }
}
