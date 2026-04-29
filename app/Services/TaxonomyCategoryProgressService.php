<?php

namespace App\Services;

use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyUserCategoryProgress;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class TaxonomyCategoryProgressService
{
    public function sync(User $user): void
    {
        $mockStats = DB::table('taxonomy_mock_attempt_answers as tmaa')
            ->join('taxonomy_mock_attempts as tma', 'tma.id', '=', 'tmaa.taxonomy_mock_attempt_id')
            ->join('taxonomy_questions as tq', 'tq.id', '=', 'tmaa.taxonomy_question_id')
            ->selectRaw('tq.taxonomy_category_topic_id as category_id, COUNT(tmaa.id) as total_questions, MAX(COALESCE(tma.submitted_at, tma.updated_at, tma.created_at)) as last_seen_at')
            ->where('tma.user_id', $user->id)
            ->where('tma.status', 'submitted')
            ->groupBy('tq.taxonomy_category_topic_id')
            ->get()
            ->keyBy('category_id');

        $practiceStats = DB::table('taxonomy_practice_session_questions as tpsq')
            ->join('taxonomy_practice_sessions as tps', 'tps.id', '=', 'tpsq.taxonomy_practice_session_id')
            ->join('taxonomy_questions as tq', 'tq.id', '=', 'tpsq.taxonomy_question_id')
            ->selectRaw('tq.taxonomy_category_topic_id as category_id, COUNT(tpsq.id) as total_questions, MAX(COALESCE(tps.completed_at, tps.updated_at, tps.started_at)) as last_seen_at')
            ->where('tps.user_id', $user->id)
            ->where('tps.status', 'completed')
            ->groupBy('tq.taxonomy_category_topic_id')
            ->get()
            ->keyBy('category_id');

        $categoryIds = collect($mockStats->keys())
            ->merge($practiceStats->keys())
            ->unique()
            ->values();

        if ($categoryIds->isEmpty()) {
            TaxonomyUserCategoryProgress::query()->where('user_id', $user->id)->delete();

            return;
        }

        foreach ($categoryIds as $categoryId) {
            $mock = $mockStats->get($categoryId);
            $practice = $practiceStats->get($categoryId);
            $lastPracticeDate = collect([
                $mock->last_seen_at ?? null,
                $practice->last_seen_at ?? null,
            ])->filter()->map(fn ($value) => CarbonImmutable::parse($value, 'UTC'))->sortByDesc(fn ($value) => $value->timestamp)->first();

            TaxonomyUserCategoryProgress::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'taxonomy_category_topic_id' => (int) $categoryId,
                ],
                [
                    'mock_questions_practiced' => (int) ($mock->total_questions ?? 0),
                    'practice_questions_practiced' => (int) ($practice->total_questions ?? 0),
                    'total_questions_practiced' => (int) ($mock->total_questions ?? 0) + (int) ($practice->total_questions ?? 0),
                    'last_practice_date' => $lastPracticeDate,
                ]
            );
        }

        TaxonomyUserCategoryProgress::query()
            ->where('user_id', $user->id)
            ->whereNotIn('taxonomy_category_topic_id', $categoryIds)
            ->delete();
    }
}
