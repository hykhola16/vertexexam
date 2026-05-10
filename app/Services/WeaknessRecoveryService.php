<?php

namespace App\Services;

use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\User;

class WeaknessRecoveryService
{
    public function __construct(
        protected AnalyticsService $analyticsService,
    ) {
    }

    public function forUser(User $user): array
    {
        return $this->buildPlan($user);
    }

    public function buildPlan(User $user): array
    {
        try {
            $weakestSubject = collect($this->analyticsService->subjectPerformance($user))
                ->filter(fn (array $subject) => (int) ($subject['attempts'] ?? 0) > 0)
                ->sortBy('accuracy')
                ->first();

            $topWeakMaster = TaxonomyUserMasterTopicWeakness::query()
                ->with(['masterTopic.subject', 'subject'])
                ->where('user_id', $user->id)
                ->orderByDesc('weakness_index')
                ->first();

            if (! $weakestSubject && ! $topWeakMaster) {
                return [
                    'headline' => null,
                    'summary' => 'Abhi enough performance data available nahi hai. 2-3 mocks complete karenge to weakness plan aur accurate ho jayega.',
                    'subject' => null,
                ];
            }

            $subjectName = $weakestSubject['name'] ?? $topWeakMaster?->subject?->name ?? null;
            $topicName = $topWeakMaster?->masterTopic?->name;
            $accuracy = $weakestSubject['accuracy'] ?? null;
            $attempts = (int) ($weakestSubject['attempts'] ?? 0);

            $summary = $topicName
                ? sprintf('Sabse pehle %s ke andar %s par recovery practice rakhiye.', $subjectName ?? 'is area', $topicName)
                : sprintf('%s par short daily recovery practice rakhiye.', $subjectName ?? 'Weak area');

            if ($accuracy !== null) {
                $summary .= sprintf(' Current accuracy %s%% hai', round((float) $accuracy, 1));
                if ($attempts > 0) {
                    $summary .= sprintf(' across %d attempts.', $attempts);
                } else {
                    $summary .= '.';
                }
            }

            return [
                'headline' => $topicName ?: $subjectName,
                'summary' => trim($summary),
                'subject' => $subjectName,
                'topic' => $topicName,
            ];
        } catch (\Throwable) {
            return [
                'headline' => null,
                'summary' => 'Weakness recovery signal abhi unavailable hai.',
                'subject' => null,
            ];
        }
    }

    public function getPlan(User $user): array
    {
        return $this->buildPlan($user);
    }

    public function recommend(User $user): array
    {
        return $this->buildPlan($user);
    }
}
