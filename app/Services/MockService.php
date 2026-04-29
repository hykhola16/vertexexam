<?php

namespace App\Services;

use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class MockService
{
    public function start(User $user, TaxonomyMock $mockTest): array
    {
        $existing = TaxonomyMockAttempt::query()
            ->where('user_id', $user->id)
            ->where('taxonomy_mock_id', $mockTest->id)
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

        $attempt = TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mockTest->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);

        foreach ($mockTest->mockQuestions()->orderBy('position')->get() as $mockQuestion) {
            TaxonomyMockAttemptAnswer::query()->create([
                'taxonomy_mock_attempt_id' => $attempt->id,
                'taxonomy_question_id' => $mockQuestion->taxonomy_question_id,
                'position' => $mockQuestion->position,
            ]);
        }

        return $this->load($attempt);
    }

    public function load(TaxonomyMockAttempt $attempt): array
    {
        $attempt->loadMissing('mockTest.exam');

        if ($attempt->status === 'submitted' && ! $this->hasWeaknessAnalysis($attempt)) {
            $this->refreshSubmittedAttempt($attempt->fresh());
            $attempt = $attempt->fresh();
        }

        if (in_array($attempt->status, ['in_progress', 'paused'], true) && $attempt->time_remaining_seconds <= 0) {
            return $this->submit($attempt);
        }

        return $this->serializeAttempt($attempt->fresh());
    }

    public function answer(TaxonomyMockAttempt $attempt, array $payload): array
    {
        $attempt = $attempt->fresh();
        if ($attempt->status === 'paused') {
            throw ValidationException::withMessages(['attempt' => 'This mock is paused. Resume it before answering.']);
        }

        if ($attempt->status === 'submitted') {
            return $this->load($attempt);
        }

        $answer = $attempt->answers()->whereKey($payload['answer_id'])->firstOrFail();
        $question = $answer->question()->with('categoryTopic.masterTopic.subject')->firstOrFail();
        $viewService = app(TaxonomyQuestionViewService::class);
        $selectedOptionId = $payload['selected_option_id'] ?? null;
        $selectedOptionKey = $viewService->optionKeyFromId($selectedOptionId);
        $previousSelectedKey = $answer->selected_option_key;
        $correctOptionKey = $viewService->correctOptionKey($question);
        $hasSelectionChange = $previousSelectedKey !== null
            && $selectedOptionKey !== null
            && $previousSelectedKey !== $selectedOptionKey;
        $changedAnswerCorrected = (bool) $answer->changed_answer_corrected
            || (
                $hasSelectionChange
                && $previousSelectedKey !== $correctOptionKey
                && $selectedOptionKey === $correctOptionKey
            );
        $hadPreviousInteraction = $answer->time_spent_seconds > 0
            || $answer->selected_option_key !== null
            || $answer->is_marked_for_review
            || $answer->is_bookmarked;

        $answer->update([
            'selected_option_key' => $selectedOptionKey,
            'is_correct' => $selectedOptionKey !== null ? ($selectedOptionKey === $correctOptionKey) : null,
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

        if ($selectedOptionKey !== null) {
            app(TaxonomyRevisionService::class)->syncFromAnswer($attempt->user()->firstOrFail(), $question, $selectedOptionKey === $correctOptionKey, 'mock_error');
        }
        app(TaxonomyRevisionService::class)->toggleBookmark($attempt->user()->firstOrFail(), $question, (bool) ($payload['bookmark'] ?? false));

        return $this->load($attempt->fresh());
    }

    public function pause(TaxonomyMockAttempt $attempt): array
    {
        $attempt = $attempt->fresh();

        if ($attempt->status === 'submitted') {
            return $this->load($attempt);
        }

        if ($attempt->status === 'paused') {
            return $this->load($attempt);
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

    public function resume(TaxonomyMockAttempt $attempt): array
    {
        $attempt = $attempt->fresh();

        if ($attempt->status === 'submitted') {
            return $this->load($attempt);
        }

        if ($attempt->status === 'in_progress') {
            return $this->load($attempt);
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

    public function registerViolation(TaxonomyMockAttempt $attempt): array
    {
        $attempt = $attempt->fresh();
        if ($attempt->status === 'submitted') {
            return $this->load($attempt);
        }

        $attempt->increment('violation_count');

        return $this->load($attempt->fresh());
    }

    public function submit(TaxonomyMockAttempt $attempt): array
    {
        $attempt = $attempt->fresh();
        if ($attempt->status === 'submitted') {
            return $this->load($attempt);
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

        return $this->load($attempt->fresh());
    }

    protected function refreshSubmittedAttempt(TaxonomyMockAttempt $attempt): void
    {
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

    protected function compileSubmittedAttempt(TaxonomyMockAttempt $attempt): array
    {
        $attempt->loadMissing('answers.question.categoryTopic.masterTopic.subject', 'mockTest.exam');
        $answers = $attempt->answers;
        $correct = $answers->where('is_correct', true)->whereNotNull('selected_option_key')->count();
        $wrong = $answers->where('is_correct', false)->whereNotNull('selected_option_key')->count();
        $skipped = $answers->whereNull('selected_option_key')->count();
        $total = max(1, $answers->count());
        $meta = $attempt->mockTest?->meta ?? [];
        $markPerQuestion = (float) ($meta['mark_per_question'] ?? 4);
        $negativeMark = (float) ($meta['negative_mark'] ?? 1);
        $unselectedPenalty = (float) ($meta['unselected_penalty'] ?? 0);

        return [
            'score' => $this->compileScore($attempt, $correct, $wrong, $skipped, $markPerQuestion, $negativeMark, $unselectedPenalty),
            'accuracy' => round(($correct / $total) * 100, 1),
            'correct_count' => $correct,
            'wrong_count' => $wrong,
            'skipped_count' => $skipped,
            'analysis' => app(TaxonomyWeaknessDetectionService::class)->analyze($attempt),
        ];
    }

    protected function compileScore(
        TaxonomyMockAttempt $attempt,
        int $correct,
        int $wrong,
        int $skipped,
        float $markPerQuestion,
        float $negativeMark,
        float $unselectedPenalty
    ): int {
        if ((string) ($attempt->mockTest?->exam?->slug ?? '') === 'hssc-group-d') {
            return (int) round($correct - $skipped);
        }

        return (int) round(($correct * $markPerQuestion) - ($wrong * $negativeMark) - ($skipped * $unselectedPenalty));
    }

    protected function hasWeaknessAnalysis(TaxonomyMockAttempt $attempt): bool
    {
        $analysis = $attempt->analysis;

        return is_array($analysis)
            && array_key_exists('categories', $analysis)
            && array_key_exists('masters', $analysis)
            && array_key_exists('ui', $analysis);
    }

    protected function syncWeaknessArtifacts(TaxonomyMockAttempt $attempt, array $analysis): void
    {
        app(TaxonomyCategoryPerformanceService::class)->syncForAttempt($attempt, $analysis);
        app(TaxonomyGlobalWeaknessService::class)->computeForUser($attempt->user);
    }

    protected function serializeAttempt(TaxonomyMockAttempt $attempt): array
    {
        $attempt->loadMissing([
            'mockTest.exam',
            'user',
            'answers.question.categoryTopic.masterTopic.subject',
        ]);

        $isReviewMode = $attempt->status === 'submitted';
        $viewService = app(TaxonomyQuestionViewService::class);
        $language = $attempt->user?->preferred_language ?: 'english';

        return array_merge($attempt->toArray(), [
            'mock_test_id' => $attempt->taxonomy_mock_id,
            'mock_test' => $attempt->mockTest?->toArray(),
            'answers' => $attempt->answers
                ->sortBy('position')
                ->values()
                ->map(function (TaxonomyMockAttemptAnswer $answer) use ($viewService, $language, $isReviewMode) {
                    $question = $answer->question;
                    $selectedOptionId = $answer->selected_option_key
                        ? $viewService->optionId($question, $answer->selected_option_key)
                        : null;

                    return array_merge($answer->toArray(), [
                        'mock_attempt_id' => $answer->taxonomy_mock_attempt_id,
                        'question_id' => $answer->taxonomy_question_id,
                        'selected_option_id' => $selectedOptionId,
                        'question' => $viewService->buildQuestionPayload($question, $language, $isReviewMode),
                    ]);
                })
                ->all(),
        ]);
    }
}
