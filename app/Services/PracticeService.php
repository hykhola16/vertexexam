<?php

namespace App\Services;

use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyPracticeSessionQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PracticeService
{
    public function createSession(User $user, array $payload): array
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

        $mode = (string) ($payload['mode'] ?? 'mixed');
        $questionIds = collect($payload['taxonomy_question_ids'] ?? $payload['question_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();
        $masterTopicIds = collect($payload['taxonomy_master_topic_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();
        $mentorWeakTopicMasterId = (int) ($payload['topic_id'] ?? $masterTopicIds->first() ?? 0);
        $mentorWeakTopicSubjectId = (int) ($payload['subject_id'] ?? 0);

        if ($mode === 'mentor_weak_topic' && $mentorWeakTopicMasterId > 0) {
            $existingSession = TaxonomyPracticeSession::query()
                ->where('user_id', $user->id)
                ->where('mode', 'mentor_weak_topic')
                ->where('status', 'in_progress')
                ->where('taxonomy_master_topic_id', $mentorWeakTopicMasterId)
                ->when($mentorWeakTopicSubjectId > 0, fn ($query) => $query->where('taxonomy_subject_id', $mentorWeakTopicSubjectId))
                ->latest('started_at')
                ->latest('id')
                ->first();

            if ($existingSession) {
                return $this->serializeSession($existingSession->fresh());
            }

            $hasCompletedWeakTopicSession = TaxonomyPracticeSession::query()
                ->where('user_id', $user->id)
                ->where('mode', 'mentor_weak_topic')
                ->where('status', 'completed')
                ->where('taxonomy_master_topic_id', $mentorWeakTopicMasterId)
                ->when($mentorWeakTopicSubjectId > 0, fn ($query) => $query->where('taxonomy_subject_id', $mentorWeakTopicSubjectId))
                ->exists();

            if ($questionIds->isEmpty() || $hasCompletedWeakTopicSession) {
                $regeneratedPayload = app(TaxonomyMentorPracticeService::class)->weakTopicPayloadForMaster(
                    $user,
                    $mentorWeakTopicMasterId,
                    $mentorWeakTopicSubjectId > 0 ? $mentorWeakTopicSubjectId : null,
                    (int) $guard['count']
                );

                $questionIds = collect($regeneratedPayload['taxonomy_question_ids'] ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->filter()
                    ->unique()
                    ->values();

                if ($questionIds->isEmpty()) {
                    throw ValidationException::withMessages(['questions' => 'No questions available for the selected setup.']);
                }

                $payload['exam_id'] = $regeneratedPayload['exam_id'] ?? ($payload['exam_id'] ?? null);
                $payload['subject_id'] = $regeneratedPayload['subject_id'] ?? ($payload['subject_id'] ?? null);
                $payload['topic_id'] = $regeneratedPayload['topic_id'] ?? ($payload['topic_id'] ?? null);
                $payload['taxonomy_category_topic_ids'] = $regeneratedPayload['taxonomy_category_topic_ids'] ?? ($payload['taxonomy_category_topic_ids'] ?? []);
                $payload['taxonomy_master_topic_ids'] = $regeneratedPayload['taxonomy_master_topic_ids'] ?? ($payload['taxonomy_master_topic_ids'] ?? []);
                $payload['mentor'] = $regeneratedPayload['mentor'] ?? ($payload['mentor'] ?? null);
            }
        }

        if (in_array($mode, ['mentor_full_improvement', 'mentor_trial_weak_topics'], true)) {
            $existingSmartSession = $this->findMatchingInProgressMentorSmartSession($user, $mode, $payload);

            if ($existingSmartSession) {
                return $this->serializeSession($existingSmartSession->fresh());
            }
        }

        $difficulty = $guard['difficulty'] ?? ($payload['difficulty'] ?? null);
        $questions = $questionIds->isEmpty()
            ? $this->resolveGenericPracticeQuestions($user, $payload, $masterTopicIds, $difficulty, $guard['count'], $mode)
            : $this->practiceQuestionQuery($user, $payload, $masterTopicIds, $difficulty, $mode)
                ->whereIn('id', $questionIds)
                ->get();

        if ($questionIds->isNotEmpty()) {
            $orderMap = array_flip($questionIds->all());
            $questions = $questions
                ->sortBy(fn (TaxonomyQuestion $question) => $orderMap[$question->id] ?? PHP_INT_MAX)
                ->values()
                ->take($guard['count']);
        }

        if ($questions->isEmpty()) {
            throw ValidationException::withMessages(['questions' => 'No questions available for the selected setup.']);
        }

        $firstQuestion = $questions->first();
        $firstMaster = $firstQuestion?->categoryTopic?->masterTopic;

        $session = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => (int) ($payload['exam_id'] ?? data_get($firstMaster, 'subject.taxonomy_exam_id') ?? 1),
            'taxonomy_subject_id' => $payload['subject_id'] ?? $firstMaster?->taxonomy_subject_id,
            'taxonomy_master_topic_id' => $payload['topic_id'] ?? null,
            'mode' => $mode,
            'difficulty' => $difficulty,
            'status' => 'in_progress',
            'question_count' => $questions->count(),
            'timed' => (bool) ($payload['timed'] ?? false),
            'started_at' => now(),
            'meta' => [
                'language' => $payload['language'] ?? ($user->preferred_language ?: 'english'),
                'explanation_mode' => $payload['explanation_mode'] ?? 'smart',
                'taxonomy_category_topic_ids' => collect($payload['taxonomy_category_topic_ids'] ?? [])->map(fn ($id) => (int) $id)->values()->all(),
                'taxonomy_master_topic_ids' => collect($payload['taxonomy_master_topic_ids'] ?? [])->map(fn ($id) => (int) $id)->values()->all(),
                'mentor' => $payload['mentor'] ?? null,
                'coverage_gap' => $payload['coverage_gap'] ?? null,
                'discovery' => $payload['discovery'] ?? null,
                'smart_practice' => $payload['smart_practice'] ?? null,
            ],
        ]);

        foreach ($questions->values() as $index => $question) {
            TaxonomyPracticeSessionQuestion::query()->create([
                'taxonomy_practice_session_id' => $session->id,
                'taxonomy_question_id' => $question->id,
                'position' => $index + 1,
            ]);
        }

        return $this->serializeSession($session->fresh());
    }

    protected function findMatchingInProgressMentorSmartSession(User $user, string $mode, array $payload): ?TaxonomyPracticeSession
    {
        $variant = (string) data_get($payload, 'smart_practice.variant', '');
        if ($variant === '') {
            return null;
        }

        $subjectId = isset($payload['subject_id']) && $payload['subject_id'] !== null
            ? (int) $payload['subject_id']
            : null;

        return TaxonomyPracticeSession::query()
            ->where('user_id', $user->id)
            ->where('mode', $mode)
            ->where('status', 'in_progress')
            ->when($subjectId, fn ($query) => $query->where('taxonomy_subject_id', $subjectId))
            ->latest('started_at')
            ->latest('id')
            ->get()
            ->first(function (TaxonomyPracticeSession $session) use ($variant) {
                return (string) data_get($session->meta, 'smart_practice.variant', '') === $variant;
            });
    }

    public function answer(TaxonomyPracticeSession $session, array $payload): array
    {
        $sessionQuestion = $session->sessionQuestions()->whereKey($payload['session_question_id'])->firstOrFail();
        $question = $sessionQuestion->question()->with('categoryTopic.masterTopic.subject')->firstOrFail();
        $viewService = app(TaxonomyQuestionViewService::class);
        $selectedOptionKey = $viewService->optionKeyFromId($payload['selected_option_id'] ?? null);
        $correctOptionKey = $viewService->correctOptionKey($question);
        $isSkipped = (bool) ($payload['is_skipped'] ?? false);
        $isCorrect = ! $isSkipped && $selectedOptionKey !== null && $selectedOptionKey === $correctOptionKey;

        $sessionQuestion->update([
            'selected_option_key' => $selectedOptionKey,
            'is_correct' => $isSkipped ? null : $isCorrect,
            'is_bookmarked' => (bool) ($payload['bookmark'] ?? false),
            'is_skipped' => $isSkipped,
            'time_spent_seconds' => (int) ($payload['time_spent_seconds'] ?? 0),
        ]);

        app(TaxonomyRevisionService::class)->syncFromAnswer($session->user()->firstOrFail(), $question, $isCorrect, $isSkipped ? 'skipped' : 'wrong_question');
        app(TaxonomyRevisionService::class)->toggleBookmark($session->user()->firstOrFail(), $question, (bool) ($payload['bookmark'] ?? false));

        $this->recalculate($session->fresh('sessionQuestions'));

        return $this->serializeSession($session->fresh());
    }

    public function complete(TaxonomyPracticeSession $session): array
    {
        $session = $session->fresh('sessionQuestions.question.categoryTopic.masterTopic.subject');

        if ((string) $session->status === 'completed') {
            return $this->serializeSession($session);
        }

        $session = $this->recalculate($session);
        $session->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        if (in_array((string) $session->mode, ['mentor_full_improvement', 'mentor_trial_weak_topics'], true)) {
            $mentorPracticeService = app(TaxonomyMentorPracticeService::class);
            $impact = $mentorPracticeService->buildPracticeImpact($session->fresh('sessionQuestions.question.categoryTopic.masterTopic.subject'));

            if ($impact) {
                if (($impact['hero_impact']['status'] ?? null) === 'qualified' && ! empty($impact['hero_impact']['hero_topic_id'])) {
                    $session->taxonomy_master_topic_id = (int) $impact['hero_impact']['hero_topic_id'];
                }

                $session->meta = array_merge((array) ($session->meta ?? []), [
                    'practice_impact' => $impact,
                ]);
                $session->save();

                if (($impact['hero_impact']['status'] ?? null) === 'qualified' && ! empty($impact['hero_impact']['hero_topic_id'])) {
                    $progress = $mentorPracticeService->progressContextForMasterTopic($session->user()->firstOrFail(), (int) $impact['hero_impact']['hero_topic_id']);
                    $impact['hero_impact']['progress_earned'] = (int) ($progress['progress'] ?? 0);
                    $impact['hero_impact']['new_hero_state'] = $progress['state'] ?? 'awaiting_validation';
                    $impact['summary_text'] = trim(($impact['summary_text'] ?? '').' Mock validation is still needed to confirm improvement.');
                    $session->meta = array_merge((array) ($session->meta ?? []), [
                        'practice_impact' => $impact,
                    ]);
                    $session->save();
                }
            }
        }

        app(TaxonomyCategoryProgressService::class)->sync($session->user()->firstOrFail());

        return $this->serializeSession($session->fresh());
    }

    protected function recalculate(TaxonomyPracticeSession $session): TaxonomyPracticeSession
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

    public function serializeSession(TaxonomyPracticeSession $session): array
    {
        $session->loadMissing([
            'user',
            'subject',
            'topic',
            'sessionQuestions.question.categoryTopic.masterTopic.subject',
        ]);

        $language = (string) ($session->meta['language'] ?? ($session->user?->preferred_language ?: 'english'));
        $viewService = app(TaxonomyQuestionViewService::class);

        return array_merge($session->toArray(), [
            'subject_id' => $session->taxonomy_subject_id,
            'topic_id' => $session->taxonomy_master_topic_id,
            'session_questions' => $session->sessionQuestions
                ->sortBy('position')
                ->values()
                ->map(function (TaxonomyPracticeSessionQuestion $sessionQuestion) use ($viewService, $language) {
                    $question = $sessionQuestion->question;
                    $selectedOptionId = $sessionQuestion->selected_option_key
                        ? $viewService->optionId($question, $sessionQuestion->selected_option_key)
                        : null;

                    return array_merge($sessionQuestion->toArray(), [
                        'practice_session_id' => $sessionQuestion->taxonomy_practice_session_id,
                        'question_id' => $sessionQuestion->taxonomy_question_id,
                        'selected_option_id' => $selectedOptionId,
                        'question' => $viewService->buildQuestionPayload($question, $language, true),
                    ]);
                })
                ->all(),
        ]);
    }

    protected function resolveGenericPracticeQuestions(
        User $user,
        array $payload,
        Collection $masterTopicIds,
        ?string $difficulty,
        int $limit,
        string $mode
    ): Collection {
        $questionIds = $this->genericPracticeQuestionIds($user, $payload, $masterTopicIds, $difficulty, $limit, $mode);
        if (empty($questionIds)) {
            return collect();
        }

        $orderMap = array_flip($questionIds);

        return TaxonomyQuestion::query()
            ->with('categoryTopic.masterTopic.subject')
            ->whereIn('id', $questionIds)
            ->get()
            ->sortBy(fn (TaxonomyQuestion $question) => $orderMap[$question->id] ?? PHP_INT_MAX)
            ->values();
    }

    protected function genericPracticeQuestionIds(
        User $user,
        array $payload,
        Collection $masterTopicIds,
        ?string $difficulty,
        int $limit,
        string $mode
    ): array {
        $weakSubjectId = $this->resolvedWeakSubjectId($user, $mode);
        $categoryTopicIds = collect($payload['taxonomy_category_topic_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        return DB::table('taxonomy_questions as tq')
            ->leftJoinSub(
                DB::table('taxonomy_mock_attempt_answers as tmaa')
                    ->join('taxonomy_mock_attempts as tma', 'tma.id', '=', 'tmaa.taxonomy_mock_attempt_id')
                    ->selectRaw('tmaa.taxonomy_question_id, COUNT(tmaa.id) as seen_count, MAX(tma.submitted_at) as last_seen_at')
                    ->where('tma.user_id', $user->id)
                    ->where('tma.status', 'submitted')
                    ->whereNotNull('tma.submitted_at')
                    ->groupBy('tmaa.taxonomy_question_id'),
                'mock_seen',
                'mock_seen.taxonomy_question_id',
                '=',
                'tq.id'
            )
            ->leftJoinSub(
                DB::table('taxonomy_practice_session_questions as tpsq')
                    ->join('taxonomy_practice_sessions as tps', 'tps.id', '=', 'tpsq.taxonomy_practice_session_id')
                    ->selectRaw('tpsq.taxonomy_question_id, COUNT(tpsq.id) as seen_count, MAX(tps.completed_at) as last_seen_at')
                    ->where('tps.user_id', $user->id)
                    ->where('tps.status', 'completed')
                    ->whereNotNull('tps.completed_at')
                    ->groupBy('tpsq.taxonomy_question_id'),
                'practice_seen',
                'practice_seen.taxonomy_question_id',
                '=',
                'tq.id'
            )
            ->join('taxonomy_category_topics as tct', 'tct.id', '=', 'tq.taxonomy_category_topic_id')
            ->join('taxonomy_master_topics as tmt', 'tmt.id', '=', 'tct.taxonomy_master_topic_id')
            ->where('tq.is_active', true)
            ->when(! empty($payload['subject_id']), fn ($query) => $query->where('tmt.taxonomy_subject_id', (int) $payload['subject_id']))
            ->when(! empty($payload['topic_id']), fn ($query) => $query->where('tct.taxonomy_master_topic_id', (int) $payload['topic_id']))
            ->when(empty($payload['topic_id']) && $masterTopicIds->isNotEmpty(), fn ($query) => $query->whereIn('tct.taxonomy_master_topic_id', $masterTopicIds->all()))
            ->when($categoryTopicIds->isNotEmpty(), fn ($query) => $query->whereIn('tq.taxonomy_category_topic_id', $categoryTopicIds->all()))
            ->when($difficulty, fn ($query) => $query->where('tq.difficulty', $difficulty))
            ->when($weakSubjectId > 0, fn ($query) => $query->where('tmt.taxonomy_subject_id', $weakSubjectId))
            ->select([
                'tq.id',
                DB::raw('COALESCE(mock_seen.seen_count, 0) + COALESCE(practice_seen.seen_count, 0) as total_seen_count'),
                DB::raw("CASE
                    WHEN mock_seen.last_seen_at IS NULL AND practice_seen.last_seen_at IS NULL THEN NULL
                    WHEN COALESCE(mock_seen.last_seen_at, '1970-01-01 00:00:00') >= COALESCE(practice_seen.last_seen_at, '1970-01-01 00:00:00')
                        THEN mock_seen.last_seen_at
                    ELSE practice_seen.last_seen_at
                END as last_seen_at"),
            ])
            ->orderBy('total_seen_count')
            ->orderByRaw("CASE WHEN mock_seen.last_seen_at IS NULL AND practice_seen.last_seen_at IS NULL THEN 0 ELSE 1 END")
            ->orderBy('last_seen_at')
            ->orderBy('tq.id')
            ->limit(max(1, $limit))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    protected function practiceQuestionQuery(
        User $user,
        array $payload,
        Collection $masterTopicIds,
        ?string $difficulty,
        string $mode
    ) {
        $query = TaxonomyQuestion::query()
            ->with('categoryTopic.masterTopic.subject')
            ->where('is_active', true);

        if (! empty($payload['subject_id'])) {
            $query->whereHas('categoryTopic.masterTopic', fn ($builder) => $builder->where('taxonomy_subject_id', (int) $payload['subject_id']));
        }

        if (! empty($payload['topic_id'])) {
            $query->whereHas('categoryTopic', fn ($builder) => $builder->where('taxonomy_master_topic_id', (int) $payload['topic_id']));
        } elseif ($masterTopicIds->isNotEmpty()) {
            $query->whereHas('categoryTopic', fn ($builder) => $builder->whereIn('taxonomy_master_topic_id', $masterTopicIds->all()));
        }

        if ($difficulty) {
            $query->where('difficulty', $difficulty);
        }

        $weakSubjectId = $this->resolvedWeakSubjectId($user, $mode);
        if ($weakSubjectId > 0) {
            $query->whereHas('categoryTopic.masterTopic', fn ($builder) => $builder->where('taxonomy_subject_id', $weakSubjectId));
        }

        return $query;
    }

    protected function resolvedWeakSubjectId(User $user, string $mode): int
    {
        if ($mode !== 'weak_subject') {
            return 0;
        }

        $weakSubject = collect(app(AnalyticsService::class)->subjectPerformance($user))
            ->filter(fn (array $subject) => (int) ($subject['attempts'] ?? 0) > 0)
            ->sortBy('accuracy')
            ->first();

        return (int) ($weakSubject['id'] ?? 0);
    }
}
