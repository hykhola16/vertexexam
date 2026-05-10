<?php

namespace App\Services;

use App\Models\RecommendationSnapshot;
use App\Models\User;

class RecommendationService
{
    public function fromCoach(User $user, array $coach): array
    {
        return $this->persist($user, [
            'title' => (string) ($coach['headline'] ?? 'Focused practice ready'),
            'reason' => (string) ($coach['summary'] ?? 'Follow the next guided study action.'),
            'action_type' => (string) data_get($coach, 'primary_cta.action_type', 'mixed_practice'),
            'payload' => (array) data_get($coach, 'primary_cta.payload', []),
        ]);
    }

    public function todayTargetFromCoach(array $coach, array $analytics = []): array
    {
        $progress = match ((string) ($coach['urgency_tone'] ?? 'steady')) {
            'high' => 84,
            'warm' => 72,
            'steady' => 64,
            default => min(100, (int) round(($analytics['attempted'] ?? 0) / 2)),
        };

        return [
            'title' => 'Today\'s Focus',
            'headline' => (string) ($coach['headline'] ?? 'Focused practice ready'),
            'reason' => (string) ($coach['summary'] ?? 'Follow the next guided study action.'),
            'progress' => $progress,
            'cta' => (string) data_get($coach, 'primary_cta.label', 'Start Study'),
            'action' => (string) data_get($coach, 'primary_cta.action_type', 'mixed_practice'),
            'payload' => (array) data_get($coach, 'primary_cta.payload', []),
        ];
    }

    public function nextStep(User $user): array
    {
        $ongoingSession = $user->taxonomyPracticeSessions()->where('status', 'in_progress')->latest()->first();
        if ($ongoingSession) {
            return $this->persist($user, [
                'title' => 'Continue your unfinished practice set',
                'reason' => 'You already started '.$ongoingSession->mode.' and still have momentum to convert.',
                'action_type' => 'practice_resume',
                'payload' => ['session_id' => $ongoingSession->id],
            ]);
        }

        $dueRevision = $user->taxonomyRevisionItems()->where('status', 'due')->count();
        if ($dueRevision > 0) {
            return $this->persist($user, [
                'title' => 'Clear your due revision bucket',
                'reason' => $dueRevision.' items are due today and will strengthen retention faster than new questions.',
                'action_type' => 'revision_due',
                'payload' => ['count' => $dueRevision],
            ]);
        }

        $subjects = app(AnalyticsService::class)->subjectPerformance($user);
        $weakest = collect($subjects)->sortBy('accuracy')->first();

        if ($weakest) {
            return $this->persist($user, [
                'title' => $weakest['name'].' needs recovery practice',
                'reason' => $weakest['accuracy'].'% accuracy means targeted timed drilling can lift readiness quickly.',
                'action_type' => 'weak_subject',
                'payload' => ['subject_id' => $weakest['id']],
            ]);
        }

        return $this->persist($user, [
            'title' => 'Start a fresh mixed practice session',
            'reason' => 'A short mixed set is the fastest way to build the next insight loop for your dashboard.',
            'action_type' => 'mixed_practice',
            'payload' => [],
        ]);
    }

    public function todayTarget(User $user): array
    {
        $recommendation = $this->nextStep($user);
        $analytics = app(AnalyticsService::class)->overview($user);

        return [
            'title' => 'Today\'s Focus',
            'headline' => $recommendation['title'],
            'reason' => $recommendation['reason'],
            'progress' => min(100, (int) round($analytics['attempted'] / 2)),
            'cta' => str_contains($recommendation['action_type'], 'revision') ? 'Start Revision' : 'Start Study',
            'action' => $recommendation['action_type'],
            'payload' => $recommendation['payload'],
        ];
    }

    protected function persist(User $user, array $recommendation): array
    {
        $selectedTaxonomyExamId = app(ExamCatalogBridgeService::class)->resolveTaxonomyExamId($user->selected_exam_id);
        $storedExamId = app(ExamCatalogBridgeService::class)->prepareStoredSelectedExamId(
            $selectedTaxonomyExamId,
            'recommendation_snapshots',
            'exam_id'
        );

        RecommendationSnapshot::updateOrCreate(
            [
                'user_id' => $user->id,
                'exam_id' => $storedExamId,
            ],
            $recommendation
        );

        return $recommendation;
    }
}
