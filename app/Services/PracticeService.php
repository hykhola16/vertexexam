<?php

namespace App\Services;

use App\Models\PracticeSession;
use App\Models\PracticeSessionQuestion;
use App\Models\Question;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class PracticeService
{
    public function createSession(User $user, array $payload): PracticeSession
    {
        $guard = app(PlanService::class)->guardPractice(
            $user,
            $payload['subject_id'] ?? null,
            (int) ($payload['question_count'] ?? 10),
            $payload['mode'] ?? 'mixed'
        );

        if (! $guard['allowed']) {
            throw ValidationException::withMessages(['plan' => $guard['message']]);
        }

        $query = Question::query()
            ->with('options')
            ->where('exam_id', $payload['exam_id'])
            ->where('is_active', true);

        if (! empty($payload['question_ids'])) {
            $query->whereIn('id', $payload['question_ids']);
        }

        if (! empty($payload['subject_id'])) {
            $query->where('subject_id', $payload['subject_id']);
        }

        if (! empty($payload['topic_id'])) {
            $query->where('topic_id', $payload['topic_id']);
        }

        $difficulty = $guard['difficulty'] ?? ($payload['difficulty'] ?? null);
        if ($difficulty) {
            $query->where('difficulty', $difficulty);
        }

        if (($payload['mode'] ?? null) === 'pyq') {
            $query->where('is_pyq', true);
        }

        if (($payload['mode'] ?? null) === 'weak_subject') {
            $weakSubject = collect(app(AnalyticsService::class)->subjectPerformance($user))->sortBy('accuracy')->first();
            if ($weakSubject) {
                $query->where('subject_id', $weakSubject['id']);
            }
        }

        $questions = empty($payload['question_ids'])
            ? $query->inRandomOrder()->limit($guard['count'])->get()
            : $query->limit($guard['count'])->get();

        if (! empty($payload['question_ids'])) {
            $orderMap = array_flip(array_map('intval', $payload['question_ids']));
            $questions = $questions
                ->sortBy(fn (Question $question) => $orderMap[$question->id] ?? PHP_INT_MAX)
                ->values();
        }

        if ($questions->isEmpty()) {
            throw ValidationException::withMessages(['questions' => 'No questions available for the selected setup.']);
        }

        $session = PracticeSession::create([
            'user_id' => $user->id,
            'exam_id' => $payload['exam_id'],
            'subject_id' => $payload['subject_id'] ?? null,
            'topic_id' => $payload['topic_id'] ?? null,
            'mode' => $payload['mode'] ?? 'mixed',
            'difficulty' => $difficulty,
            'status' => 'in_progress',
            'question_count' => $questions->count(),
            'timed' => (bool) ($payload['timed'] ?? false),
            'started_at' => now(),
            'meta' => [
                'language' => $payload['language'] ?? 'english',
                'explanation_mode' => $payload['explanation_mode'] ?? 'smart',
            ],
        ]);

        foreach ($questions as $index => $question) {
            PracticeSessionQuestion::create([
                'practice_session_id' => $session->id,
                'question_id' => $question->id,
                'position' => $index + 1,
            ]);
        }

        return $session->load('sessionQuestions.question.options', 'sessionQuestions.question.subject', 'sessionQuestions.question.topic', 'subject', 'topic');
    }

    public function answer(PracticeSession $session, array $payload): PracticeSession
    {
        $sessionQuestion = $session->sessionQuestions()->whereKey($payload['session_question_id'])->firstOrFail();
        $question = $sessionQuestion->question()->with('options')->firstOrFail();
        $selected = $question->options->firstWhere('id', $payload['selected_option_id'] ?? null);
        $isCorrect = $selected?->is_correct ?? false;
        $isSkipped = (bool) ($payload['is_skipped'] ?? false);

        $sessionQuestion->update([
            'selected_option_id' => $selected?->id,
            'is_correct' => $isSkipped ? null : $isCorrect,
            'is_bookmarked' => (bool) ($payload['bookmark'] ?? false),
            'is_skipped' => $isSkipped,
            'time_spent_seconds' => (int) ($payload['time_spent_seconds'] ?? 0),
        ]);

        app(RevisionService::class)->syncFromAnswer($session->user, $question, $isCorrect, $isSkipped ? 'skipped' : 'wrong_question');
        app(RevisionService::class)->toggleBookmark($session->user, $question, (bool) ($payload['bookmark'] ?? false));

        $this->recalculate($session->fresh('sessionQuestions'));

        return $session->fresh('sessionQuestions.question.options', 'sessionQuestions.question.subject', 'sessionQuestions.question.topic');
    }

    public function complete(PracticeSession $session): PracticeSession
    {
        $session = $this->recalculate($session->fresh('sessionQuestions.question.subject', 'sessionQuestions.question.topic'));
        $session->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);
        app(CoverageGapService::class)->syncUserTopicActivity($session->user()->firstOrFail());

        return $session->fresh('sessionQuestions.question.subject', 'sessionQuestions.question.topic');
    }

    protected function recalculate(PracticeSession $session): PracticeSession
    {
        $answered = $session->sessionQuestions->whereNotNull('is_correct')->count();
        $correct = $session->sessionQuestions->where('is_correct', true)->count();
        $wrong = $session->sessionQuestions->where('is_correct', false)->count();
        $skipped = $session->sessionQuestions->where('is_skipped', true)->count();

        $session->update([
            'answered_count' => $answered,
            'correct_count' => $correct,
            'wrong_count' => $wrong,
            'skipped_count' => $skipped,
            'time_spent_seconds' => $session->sessionQuestions->sum('time_spent_seconds'),
        ]);

        return $session;
    }
}
