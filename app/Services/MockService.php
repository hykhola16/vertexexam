<?php

namespace App\Services;

use App\Models\MockAttempt;
use App\Models\MockAttemptAnswer;
use App\Models\MockTest;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class MockService
{
    public function start(User $user, MockTest $mockTest): MockAttempt
    {
        $guard = app(PlanService::class)->guardMock($user);

        if (! $guard['allowed']) {
            throw ValidationException::withMessages(['plan' => $guard['message']]);
        }

        $attempt = MockAttempt::create([
            'mock_test_id' => $mockTest->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);

        foreach ($mockTest->questions as $question) {
            MockAttemptAnswer::create([
                'mock_attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'position' => $question->pivot->position,
            ]);
        }

        return $attempt->load('answers.question.options', 'answers.question.subject', 'answers.question.topic', 'mockTest.exam');
    }

    public function answer(MockAttempt $attempt, array $payload): MockAttempt
    {
        $answer = $attempt->answers()->whereKey($payload['answer_id'])->firstOrFail();
        $question = $answer->question()->with('options')->firstOrFail();
        $selected = $question->options->firstWhere('id', $payload['selected_option_id'] ?? null);

        $answer->update([
            'selected_option_id' => $selected?->id,
            'is_correct' => $selected?->is_correct,
            'is_marked_for_review' => (bool) ($payload['mark_for_review'] ?? false),
            'is_bookmarked' => (bool) ($payload['bookmark'] ?? false),
            'time_spent_seconds' => (int) ($payload['time_spent_seconds'] ?? 0),
        ]);

        app(RevisionService::class)->syncFromAnswer($attempt->user, $question, (bool) $selected?->is_correct, 'mock_error');
        app(RevisionService::class)->toggleBookmark($attempt->user, $question, (bool) ($payload['bookmark'] ?? false));

        return $attempt->fresh('answers.question.options', 'answers.question.subject', 'answers.question.topic', 'mockTest');
    }

    public function submit(MockAttempt $attempt): MockAttempt
    {
        $answers = $attempt->answers()->with('question.subject', 'question.topic')->get();
        $correct = $answers->where('is_correct', true)->count();
        $wrong = $answers->where('is_correct', false)->count();
        $skipped = $answers->whereNull('selected_option_id')->count();
        $total = max(1, $answers->count());
        $score = ($correct * 4) - $wrong;
        $accuracy = round(($correct / $total) * 100, 1);

        $weakAreas = $answers
            ->where('is_correct', false)
            ->groupBy(fn ($answer) => $answer->question?->topic?->name ?? 'General')
            ->map->count()
            ->sortDesc()
            ->take(3)
            ->toArray();

        $attempt->update([
            'status' => 'submitted',
            'score' => $score,
            'accuracy' => $accuracy,
            'correct_count' => $correct,
            'wrong_count' => $wrong,
            'skipped_count' => $skipped,
            'time_spent_seconds' => $answers->sum('time_spent_seconds'),
            'submitted_at' => now(),
            'analysis' => [
                'weak_areas' => $weakAreas,
                'careless_mistakes' => $wrong > 0 ? max(1, (int) floor($wrong / 3)) : 0,
                'speed_flag' => $answers->avg('time_spent_seconds') > 65 ? 'Improve speed' : 'Speed is stable',
            ],
        ]);

        return $attempt->fresh('answers.question.subject', 'answers.question.topic', 'mockTest.exam');
    }
}
