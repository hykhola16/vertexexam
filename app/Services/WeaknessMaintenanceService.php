<?php

namespace App\Services;

use App\Models\MockAttempt;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Collection;

class WeaknessMaintenanceService
{
    public function rebuildForUser(User $user): array
    {
        $attempts = MockAttempt::query()
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get();

        $processed = 0;
        $topicPerformanceService = app(TopicPerformanceService::class);

        $user->topicPerformances()->delete();

        foreach ($attempts as $attempt) {
            $analysis = is_array($attempt->analysis) && array_key_exists('topics', $attempt->analysis)
                ? $attempt->analysis
                : app(WeaknessDetectionService::class)->analyze(
                    $attempt->loadMissing('mockTest', 'answers.selectedOption', 'answers.question.topic.subject', 'answers.question.options')
                );

            if ($analysis !== $attempt->analysis) {
                $attempt->update(['analysis' => $analysis]);
            }

            $attempt = $attempt->fresh(['mockTest', 'user']);
            if ($topicPerformanceService->contributesToLongitudinalAnalysis($attempt)) {
                $topicPerformanceService->syncForAttempt($attempt, $analysis);
            }
            $processed++;
        }

        $global = app(GlobalWeaknessService::class)->computeForUser($user->fresh());

        return [
            'attempts_processed' => $processed,
            'global_rows' => $global->count(),
        ];
    }

    public function allTopicsListForUser(User $user): Collection
    {
        $query = Topic::query()
            ->with('subject')
            ->orderBy('subject_id')
            ->orderBy('display_order')
            ->orderBy('name');

        if ($user->selected_exam_id) {
            $query->whereHas('subject', fn ($builder) => $builder->where('exam_id', $user->selected_exam_id));
        }

        return $query->get(['id', 'subject_id', 'name', 'display_order']);
    }
}
