<?php

namespace App\Services;

use App\Models\MockAttempt;
use App\Models\MockAttemptAnswer;
use App\Models\MockTest;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class MockService
{
    protected function loadAttemptPayload(MockAttempt $attempt): MockAttempt
    {
        $isReviewMode = $attempt->status === 'submitted';

        return $attempt->load([
            'answers' => fn ($query) => $query
                ->select([
                    'id',
                    'mock_attempt_id',
                    'question_id',
                    'selected_option_id',
                    ...($isReviewMode ? ['is_correct'] : []),
                    'is_marked_for_review',
                    'is_bookmarked',
                    'time_spent_seconds',
                    'position',
                ])
                ->orderBy('position'),
            'answers.question' => fn ($query) => $query->select([
                'id',
                'subject_id',
                'topic_id',
                'question_text',
                ...($isReviewMode ? ['explanation'] : []),
            ]),
            'answers.question.options' => fn ($query) => $query
                ->select([
                    'id',
                    'question_id',
                    'option_key',
                    'option_text',
                    ...($isReviewMode ? ['is_correct'] : []),
                ])
                ->orderBy('id'),
            'mockTest' => fn ($query) => $query->select([
                'id',
                'exam_id',
                'title',
                'duration_minutes',
                'question_count',
                'meta',
            ]),
            'mockTest.exam:id,name',
        ]);
    }

    public function start(User $user, MockTest $mockTest): MockAttempt
    {
        $guard = app(PlanService::class)->guardMock($user);

        if (! $guard['allowed']) {
            throw ValidationException::withMessages(['plan' => $guard['message']]);
        }

        $existing = MockAttempt::query()
            ->where('user_id', $user->id)
            ->where('mock_test_id', $mockTest->id)
            ->whereIn('status', ['in_progress', 'paused'])
            ->latest('id')
            ->first();

        if ($existing) {
            return $this->load($existing);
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

        return $this->load($attempt);
    }

    public function load(MockAttempt $attempt): MockAttempt
    {
        $attempt = $this->loadAttemptPayload($attempt);

        if (in_array($attempt->status, ['in_progress', 'paused'], true) && $attempt->time_remaining_seconds <= 0) {
            return $this->submit($attempt);
        }

        return $attempt;
    }

    public function answer(MockAttempt $attempt, array $payload): MockAttempt
    {
        $attempt = $this->load($attempt);

        if ($attempt->status === 'paused') {
            throw ValidationException::withMessages(['attempt' => 'This mock is paused. Resume it before answering.']);
        }

        if ($attempt->status === 'submitted') {
            return $attempt;
        }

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

        return $this->load($attempt->fresh());
    }

    public function pause(MockAttempt $attempt): MockAttempt
    {
        $attempt = $this->load($attempt);

        if ($attempt->status === 'submitted') {
            return $attempt;
        }

        if ($attempt->status === 'paused') {
            return $attempt;
        }

        if (! $attempt->can_pause) {
            throw ValidationException::withMessages(['attempt' => 'Pause is not available for this mock.']);
        }

        $attempt->update([
            'status' => 'paused',
            'paused_at' => now(),
        ]);

        return $this->load($attempt->fresh());
    }

    public function resume(MockAttempt $attempt): MockAttempt
    {
        $attempt = $this->load($attempt);

        if ($attempt->status === 'submitted') {
            return $attempt;
        }

        if ($attempt->status === 'in_progress') {
            return $attempt;
        }

        if ($attempt->status !== 'paused') {
            throw ValidationException::withMessages(['attempt' => 'This mock cannot be resumed.']);
        }

        $pausedFor = $attempt->paused_at?->diffInSeconds(now()) ?? 0;

        $attempt->update([
            'status' => 'in_progress',
            'paused_at' => null,
            'total_paused_seconds' => ((int) $attempt->total_paused_seconds) + $pausedFor,
        ]);

        return $this->load($attempt->fresh());
    }

    public function registerViolation(MockAttempt $attempt): MockAttempt
    {
        $attempt = $this->load($attempt);

        if ($attempt->status === 'submitted') {
            return $attempt;
        }

        $attempt->increment('violation_count');

        return $this->load($attempt->fresh());
    }

    public function submit(MockAttempt $attempt): MockAttempt
    {
        $attempt = $attempt->loadMissing('answers.question.subject', 'answers.question.topic', 'mockTest.exam');

        if ($attempt->status === 'submitted') {
            return $attempt;
        }

        $answers = $attempt->answers()->with('question.subject', 'question.topic')->get();
        $correct = $answers->where('is_correct', true)->count();
        $wrong = $answers->where('is_correct', false)->count();
        $skipped = $answers->whereNull('selected_option_id')->count();
        $total = max(1, $answers->count());
        $meta = $attempt->mockTest?->meta ?? [];
        $markPerQuestion = (float) ($meta['mark_per_question'] ?? 4);
        $negativeMark = (float) ($meta['negative_mark'] ?? 1);
        $score = (int) round(($correct * $markPerQuestion) - ($wrong * $negativeMark));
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
            'time_spent_seconds' => $attempt->elapsed_seconds,
            'submitted_at' => now(),
            'analysis' => [
                'weak_areas' => $weakAreas,
                'careless_mistakes' => $wrong > 0 ? max(1, (int) floor($wrong / 3)) : 0,
                'speed_flag' => $answers->avg('time_spent_seconds') > 65 ? 'Improve speed' : 'Speed is stable',
            ],
        ]);

        return $this->load($attempt->fresh());
    }
}
