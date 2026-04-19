<?php

namespace App\Services;

use App\Models\Bookmark;
use App\Models\Question;
use App\Models\RevisionItem;
use App\Models\User;

class RevisionService
{
    public function queue(User $user): array
    {
        return RevisionItem::query()
            ->with(['question.subject', 'question.topic'])
            ->where('user_id', $user->id)
            ->orderByRaw("CASE WHEN due_at IS NULL THEN 1 ELSE 0 END")
            ->orderBy('due_at')
            ->limit(8)
            ->get()
            ->map(fn (RevisionItem $item) => [
                'id' => $item->id,
                'source' => $item->source,
                'status' => $item->status,
                'due_at' => optional($item->due_at)->diffForHumans(),
                'subject' => $item->question?->subject?->name,
                'topic' => $item->question?->topic?->name,
                'question_id' => $item->question_id,
                'estimated_time' => ($item->meta['estimated_time'] ?? 4).' min',
            ])->toArray();
    }

    public function syncFromAnswer(User $user, Question $question, bool $isCorrect, string $source = 'wrong_question'): void
    {
        $item = RevisionItem::firstOrNew([
            'user_id' => $user->id,
            'question_id' => $question->id,
            'source' => $source,
        ]);

        $item->status = $isCorrect ? 'reviewed' : 'due';
        $item->strength_score = $isCorrect ? max(1, $item->strength_score + 1) : 0;
        $item->last_reviewed_at = now();
        $item->next_interval_days = $isCorrect ? min(14, max(1, $item->next_interval_days * 2)) : 1;
        $item->due_at = now()->addDays($item->next_interval_days);
        $item->meta = array_merge($item->meta ?? [], [
            'estimated_time' => 4,
        ]);
        $item->save();
    }

    public function toggleBookmark(User $user, Question $question, bool $bookmarked): void
    {
        if ($bookmarked) {
            Bookmark::firstOrCreate([
                'user_id' => $user->id,
                'question_id' => $question->id,
            ]);

            RevisionItem::firstOrCreate([
                'user_id' => $user->id,
                'question_id' => $question->id,
                'source' => 'bookmark',
            ], [
                'status' => 'due',
                'due_at' => now(),
                'next_interval_days' => 1,
            ]);

            return;
        }

        Bookmark::query()
            ->where('user_id', $user->id)
            ->where('question_id', $question->id)
            ->delete();
    }
}
