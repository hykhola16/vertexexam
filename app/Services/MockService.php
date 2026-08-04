<?php

namespace App\Services;

use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\User;
use App\Support\Mocks\MockExamRules;
use App\Support\Mocks\MockSubmitLock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MockService
{
    public function start(User $user, TaxonomyMock $mockTest, ?string $clientRequestId = null): array
    {
        $access = app(AiMockGenerationService::class)->mockAccess($user, $mockTest);
        if (! $access['allowed']) {
            if (($access['reason'] ?? null) === 'ownership') {
                abort(403);
            }

            throw ValidationException::withMessages([
                'mock' => $access['message'] ?? 'This mock is not available right now.',
            ]);
        }

        return DB::transaction(function () use ($clientRequestId, $mockTest, $user): array {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($clientRequestId) {
                $existingForRequest = TaxonomyMockAttempt::query()
                    ->where('user_id', $user->id)
                    ->where('client_request_id', $clientRequestId)
                    ->latest('id')
                    ->first();

                if ($existingForRequest) {
                    return $this->load($existingForRequest);
                }
            }

            $existing = TaxonomyMockAttempt::query()
                ->where('user_id', $user->id)
                ->where('taxonomy_mock_id', $mockTest->id)
                ->whereIn('status', ['in_progress', 'paused'])
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $this->load($existing);
            }

            $guard = app(PlanService::class)->guardMock($user, $mockTest);
            if (! $guard['allowed']) {
                throw ValidationException::withMessages(['plan' => $guard['message']]);
            }

            $submittedAttemptsCount = TaxonomyMockAttempt::query()
                ->where('user_id', $user->id)
                ->where('taxonomy_mock_id', $mockTest->id)
                ->where('status', 'submitted')
                ->whereNotNull('submitted_at')
                ->count();

            if ($submittedAttemptsCount >= 2) {
                throw ValidationException::withMessages([
                    'attempt' => 'You can take this mock a maximum of 2 times. Review Attempt 1 and Attempt 2 from the result screen.',
                ]);
            }

            $startedAt = now();

            $attempt = TaxonomyMockAttempt::query()->create([
                'taxonomy_mock_id' => $mockTest->id,
                'user_id' => $user->id,
                'client_request_id' => $clientRequestId,
                'status' => 'in_progress',
                'started_at' => $startedAt,
            ]);

            $this->insertAttemptAnswers($attempt, $this->resolveAttemptQuestionSequence($mockTest, $attempt), $startedAt);

            return $this->load($attempt->fresh());
        });
    }

    /**
     * @return Collection<int, TaxonomyMockQuestion>
     */
    protected function resolveAttemptQuestionSequence(TaxonomyMock $mockTest, TaxonomyMockAttempt $attempt): Collection
    {
        $mockQuestions = $mockTest->mockQuestions()->orderBy('position')->get();
        $studentViewMode = (string) data_get($mockTest->meta, 'student_view_mode', 'fixed');

        if ((string) $mockTest->mock_type !== 'expert' || $studentViewMode !== 'random') {
            return $mockQuestions->values();
        }

        return $mockQuestions
            ->sortBy(function (TaxonomyMockQuestion $mockQuestion) use ($attempt): string {
                return hash('sha256', $attempt->id.'|'.$mockQuestion->taxonomy_question_id.'|'.$mockQuestion->position);
            })
            ->values();
    }

    protected function insertAttemptAnswers(TaxonomyMockAttempt $attempt, Collection $mockQuestions, $timestamp): void
    {
        $rows = $mockQuestions
            ->values()
            ->map(fn (TaxonomyMockQuestion $mockQuestion, int $index) => [
                'taxonomy_mock_attempt_id' => $attempt->id,
                'taxonomy_question_id' => $mockQuestion->taxonomy_question_id,
                'position' => $index + 1,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])
            ->all();

        if ($rows !== []) {
            TaxonomyMockAttemptAnswer::query()->insert($rows);
        }
    }

    public function load(TaxonomyMockAttempt $attempt): array
    {
        $attempt->loadMissing('mockTest.exam');

        if ($attempt->status === 'submitted' && ! $this->hasWeaknessAnalysis($attempt)) {
            $this->refreshSubmittedAttempt($attempt->fresh());
            $attempt = $attempt->fresh();
        } elseif ($attempt->status === 'submitted' && $this->shouldRefreshDynamicResultAnalysis($attempt)) {
            $this->refreshSubmittedAttemptAnalysis($attempt->fresh(), false);
            $attempt = $attempt->fresh();
        }

        if (
            $attempt->status === 'submitted'
            && (
                $attempt->rank === null
                || $attempt->percentile === null
                || data_get($attempt->analysis, 'ui.total_candidates') === null
            )
        ) {
            $this->syncPublishedResultStandings($attempt->fresh(['mockTest', 'user']));
            $attempt = $attempt->fresh();
        }

        if (in_array($attempt->status, ['in_progress', 'paused'], true) && $attempt->time_remaining_seconds <= 0) {
            return $this->submit($attempt, true);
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

        $this->syncInsightTracking(
            $attempt,
            $answer->fresh(),
            $selectedOptionKey,
            (bool) ($payload['mark_for_review'] ?? false),
            $this->resolveInsightElapsedSeconds($attempt, $payload)
        );

        if ($selectedOptionKey !== null && $selectedOptionKey !== MockExamRules::NOT_ATTEMPTED_OPTION_KEY) {
            app(TaxonomyRevisionService::class)->syncFromAnswer($attempt->user()->firstOrFail(), $question, $selectedOptionKey === $correctOptionKey, 'mock_error');
        }
        app(TaxonomyRevisionService::class)->toggleBookmark($attempt->user()->firstOrFail(), $question, (bool) ($payload['bookmark'] ?? false));

        return $this->load($attempt->fresh());
    }

    public function answerV2(TaxonomyMockAttempt $attempt, array $payload): array
    {
        return DB::transaction(function () use ($attempt, $payload): array {
            $lockedAttempt = TaxonomyMockAttempt::query()
                ->whereKey($attempt->id)
                ->where('user_id', $attempt->user_id)
                ->lockForUpdate()
                ->firstOrFail();

            $answer = $lockedAttempt->answers()
                ->whereKey($payload['answer_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $question = $answer->question()->with('categoryTopic.masterTopic.subject')->firstOrFail();

            if ($lockedAttempt->status === 'paused') {
                throw ValidationException::withMessages(['attempt' => 'This mock is paused. Resume it before answering.']);
            }

            if ($lockedAttempt->status === 'submitted') {
                return [
                    'http_status' => 409,
                    'data' => $this->buildMockAnswerStatusPayload(
                        'submitted',
                        $lockedAttempt,
                        $answer,
                        $question,
                        'ATTEMPT_ALREADY_SUBMITTED',
                        'This mock has already been submitted.'
                    ),
                ];
            }

            if (($answer->last_operation_id ?? null) === $payload['operation_id']) {
                return [
                    'http_status' => 200,
                    'data' => $this->buildMockAnswerSavedPayload($lockedAttempt, $answer, $question),
                ];
            }

            if ((int) $payload['expected_version'] !== (int) $answer->version) {
                return [
                    'http_status' => 409,
                    'data' => $this->buildMockAnswerConflictPayload($lockedAttempt, $answer, $question),
                ];
            }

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

            $answer->fill([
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
                'version' => (int) $answer->version + 1,
                'last_operation_id' => $payload['operation_id'],
            ]);
            $answer->save();

            $elapsedSeconds = $this->resolveInsightElapsedSeconds($lockedAttempt, $payload);

            DB::afterCommit(function () use ($lockedAttempt, $answer, $selectedOptionKey, $payload, $elapsedSeconds, $question, $correctOptionKey): void {
                $freshAttempt = TaxonomyMockAttempt::query()->find($lockedAttempt->id);
                $freshAnswer = TaxonomyMockAttemptAnswer::query()->find($answer->id);

                if ($freshAttempt && $freshAnswer) {
                    $this->syncInsightTracking(
                        $freshAttempt,
                        $freshAnswer,
                        $selectedOptionKey,
                        (bool) ($payload['mark_for_review'] ?? false),
                        $elapsedSeconds
                    );
                }

                $user = User::query()->find($lockedAttempt->user_id);

                if (! $user) {
                    return;
                }

                if ($selectedOptionKey !== null && $selectedOptionKey !== MockExamRules::NOT_ATTEMPTED_OPTION_KEY) {
                    app(TaxonomyRevisionService::class)->syncFromAnswer(
                        $user,
                        $question,
                        $selectedOptionKey === $correctOptionKey,
                        'mock_error'
                    );
                }

                app(TaxonomyRevisionService::class)->toggleBookmark($user, $question, (bool) ($payload['bookmark'] ?? false));
            });

            return [
                'http_status' => 200,
                'data' => $this->buildMockAnswerSavedPayload($lockedAttempt, $answer, $question),
            ];
        });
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

    public function refreshPublishedStandings(TaxonomyMockAttempt $attempt): void
    {
        $attempt = $attempt->fresh();
        if ($attempt->status !== 'submitted' || ! $attempt->submitted_at) {
            return;
        }

        $this->syncPublishedResultStandings($attempt);
    }

    public function submit(TaxonomyMockAttempt $attempt, bool $force = false): array
    {
        $attempt = $attempt->fresh();
        if ($attempt->status === 'submitted') {
            return $this->load($attempt);
        }

        $submitLock = MockSubmitLock::buildPayload(
            $attempt->mockTest?->mock_type,
            $attempt->elapsed_seconds,
            $attempt->time_remaining_seconds,
        );

        if (! $force && $submitLock['required'] && ! $submitLock['can_submit_now']) {
            throw ValidationException::withMessages([
                'attempt' => sprintf(
                    '%s Try again in %s.',
                    $submitLock['rule_text'],
                    $this->formatClock((int) $submitLock['remaining_seconds'])
                ),
            ]);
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

        $freshAttempt = $attempt->fresh(['mockTest', 'user']);
        $this->syncWeaknessArtifacts($freshAttempt, $compiled['analysis']);
        $this->syncPublishedResultStandings($freshAttempt);
        if ($freshAttempt->user) {
            app(StudentDashboardSnapshotService::class)->scheduleRebuild($freshAttempt->user);
        }

        return $this->load($attempt->fresh());
    }

    protected function refreshSubmittedAttempt(TaxonomyMockAttempt $attempt): void
    {
        $this->refreshSubmittedAttemptAnalysis($attempt, true);
    }

    protected function refreshSubmittedAttemptAnalysis(TaxonomyMockAttempt $attempt, bool $syncArtifacts = true): void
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

        $freshAttempt = $attempt->fresh(['mockTest', 'user']);
        if ($syncArtifacts) {
            $this->syncWeaknessArtifacts($freshAttempt, $compiled['analysis']);
        }
        $this->syncPublishedResultStandings($freshAttempt);
    }

    protected function compileSubmittedAttempt(TaxonomyMockAttempt $attempt): array
    {
        $attempt->loadMissing('answers.question.categoryTopic.masterTopic.subject', 'mockTest.exam');
        $answers = $attempt->answers;
        $correct = $answers
            ->filter(fn (TaxonomyMockAttemptAnswer $answer) => $answer->selected_option_key !== null
                && $answer->selected_option_key !== MockExamRules::NOT_ATTEMPTED_OPTION_KEY
                && $answer->is_correct === true)
            ->count();
        $wrong = $answers
            ->filter(fn (TaxonomyMockAttemptAnswer $answer) => $answer->selected_option_key !== null
                && $answer->selected_option_key !== MockExamRules::NOT_ATTEMPTED_OPTION_KEY
                && $answer->is_correct === false)
            ->count();
        $blank = $answers->whereNull('selected_option_key')->count();
        $skipped = $answers
            ->filter(fn (TaxonomyMockAttemptAnswer $answer) => $answer->selected_option_key === null
                || $answer->selected_option_key === MockExamRules::NOT_ATTEMPTED_OPTION_KEY)
            ->count();
        $attempted = $correct + $wrong;
        $meta = $attempt->mockTest?->meta ?? [];
        $markPerQuestion = (float) ($meta['mark_per_question'] ?? MockExamRules::MARK_PER_QUESTION);
        $negativeMark = (float) ($meta['negative_mark'] ?? MockExamRules::NEGATIVE_MARK);
        $unselectedPenalty = (float) ($meta['unselected_penalty'] ?? MockExamRules::UNSELECTED_PENALTY);

        return [
            'score' => $this->compileScore($attempt, $correct, $wrong, $skipped, $blank, $markPerQuestion, $negativeMark, $unselectedPenalty),
            'accuracy' => $attempted > 0 ? round(($correct / $attempted) * 100) : 0,
            'correct_count' => $correct,
            'wrong_count' => $wrong,
            'skipped_count' => $skipped,
            'analysis' => app(TaxonomyWeaknessDetectionService::class)->analyze($attempt),
        ];
    }

    protected function resolveInsightElapsedSeconds(TaxonomyMockAttempt $attempt, array $payload): int
    {
        $elapsedSeconds = array_key_exists('elapsed_seconds', $payload)
            ? (int) ($payload['elapsed_seconds'] ?? 0)
            : (int) $attempt->elapsed_seconds;
        $durationSeconds = max(0, (int) $attempt->duration_seconds);

        if ($durationSeconds <= 0) {
            return max(0, $elapsedSeconds);
        }

        return max(0, min($durationSeconds, $elapsedSeconds));
    }

    protected function syncInsightTracking(
        TaxonomyMockAttempt $attempt,
        TaxonomyMockAttemptAnswer $answer,
        ?string $selectedOptionKey,
        bool $markedForReview,
        int $elapsedSeconds
    ): void {
        if (! TaxonomyMockAttempt::hasInsightTrackingColumn()) {
            return;
        }

        $tracking = is_array($attempt->insight_tracking) ? $attempt->insight_tracking : [];
        $answerEntries = is_array($tracking['answers'] ?? null) ? $tracking['answers'] : [];
        $answerKey = (string) $answer->id;
        $entry = is_array($answerEntries[$answerKey] ?? null) ? $answerEntries[$answerKey] : [];
        $events = collect($entry['events'] ?? [])
            ->filter(fn ($event) => is_array($event))
            ->values()
            ->all();

        $event = [
            'elapsed' => max(0, $elapsedSeconds),
            'selected_option_key' => $selectedOptionKey,
            'has_selection' => $selectedOptionKey !== null,
            'marked_for_review' => $markedForReview,
            'time_spent_seconds' => max(0, (int) $answer->time_spent_seconds),
        ];

        $lastEvent = ! empty($events) ? $events[array_key_last($events)] : null;
        $hasMeaningfulChange = ! is_array($lastEvent)
            || (int) ($lastEvent['elapsed'] ?? -1) !== (int) $event['elapsed']
            || (string) ($lastEvent['selected_option_key'] ?? '') !== (string) ($event['selected_option_key'] ?? '')
            || (bool) ($lastEvent['marked_for_review'] ?? false) !== $event['marked_for_review']
            || (int) ($lastEvent['time_spent_seconds'] ?? -1) !== (int) $event['time_spent_seconds'];

        if ($hasMeaningfulChange) {
            $events[] = $event;
        }

        $entry['answer_id'] = (int) $answer->id;
        $entry['position'] = (int) ($answer->position ?? 0);
        $entry['first_saved_elapsed'] = isset($entry['first_saved_elapsed'])
            ? min((int) $entry['first_saved_elapsed'], $elapsedSeconds)
            : $elapsedSeconds;
        $entry['last_saved_elapsed'] = max((int) ($entry['last_saved_elapsed'] ?? 0), $elapsedSeconds);
        $entry['first_answered_elapsed'] = $selectedOptionKey !== null
            ? (isset($entry['first_answered_elapsed'])
                ? min((int) $entry['first_answered_elapsed'], $elapsedSeconds)
                : $elapsedSeconds)
            : ($entry['first_answered_elapsed'] ?? null);
        $entry['events'] = $events;
        $answerEntries[$answerKey] = $entry;

        $tracking['answers'] = $answerEntries;
        $tracking['last_synced_at'] = now()->toIso8601String();

        $attempt->forceFill(['insight_tracking' => $tracking])->saveQuietly();
    }

    protected function buildMockAnswerSavedPayload(
        TaxonomyMockAttempt $attempt,
        TaxonomyMockAttemptAnswer $answer,
        TaxonomyQuestion $question
    ): array {
        return [
            'status' => 'saved',
            'attempt' => $this->mockAttemptDelta($attempt),
            'answer' => $this->mockAnswerDelta($answer, $question),
        ];
    }

    protected function buildMockAnswerConflictPayload(
        TaxonomyMockAttempt $attempt,
        TaxonomyMockAttemptAnswer $answer,
        TaxonomyQuestion $question
    ): array {
        return [
            'status' => 'conflict',
            'code' => 'ANSWER_VERSION_CONFLICT',
            'message' => 'A newer answer state is already saved on the server.',
            'attempt' => $this->mockAttemptDelta($attempt),
            'answer' => $this->mockAnswerDelta($answer, $question),
            'current_version' => (int) $answer->version,
        ];
    }

    protected function buildMockAnswerStatusPayload(
        string $status,
        TaxonomyMockAttempt $attempt,
        TaxonomyMockAttemptAnswer $answer,
        TaxonomyQuestion $question,
        string $code,
        string $message
    ): array {
        return [
            'status' => $status,
            'code' => $code,
            'message' => $message,
            'attempt' => $this->mockAttemptDelta($attempt),
            'answer' => $this->mockAnswerDelta($answer, $question),
            'current_version' => (int) $answer->version,
        ];
    }

    protected function mockAttemptDelta(TaxonomyMockAttempt $attempt): array
    {
        return [
            'id' => (int) $attempt->id,
            'status' => (string) $attempt->status,
            'elapsed_seconds' => (int) $attempt->elapsed_seconds,
            'time_remaining_seconds' => (int) $attempt->time_remaining_seconds,
        ];
    }

    protected function mockAnswerDelta(TaxonomyMockAttemptAnswer $answer, TaxonomyQuestion $question): array
    {
        $viewService = app(TaxonomyQuestionViewService::class);

        return [
            'id' => (int) $answer->id,
            'selected_option_id' => $answer->selected_option_key
                ? $viewService->optionId($question, $answer->selected_option_key)
                : null,
            'is_marked_for_review' => (bool) $answer->is_marked_for_review,
            'is_bookmarked' => (bool) $answer->is_bookmarked,
            'time_spent_seconds' => (int) $answer->time_spent_seconds,
            'option_switch_count' => (int) $answer->option_switch_count,
            'final_answer_changed' => (bool) $answer->final_answer_changed,
            'changed_answer_corrected' => (bool) $answer->changed_answer_corrected,
            'was_revisited' => (bool) $answer->was_revisited,
            'version' => (int) $answer->version,
            'updated_at' => $answer->updated_at,
        ];
    }

    protected function compileScore(
        TaxonomyMockAttempt $attempt,
        int $correct,
        int $wrong,
        int $skipped,
        int $blank,
        float $markPerQuestion,
        float $negativeMark,
        float $unselectedPenalty
    ): int {
        if ((string) data_get($attempt->mockTest?->meta ?? [], 'scoring_rule', '') === MockExamRules::SCORING_RULE) {
            return (int) round(($correct * $markPerQuestion) - ($blank * $unselectedPenalty));
        }

        return (int) round(($correct * $markPerQuestion) - ($wrong * $negativeMark) - ($blank * $unselectedPenalty));
    }

    protected function hasWeaknessAnalysis(TaxonomyMockAttempt $attempt): bool
    {
        $analysis = $attempt->analysis;

        return is_array($analysis)
            && array_key_exists('categories', $analysis)
            && array_key_exists('masters', $analysis)
            && array_key_exists('ui', $analysis);
    }

    protected function shouldRefreshDynamicResultAnalysis(TaxonomyMockAttempt $attempt): bool
    {
        return in_array((string) ($attempt->mockTest?->mock_type ?? ''), ['full', 'expert', 'pyq'], true);
    }

    protected function syncWeaknessArtifacts(TaxonomyMockAttempt $attempt, array $analysis): void
    {
        if ($this->isPrimaryWeaknessAttempt($attempt)) {
            app(TaxonomyCategoryPerformanceService::class)->syncForAttempt($attempt, $analysis);
        }

        app(TaxonomyGlobalWeaknessService::class)->computeForUser($attempt->user);
    }

    protected function syncPublishedResultStandings(TaxonomyMockAttempt $anchorAttempt): void
    {
        $submittedAttempts = TaxonomyMockAttempt::query()
            ->where('taxonomy_mock_id', $anchorAttempt->taxonomy_mock_id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->orderBy('user_id')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get();

        if ($submittedAttempts->isEmpty()) {
            return;
        }

        $attemptNumbers = [];
        foreach ($submittedAttempts->groupBy('user_id') as $group) {
            foreach ($group->values() as $index => $attempt) {
                $attemptNumbers[(int) $attempt->id] = $index + 1;
            }
        }

        foreach ([1, 2] as $attemptNumber) {
            $bucketAttempts = $submittedAttempts
                ->filter(fn (TaxonomyMockAttempt $attempt) => ($attemptNumbers[(int) $attempt->id] ?? null) === $attemptNumber)
                ->sort(function (TaxonomyMockAttempt $left, TaxonomyMockAttempt $right) {
                    $scoreCompare = ((float) $right->score) <=> ((float) $left->score);
                    if ($scoreCompare !== 0) {
                        return $scoreCompare;
                    }

                    $accuracyCompare = ((float) $right->accuracy) <=> ((float) $left->accuracy);
                    if ($accuracyCompare !== 0) {
                        return $accuracyCompare;
                    }

                    $timeCompare = ((int) $left->time_spent_seconds) <=> ((int) $right->time_spent_seconds);
                    if ($timeCompare !== 0) {
                        return $timeCompare;
                    }

                    $submittedCompare = ($left->submitted_at?->timestamp ?? 0) <=> ($right->submitted_at?->timestamp ?? 0);
                    if ($submittedCompare !== 0) {
                        return $submittedCompare;
                    }

                    return ((int) $left->id) <=> ((int) $right->id);
                })
                ->values();

            $totalCandidates = $bucketAttempts->count();
            if ($totalCandidates === 0) {
                continue;
            }

            foreach ($bucketAttempts as $index => $attempt) {
                $rank = $index + 1;
                $percentile = $this->resolvePublishedPercentile($rank, $totalCandidates);
                $analysis = is_array($attempt->analysis) ? $attempt->analysis : [];
                data_set($analysis, 'ui.total_candidates', $totalCandidates);
                data_set($analysis, 'ui.published_attempt_number', $attemptNumber);

                TaxonomyMockAttempt::query()
                    ->whereKey($attempt->id)
                    ->update([
                        'rank' => $rank,
                        'percentile' => $percentile,
                        'analysis' => $analysis,
                    ]);
            }
        }

        $unpublishedAttemptIds = collect($attemptNumbers)
            ->filter(fn (int $attemptNumber) => $attemptNumber > 2)
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->values();

        if ($unpublishedAttemptIds->isEmpty()) {
            return;
        }

        $unpublishedAttempts = TaxonomyMockAttempt::query()
            ->whereIn('id', $unpublishedAttemptIds->all())
            ->get();

        foreach ($unpublishedAttempts as $attempt) {
            $analysis = is_array($attempt->analysis) ? $attempt->analysis : [];
            data_set($analysis, 'ui.total_candidates', null);
            data_set($analysis, 'ui.published_attempt_number', null);

            TaxonomyMockAttempt::query()
                ->whereKey($attempt->id)
                ->update([
                    'rank' => null,
                    'percentile' => null,
                    'analysis' => $analysis,
                ]);
        }
    }

    protected function resolvePublishedPercentile(int $rank, int $totalCandidates): float
    {
        if ($totalCandidates <= 1) {
            return 100.0;
        }

        return round((($totalCandidates - $rank) / ($totalCandidates - 1)) * 100, 1);
    }

    protected function isPrimaryWeaknessAttempt(TaxonomyMockAttempt $attempt): bool
    {
        if ($attempt->status !== 'submitted' || ! $attempt->submitted_at) {
            return false;
        }

        $firstSubmittedAttemptId = TaxonomyMockAttempt::query()
            ->where('user_id', $attempt->user_id)
            ->where('taxonomy_mock_id', $attempt->taxonomy_mock_id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->value('id');

        return (int) $firstSubmittedAttemptId === (int) $attempt->id;
    }

    protected function serializeAttempt(TaxonomyMockAttempt $attempt, bool $includeSwitchPayloads = true): array
    {
        $attempt->loadMissing([
            'mockTest.exam',
            'user',
            'answers.question.categoryTopic.masterTopic.subject',
        ]);

        $isReviewMode = $attempt->status === 'submitted';
        $viewService = app(TaxonomyQuestionViewService::class);
        $language = $attempt->user?->preferred_language ?: 'english';
        $attemptContext = $this->buildAttemptContext($attempt);

        $payload = array_merge($attempt->toArray(), [
            'mock_test_id' => $attempt->taxonomy_mock_id,
            'mock_test' => $attempt->mockTest?->toArray(),
            'accuracy' => $this->resolveAttemptAccuracy($attempt),
            'submit_lock' => MockSubmitLock::buildPayload(
                $attempt->mockTest?->mock_type,
                $attempt->elapsed_seconds,
                $attempt->time_remaining_seconds,
            ),
            'attempt_number' => $attemptContext['attempt_number'],
            'attempt_label' => $attemptContext['attempt_label'],
            'attempt_switcher' => $attemptContext['attempt_switcher'],
            'can_reattempt' => $attemptContext['can_reattempt'],
            'attempt_limit' => $attemptContext['attempt_limit'],
            'total_candidates' => data_get($attempt->analysis, 'ui.total_candidates'),
            'result_practice_payload' => $this->buildResultPracticePayload($attempt),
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

        return $payload;
    }

    protected function buildAttemptContext(TaxonomyMockAttempt $attempt): array
    {
        $submittedAttempts = TaxonomyMockAttempt::query()
            ->where('user_id', $attempt->user_id)
            ->where('taxonomy_mock_id', $attempt->taxonomy_mock_id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get()
            ->values();

        $actualSubmittedCount = $submittedAttempts->count();
        $publishedSubmittedWindow = $submittedAttempts->values();
        $attemptIndex = $publishedSubmittedWindow->search(fn (TaxonomyMockAttempt $candidate) => (int) $candidate->id === (int) $attempt->id);
        $attemptNumber = $attemptIndex !== false ? $attemptIndex + 1 : null;
        $attemptLabel = $attemptNumber !== null
            ? 'Attempt '.$attemptNumber
            : null;
        $switcherItems = $publishedSubmittedWindow
            ->values()
            ->map(function (TaxonomyMockAttempt $linkedAttempt, int $index) use ($attempt) {
                return [
                    'attempt_number' => $index + 1,
                    'label' => 'Attempt '.($index + 1),
                    'attempt_id' => $linkedAttempt->id,
                    'active' => (int) $linkedAttempt->id === (int) $attempt->id,
                    'disabled' => false,
                    'submitted_at' => optional($linkedAttempt->submitted_at)->toIso8601String(),
                    'score_percent' => $this->resolveAttemptScorePercent($linkedAttempt),
                ];
            })
            ->all();

        return [
            'attempt_number' => $attemptNumber,
            'attempt_label' => $attemptLabel,
            'attempt_switcher' => $switcherItems,
            'can_reattempt' => $actualSubmittedCount < 2,
            'attempt_limit' => [
                'max_attempts' => 2,
                'submitted_count' => $actualSubmittedCount,
            ],
        ];
    }

    protected function buildResultPracticePayload(TaxonomyMockAttempt $attempt): ?array
    {
        $weakTopicIds = collect(data_get($attempt->analysis, 'ui.weak_topics', []))
            ->map(fn ($topic) => (int) ($topic['topic_id'] ?? $topic['master_topic_id'] ?? 0))
            ->filter()
            ->unique()
            ->take(3)
            ->values();

        if ($weakTopicIds->isEmpty()) {
            return null;
        }

        return [
            'exam_id' => $attempt->mockTest?->taxonomy_exam_id,
            'mode' => 'mock_result_weak_topics',
            'question_count' => 10,
            'taxonomy_master_topic_ids' => $weakTopicIds->all(),
            'topic_id' => $weakTopicIds->first(),
        ];
    }

    protected function resolveAttemptScorePercent(TaxonomyMockAttempt $attempt): ?float
    {
        $accuracy = $this->resolveAttemptAccuracy($attempt);
        if ($accuracy !== null) {
            return $accuracy;
        }

        $instructionSnapshot = $attempt->instruction_snapshot;
        $markPerQuestion = (float) ($instructionSnapshot['mark_per_question'] ?? 0);
        $questionCount = (int) ($instructionSnapshot['question_count'] ?? 0);
        $totalMarks = $markPerQuestion > 0 && $questionCount > 0
            ? ($markPerQuestion * $questionCount)
            : 0;

        if ($totalMarks > 0) {
            return round((((float) ($attempt->score ?? 0)) / $totalMarks) * 100, 1);
        }

        $attempted = (int) (($attempt->correct_count ?? 0) + ($attempt->wrong_count ?? 0));
        if ($attempted > 0) {
            return round((((int) ($attempt->correct_count ?? 0)) / $attempted) * 100, 1);
        }

        return null;
    }

    protected function resolveAttemptAccuracy(TaxonomyMockAttempt $attempt): ?float
    {
        $attempted = (int) (($attempt->correct_count ?? 0) + ($attempt->wrong_count ?? 0));
        if ($attempted > 0) {
            return round((((int) ($attempt->correct_count ?? 0)) / $attempted) * 100);
        }

        if ($attempt->accuracy !== null) {
            return round((float) $attempt->accuracy);
        }

        return null;
    }

    protected function formatClock(int $seconds): string
    {
        $safeSeconds = max(0, $seconds);
        $minutes = intdiv($safeSeconds, 60);
        $remainder = $safeSeconds % 60;

        return sprintf('%02d:%02d', $minutes, $remainder);
    }
}
