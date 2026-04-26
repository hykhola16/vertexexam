<?php

namespace App\Services;

use App\Models\MockAttempt;
use App\Models\MockAttemptAnswer;
use App\Models\MockTest;
use App\Models\QuestionOption;
use App\Models\TopicPerformance;
use App\Models\UserTopicGlobalWeakness;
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
                    'option_switch_count',
                    'final_answer_changed',
                    'changed_answer_corrected',
                    'was_revisited',
                    'position',
                ])
                ->orderBy('position'),
            'answers.question' => fn ($query) => $query->select([
                'id',
                'subject_id',
                'topic_id',
                'difficulty',
                'question_text',
                'metadata',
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
        $existing = MockAttempt::query()
            ->where('user_id', $user->id)
            ->where('mock_test_id', $mockTest->id)
            ->whereIn('status', ['in_progress', 'paused'])
            ->latest('id')
            ->first();

        if ($existing) {
            return $this->load($existing);
        }

        $guard = app(PlanService::class)->guardMock($user, $mockTest);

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

        return $this->load($attempt);
    }

    public function load(MockAttempt $attempt): MockAttempt
    {
        if ($attempt->status === 'submitted' && (! $this->hasWeaknessAnalysis($attempt) || ! $this->hasWeaknessArtifacts($attempt))) {
            $this->refreshSubmittedAttempt($attempt->fresh());
            $attempt = $attempt->fresh();
        }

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
        $previousSelectedOption = $question->options->firstWhere('id', $answer->selected_option_id);
        $hasSelectionChange = $answer->selected_option_id !== null
            && (int) $answer->selected_option_id !== (int) ($selected?->id ?? 0);
        $isSkipSelection = $this->isSkipSelection($selected);
        $changedAnswerCorrected = (bool) $answer->changed_answer_corrected
            || (
                $hasSelectionChange
                && $previousSelectedOption
                && ! (bool) $previousSelectedOption->is_correct
                && ! $this->isSkipSelection($previousSelectedOption)
                && $selected
                && (bool) $selected->is_correct
            );
        $hadPreviousInteraction = $answer->time_spent_seconds > 0
            || $answer->selected_option_id !== null
            || $answer->is_marked_for_review
            || $answer->is_bookmarked;

        $answer->update([
            'selected_option_id' => $selected?->id,
            'is_correct' => ($selected && ! $isSkipSelection) ? (bool) $selected->is_correct : null,
            'is_marked_for_review' => (bool) ($payload['mark_for_review'] ?? false),
            'is_bookmarked' => (bool) ($payload['bookmark'] ?? false),
            'time_spent_seconds' => (int) ($payload['time_spent_seconds'] ?? 0),
            'option_switch_count' => max(
                (int) ($payload['option_switch_count'] ?? $answer->option_switch_count ?? 0),
                (int) $answer->option_switch_count + ($hasSelectionChange ? 1 : 0)
            ),
            'final_answer_changed' => (bool) ($payload['final_answer_changed'] ?? false) || (bool) $answer->final_answer_changed || $hasSelectionChange,
            'changed_answer_corrected' => $changedAnswerCorrected,
            'was_revisited' => (bool) ($payload['was_revisited'] ?? false) || (bool) $answer->was_revisited || $hadPreviousInteraction,
        ]);

        if (! $isSkipSelection) {
            app(RevisionService::class)->syncFromAnswer($attempt->user, $question, (bool) $selected?->is_correct, 'mock_error');
        }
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
        $attempt = $attempt->loadMissing('answers.question.subject', 'answers.question.topic.subject', 'answers.question.options', 'answers.selectedOption', 'mockTest.exam');

        if ($attempt->status === 'submitted') {
            return $attempt;
        }

        $compiled = $this->compileSubmittedAttempt($attempt);

        $attempt->update([
            'status' => 'submitted',
            'score' => $compiled['score'],
            'accuracy' => $compiled['accuracy'],
            'correct_count' => $compiled['correct_count'],
            'wrong_count' => $compiled['wrong_count'],
            'skipped_count' => $compiled['skipped_count'],
            'time_spent_seconds' => $attempt->elapsed_seconds,
            'submitted_at' => now(),
            'analysis' => $compiled['analysis'],
        ]);

        $this->syncWeaknessArtifacts($attempt->fresh(['mockTest', 'user']), $compiled['analysis']);

        try {
            app(WhatsApp\WhatsAppManager::class)->sendResultReady($attempt->fresh(['mockTest', 'user']));
        } catch (\Throwable) {
            // Result availability should not fail just because WhatsApp delivery fails.
        }

        return $this->load($attempt->fresh());
    }

    protected function refreshSubmittedAttempt(MockAttempt $attempt): void
    {
        $attempt = $attempt->loadMissing('answers.question.subject', 'answers.question.topic.subject', 'answers.question.options', 'answers.selectedOption', 'mockTest.exam');
        $compiled = $this->compileSubmittedAttempt($attempt);

        $attempt->update([
            'score' => $compiled['score'],
            'accuracy' => $compiled['accuracy'],
            'correct_count' => $compiled['correct_count'],
            'wrong_count' => $compiled['wrong_count'],
            'skipped_count' => $compiled['skipped_count'],
            'analysis' => $compiled['analysis'],
        ]);

        $this->syncWeaknessArtifacts($attempt->fresh(['mockTest', 'user']), $compiled['analysis']);
    }

    protected function compileSubmittedAttempt(MockAttempt $attempt): array
    {
        $answers = $attempt->answers;
        $correct = $answers->filter(fn (MockAttemptAnswer $answer) => $this->isAttemptedAnswer($answer) && (bool) $answer->is_correct)->count();
        $wrong = $answers->filter(fn (MockAttemptAnswer $answer) => $this->isAttemptedAnswer($answer) && $answer->is_correct === false)->count();
        $skipped = $answers->filter(fn (MockAttemptAnswer $answer) => ! $this->isAttemptedAnswer($answer))->count();
        $total = max(1, $answers->count());
        $meta = $attempt->mockTest?->meta ?? [];
        $markPerQuestion = (float) ($meta['mark_per_question'] ?? 4);
        $negativeMark = (float) ($meta['negative_mark'] ?? 1);

        return [
            'score' => (int) round(($correct * $markPerQuestion) - ($wrong * $negativeMark)),
            'accuracy' => round(($correct / $total) * 100, 1),
            'correct_count' => $correct,
            'wrong_count' => $wrong,
            'skipped_count' => $skipped,
            'analysis' => app(WeaknessDetectionService::class)->analyze($attempt),
        ];
    }

    protected function hasWeaknessAnalysis(MockAttempt $attempt): bool
    {
        $analysis = $attempt->analysis;

        return is_array($analysis)
            && array_key_exists('topics', $analysis)
            && array_key_exists('ui', $analysis);
    }

    protected function hasWeaknessArtifacts(MockAttempt $attempt): bool
    {
        $topicPerformanceService = app(TopicPerformanceService::class);

        if ($topicPerformanceService->contributesToLongitudinalAnalysis($attempt)) {
            return TopicPerformance::query()->where('mock_attempt_id', $attempt->id)->exists()
                && UserTopicGlobalWeakness::query()->where('user_id', $attempt->user_id)->exists();
        }

        return UserTopicGlobalWeakness::query()->where('user_id', $attempt->user_id)->exists()
            || TopicPerformance::query()->where('user_id', $attempt->user_id)->exists();
    }

    protected function isAttemptedAnswer(MockAttemptAnswer $answer): bool
    {
        if ($answer->selected_option_id === null) {
            return false;
        }

        $selectedOption = $answer->selectedOption ?: $answer->question?->options?->firstWhere('id', $answer->selected_option_id);

        return ! $this->isSkipSelection($selectedOption);
    }

    protected function isSkipSelection(?QuestionOption $selectedOption): bool
    {
        if (! $selectedOption) {
            return false;
        }

        return in_array(
            (string) $selectedOption->option_key,
            (array) config('weakness_detection.SKIP_OPTION_KEYS', ['E']),
            true
        );
    }

    protected function syncWeaknessArtifacts(MockAttempt $attempt, array $analysis): void
    {
        $topicPerformanceService = app(TopicPerformanceService::class);

        if ($topicPerformanceService->contributesToLongitudinalAnalysis($attempt)) {
            $topicPerformanceService->syncForAttempt($attempt, $analysis);
        } else {
            $topicPerformanceService->removeForAttempt($attempt);
        }

        app(GlobalWeaknessService::class)->computeForUser($attempt->user);
    }
}
