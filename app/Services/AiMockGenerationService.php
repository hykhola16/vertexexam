<?php

namespace App\Services;

use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomySubject;
use App\Models\User;
use App\Support\Mocks\MockExamRules;
use App\Support\PlanType;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class AiMockGenerationService
{
    protected const AI_MOCK_QUESTION_COOLDOWN_WINDOW = 50;
    protected const SCOPED_AI_COOLDOWN_DAYS = 15;
    protected const SUBJECT_AI_QUESTION_COUNT = 30;
    protected const SUBJECT_AI_DURATION_MINUTES = 30;
    protected const TOPIC_AI_QUESTION_COUNT = 10;
    protected const TOPIC_AI_DURATION_MINUTES = 10;

    public function __construct(
        protected ExamCatalogBridgeService $examCatalogBridge,
        protected PlanService $planService,
        protected TaxonomyMockBuilderService $mockBuilderService,
    ) {
    }

    public function buildGeneratorCard(User $user, ?TaxonomyExam $selectedExam): ?array
    {
        if (! $selectedExam || ! $this->resolveFullAiBlueprintConfig($selectedExam)) {
            return null;
        }

        $planType = $this->planService->syncUserPlan($user);
        $blockingMock = $this->findBlockingAiMock($user, $selectedExam->id);
        $premium = $planType === PlanType::PREMIUM;

        return [
            'visible' => true,
            'supported' => true,
            'locked' => ! $premium,
            'can_generate' => $premium && ! $blockingMock,
            'title' => 'Generate AI Mock',
            'description' => 'Create a fresh full-length AI mock using the active exam blueprint.',
            'cta_label' => ! $premium
                ? 'Unlock Now'
                : ($blockingMock ? 'Complete Current AI Mock' : 'Generate AI Mock'),
            'action_type' => ! $premium ? 'upgrade' : 'generate_ai_mock',
            'disabled_reason' => $blockingMock
                ? 'Complete your current AI mock before generating the next one.'
                : null,
            'upgrade_notice' => 'Premium access is required to generate AI mocks.',
            'upgrade_url' => route('billing.plans'),
            'exam_name' => $selectedExam->name,
        ];
    }

    public function buildSubjectGeneratorCard(User $user, ?TaxonomyExam $selectedExam): ?array
    {
        if (! $selectedExam) {
            return null;
        }

        $planType = $this->planService->syncUserPlan($user);
        $premium = $planType === PlanType::PREMIUM;
        $subjects = $selectedExam->subjects
            ->where('is_active', true)
            ->values();

        return [
            'visible' => true,
            'supported' => $subjects->isNotEmpty(),
            'locked' => ! $premium,
            'can_generate' => $premium && $subjects->isNotEmpty(),
            'title' => 'Generate Subject AI Mock',
            'description' => 'Choose one subject and generate a fresh 30-question AI subject mock.',
            'cta_label' => ! $premium ? 'Unlock Now' : 'Generate with AI',
            'action_type' => ! $premium ? 'upgrade' : 'generate_ai_mock',
            'disabled_reason' => $subjects->isEmpty() ? 'No active subjects are available for this exam yet.' : null,
            'upgrade_notice' => 'Premium access is required to generate AI mocks.',
            'upgrade_url' => route('billing.plans'),
            'exam_name' => $selectedExam->name,
            'question_count' => self::SUBJECT_AI_QUESTION_COUNT,
            'duration_minutes' => self::SUBJECT_AI_DURATION_MINUTES,
            'cooldown_days' => self::SCOPED_AI_COOLDOWN_DAYS,
        ];
    }

    public function buildTopicGeneratorCard(User $user, ?TaxonomyExam $selectedExam): ?array
    {
        if (! $selectedExam) {
            return null;
        }

        $planType = $this->planService->syncUserPlan($user);
        $premium = $planType === PlanType::PREMIUM;
        $subjects = $selectedExam->subjects
            ->where('is_active', true)
            ->filter(fn (TaxonomySubject $subject) => $subject->masterTopics->where('is_active', true)->isNotEmpty())
            ->values();

        return [
            'visible' => true,
            'supported' => $subjects->isNotEmpty(),
            'locked' => ! $premium,
            'can_generate' => $premium && $subjects->isNotEmpty(),
            'title' => 'Generate Topic AI Mock',
            'description' => 'Choose one subject and one topic to generate a focused 10-question AI topic mock.',
            'cta_label' => ! $premium ? 'Unlock Now' : 'Generate with AI',
            'action_type' => ! $premium ? 'upgrade' : 'generate_ai_mock',
            'disabled_reason' => $subjects->isEmpty() ? 'No active topics are available for this exam yet.' : null,
            'upgrade_notice' => 'Premium access is required to generate AI mocks.',
            'upgrade_url' => route('billing.plans'),
            'exam_name' => $selectedExam->name,
            'question_count' => self::TOPIC_AI_QUESTION_COUNT,
            'duration_minutes' => self::TOPIC_AI_DURATION_MINUTES,
            'cooldown_days' => self::SCOPED_AI_COOLDOWN_DAYS,
        ];
    }

    public function generate(User $user, array $options = []): TaxonomyMock
    {
        $mode = strtolower(trim((string) ($options['mode'] ?? 'full')));

        return match ($mode) {
            'subject' => $this->generateSubject($user, (int) ($options['subject_id'] ?? 0)),
            'topic' => $this->generateTopic(
                $user,
                (int) ($options['subject_id'] ?? 0),
                (int) ($options['master_topic_id'] ?? 0)
            ),
            default => $this->generateFull($user),
        };
    }

    protected function generateFull(User $user): TaxonomyMock
    {
        $planType = $this->planService->syncUserPlan($user);
        if ($planType !== PlanType::PREMIUM) {
            throw ValidationException::withMessages([
                'plan' => 'Premium access is required to generate AI mocks.',
            ]);
        }

        $selectedExam = $this->resolveSelectedExam($user);
        if (! $selectedExam) {
            throw ValidationException::withMessages([
                'exam' => 'Select an active exam before generating an AI mock.',
            ]);
        }

        $blueprint = $this->resolveFullAiBlueprintConfig($selectedExam);
        if (! $blueprint) {
            throw ValidationException::withMessages([
                'exam' => 'Full AI mock is not configured for your active exam yet.',
            ]);
        }

        if ($blockingMock = $this->findBlockingAiMock($user, $selectedExam->id)) {
            throw ValidationException::withMessages([
                'mock' => 'Complete your current AI mock before generating the next one.',
            ]);
        }

        $sequence = $this->nextAiSequence($user, $selectedExam->id);
        $input = $this->buildMockInput(
            $selectedExam,
            $sequence,
            $blueprint,
            $this->recentAiCooldownQuestionIds($user, $selectedExam->id)
        );
        $mock = $this->mockBuilderService->create($input, $user->id);

        $builderPayload = (array) ($mock->builder_payload ?? []);
        $summaryPayload = (array) ($mock->summary_payload ?? []);
        $aiMeta = [
            'is_ai_generated' => true,
            'ai_owner_user_id' => (int) $user->id,
            'ai_mock_sequence' => $sequence,
            'ai_mock_key' => sprintf('full_exam_%d', $selectedExam->id),
            'ai_generation_mode' => 'random_subject_pool',
        ];

        $mock->update([
            'builder_payload' => array_merge($builderPayload, $aiMeta),
            'summary_payload' => array_merge($summaryPayload, $aiMeta),
        ]);

        return $mock->fresh(['exam', 'creator']);
    }

    protected function generateSubject(User $user, int $subjectId): TaxonomyMock
    {
        $planType = $this->planService->syncUserPlan($user);
        if ($planType !== PlanType::PREMIUM) {
            throw ValidationException::withMessages([
                'plan' => 'Premium access is required to generate AI mocks.',
            ]);
        }

        $selectedExam = $this->resolveSelectedExam($user);
        if (! $selectedExam) {
            throw ValidationException::withMessages([
                'exam' => 'Select an active exam before generating an AI mock.',
            ]);
        }

        $subject = $this->resolveSubjectForExam($selectedExam, $subjectId);

        if ($blockingMock = $this->findBlockingScopedAiMock($user, $selectedExam->id, 'subject', $subject->id)) {
            throw ValidationException::withMessages([
                'mock' => 'Complete your current AI subject mock before generating the next one for this subject.',
            ]);
        }

        $sequence = $this->nextScopedAiSequence($user, $selectedExam->id, 'subject', $subject->id);
        $input = $this->buildSubjectMockInput(
            $selectedExam,
            $subject,
            $sequence,
            $this->recentScopedCooldownQuestionIds($user, $selectedExam->id, 'subject', $subject->id)
        );
        $mock = $this->mockBuilderService->create($input, $user->id);

        return $this->tagScopedAiMock($mock, [
            'ai_mock_sequence' => $sequence,
            'ai_mock_key' => sprintf('subject_%d', $subject->id),
            'ai_generation_mode' => 'subject',
            'ai_subject_id' => $subject->id,
            'ai_subject_name' => $subject->name,
        ]);
    }

    protected function generateTopic(User $user, int $subjectId, int $masterTopicId): TaxonomyMock
    {
        $planType = $this->planService->syncUserPlan($user);
        if ($planType !== PlanType::PREMIUM) {
            throw ValidationException::withMessages([
                'plan' => 'Premium access is required to generate AI mocks.',
            ]);
        }

        $selectedExam = $this->resolveSelectedExam($user);
        if (! $selectedExam) {
            throw ValidationException::withMessages([
                'exam' => 'Select an active exam before generating an AI mock.',
            ]);
        }

        $subject = $this->resolveSubjectForExam($selectedExam, $subjectId);
        $masterTopic = $this->resolveMasterTopicForSubject($subject, $masterTopicId);

        if ($blockingMock = $this->findBlockingScopedAiMock($user, $selectedExam->id, 'topic', $subject->id, $masterTopic->id)) {
            throw ValidationException::withMessages([
                'mock' => 'Complete your current AI topic mock before generating the next one for this topic.',
            ]);
        }

        $sequence = $this->nextScopedAiSequence($user, $selectedExam->id, 'topic', $subject->id, $masterTopic->id);
        $input = $this->buildTopicMockInput(
            $selectedExam,
            $subject,
            $masterTopic,
            $sequence,
            $this->recentScopedCooldownQuestionIds($user, $selectedExam->id, 'topic', $subject->id, $masterTopic->id)
        );
        $mock = $this->mockBuilderService->create($input, $user->id);

        return $this->tagScopedAiMock($mock, [
            'ai_mock_sequence' => $sequence,
            'ai_mock_key' => sprintf('topic_%d_%d', $subject->id, $masterTopic->id),
            'ai_generation_mode' => 'topic',
            'ai_subject_id' => $subject->id,
            'ai_subject_name' => $subject->name,
            'ai_master_topic_id' => $masterTopic->id,
            'ai_master_topic_name' => $masterTopic->name,
        ]);
    }

    public function canUserAccessMock(User $user, TaxonomyMock $mock): bool
    {
        return (bool) ($this->mockAccess($user, $mock)['allowed'] ?? false);
    }

    /**
     * @return array{allowed: bool, message: ?string, reason: ?string}
     */
    public function mockAccess(User $user, TaxonomyMock $mock): array
    {
        if (! $mock->is_active) {
            return [
                'allowed' => false,
                'message' => 'This mock is currently inactive.',
                'reason' => 'inactive',
            ];
        }

        if ($this->isAiGeneratedMock($mock) && (int) $this->aiOwnerUserId($mock) !== (int) $user->id) {
            return [
                'allowed' => false,
                'message' => 'This AI mock belongs to another student.',
                'reason' => 'ownership',
            ];
        }

        if ((string) $mock->mock_type === 'expert') {
            $planType = $this->planService->syncUserPlan($user);
            $allowedPlanTypes = $this->allowedPlanTypesForMock($mock);

            if (! in_array($planType, $allowedPlanTypes, true)) {
                return [
                    'allowed' => false,
                    'message' => sprintf(
                        'This expert mock is available only for %s students.',
                        $this->formatPlanTypeList($allowedPlanTypes)
                    ),
                    'reason' => 'plan',
                ];
            }
        }

        return [
            'allowed' => true,
            'message' => null,
            'reason' => null,
        ];
    }

    public function isAiGeneratedMock(TaxonomyMock|array $mock): bool
    {
        $builderPayload = is_array($mock) ? (array) ($mock['builder_payload'] ?? []) : (array) ($mock->builder_payload ?? []);
        $summaryPayload = is_array($mock) ? (array) ($mock['summary_payload'] ?? []) : (array) ($mock->summary_payload ?? []);

        return (bool) (Arr::get($builderPayload, 'is_ai_generated') || Arr::get($summaryPayload, 'is_ai_generated'));
    }

    public function aiSequence(TaxonomyMock|array $mock): ?int
    {
        $builderPayload = is_array($mock) ? (array) ($mock['builder_payload'] ?? []) : (array) ($mock->builder_payload ?? []);
        $summaryPayload = is_array($mock) ? (array) ($mock['summary_payload'] ?? []) : (array) ($mock->summary_payload ?? []);
        $sequence = Arr::get($summaryPayload, 'ai_mock_sequence', Arr::get($builderPayload, 'ai_mock_sequence'));

        return is_numeric($sequence) ? max(1, (int) $sequence) : null;
    }

    protected function resolveSelectedExam(User $user): ?TaxonomyExam
    {
        $resolvedExamId = $user->selected_exam_id
            ? $this->examCatalogBridge->resolveTaxonomyExamId($user->selected_exam_id)
            : null;

        if (! $resolvedExamId) {
            return null;
        }

        return TaxonomyExam::query()
            ->where('is_active', true)
            ->with('subjects')
            ->find($resolvedExamId);
    }

    protected function findBlockingAiMock(User $user, int $examId): ?TaxonomyMock
    {
        return $this->userOwnedFullAiMocks($user, $examId)
            ->first(function (TaxonomyMock $mock) use ($user) {
                $hasSubmittedAttempt = TaxonomyMockAttempt::query()
                    ->where('user_id', $user->id)
                    ->where('taxonomy_mock_id', $mock->id)
                    ->where('status', 'submitted')
                    ->whereNotNull('submitted_at')
                    ->exists();

                $hasActiveAttempt = TaxonomyMockAttempt::query()
                    ->where('user_id', $user->id)
                    ->where('taxonomy_mock_id', $mock->id)
                    ->whereIn('status', ['in_progress', 'paused'])
                    ->exists();

                return ! $hasSubmittedAttempt || $hasActiveAttempt;
            });
    }

    protected function nextAiSequence(User $user, int $examId): int
    {
        return $this->userOwnedFullAiMocks($user, $examId)->count() + 1;
    }

    protected function userOwnedFullAiMocks(User $user, int $examId): Collection
    {
        return $this->userOwnedAiMocks($user, $examId)
            ->filter(function (TaxonomyMock $mock) {
                $builderPayload = (array) ($mock->builder_payload ?? []);
                $summaryPayload = (array) ($mock->summary_payload ?? []);
                $generationMode = (string) Arr::get($summaryPayload, 'ai_generation_mode', Arr::get($builderPayload, 'ai_generation_mode'));

                return (string) $mock->mock_type === 'full'
                    && ($generationMode === '' || $generationMode === 'random_subject_pool');
            })
            ->values();
    }

    protected function userOwnedAiMocks(User $user, int $examId): Collection
    {
        return TaxonomyMock::query()
            ->where('taxonomy_exam_id', $examId)
            ->where('created_by', $user->id)
            ->where('is_active', true)
            ->latest('id')
            ->get()
            ->filter(fn (TaxonomyMock $mock) => $this->isAiGeneratedMock($mock) && $this->canUserAccessMock($user, $mock))
            ->values();
    }

    protected function aiOwnerUserId(TaxonomyMock|array $mock): ?int
    {
        $builderPayload = is_array($mock) ? (array) ($mock['builder_payload'] ?? []) : (array) ($mock->builder_payload ?? []);
        $summaryPayload = is_array($mock) ? (array) ($mock['summary_payload'] ?? []) : (array) ($mock->summary_payload ?? []);
        $ownerId = Arr::get($summaryPayload, 'ai_owner_user_id', Arr::get($builderPayload, 'ai_owner_user_id'));

        return is_numeric($ownerId) ? (int) $ownerId : null;
    }

    /**
     * @return array<int, string>
     */
    protected function allowedPlanTypesForMock(TaxonomyMock $mock): array
    {
        $allowedPlanTypes = collect((array) data_get($mock->meta, 'allowed_plan_types', PlanType::all()))
            ->map(fn ($planType) => (string) $planType)
            ->filter(fn (string $planType) => in_array($planType, PlanType::all(), true))
            ->values()
            ->all();

        return $allowedPlanTypes === [] ? PlanType::all() : $allowedPlanTypes;
    }

    /**
     * @param  array<int, string>  $allowedPlanTypes
     */
    protected function formatPlanTypeList(array $allowedPlanTypes): string
    {
        return collect($allowedPlanTypes)
            ->map(fn (string $planType) => match ($planType) {
                PlanType::TRIAL => 'Trial',
                PlanType::FREE => 'Free',
                PlanType::PREMIUM => 'Premium',
                default => ucfirst($planType),
            })
            ->implode(', ');
    }

    protected function buildMockInput(
        TaxonomyExam $exam,
        int $sequence,
        array $blueprint,
        array $excludeQuestionIds = []
    ): array
    {
        $subjects = array_values((array) ($blueprint['subjects'] ?? []));
        $totalQuestions = max(1, (int) ($blueprint['total_questions'] ?? array_sum(array_map(
            fn (array $subject) => (int) ($subject['question_count'] ?? 0),
            $subjects
        ))));

        return [
            'taxonomy_exam_id' => $exam->id,
            'name' => sprintf('%s AI Mock %02d', $exam->name, $sequence),
            'mock_type' => 'full',
            'total_questions' => $totalQuestions,
            'duration_minutes' => (int) ($blueprint['duration_minutes'] ?? 105),
            'order_mode' => 'random',
            'mark_per_question' => (float) ($blueprint['mark_per_question'] ?? MockExamRules::MARK_PER_QUESTION),
            'negative_mark_enabled' => (bool) ($blueprint['negative_mark_enabled'] ?? MockExamRules::NEGATIVE_MARK_ENABLED),
            'negative_mark' => (float) ($blueprint['negative_mark'] ?? MockExamRules::NEGATIVE_MARK),
            'unselected_penalty' => (float) ($blueprint['unselected_penalty'] ?? MockExamRules::UNSELECTED_PENALTY),
            'comment' => 'AI-generated full mock using random subject-pool selection.',
            'builder_state' => json_encode([
                'subjects' => $subjects,
                'exclude_question_ids' => array_values(array_unique(array_map('intval', $excludeQuestionIds))),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    protected function resolveFullAiBlueprintConfig(TaxonomyExam $exam): ?array
    {
        $sourceMock = $this->resolveFullAiBlueprintSourceMock($exam);
        if (! $sourceMock) {
            return null;
        }

        $subjects = $this->normalizeFullAiBlueprintSubjects($exam, (array) data_get($sourceMock->builder_payload, 'subjects', []));
        if ($subjects === []) {
            return null;
        }

        $meta = $sourceMock->meta;

        return [
            'source_mock_id' => $sourceMock->id,
            'total_questions' => array_sum(array_map(
                fn (array $subject) => (int) ($subject['question_count'] ?? 0),
                $subjects
            )),
            'duration_minutes' => (int) ($sourceMock->duration_minutes ?: 105),
            'mark_per_question' => (float) ($meta['mark_per_question'] ?? MockExamRules::MARK_PER_QUESTION),
            'negative_mark_enabled' => (bool) ($meta['negative_mark_enabled'] ?? MockExamRules::NEGATIVE_MARK_ENABLED),
            'negative_mark' => (float) ($meta['negative_mark'] ?? MockExamRules::NEGATIVE_MARK),
            'unselected_penalty' => (float) ($meta['unselected_penalty'] ?? MockExamRules::UNSELECTED_PENALTY),
            'subjects' => $subjects,
        ];
    }

    protected function resolveFullAiBlueprintSourceMock(TaxonomyExam $exam): ?TaxonomyMock
    {
        return TaxonomyMock::query()
            ->where('taxonomy_exam_id', $exam->id)
            ->where('mock_type', 'full')
            ->where('is_active', true)
            ->latest('id')
            ->get()
            ->first(function (TaxonomyMock $mock) use ($exam) {
                return ! $this->isAiGeneratedMock($mock)
                    && $this->normalizeFullAiBlueprintSubjects($exam, (array) data_get($mock->builder_payload, 'subjects', [])) !== [];
            });
    }

    /**
     * @param  array<int, array<string, mixed>>  $subjects
     * @return array<int, array{subject_id:int, question_count:int, difficulty:array{easy:int,medium:int,hard:int}, masters:array<int, mixed>}>
     */
    protected function normalizeFullAiBlueprintSubjects(TaxonomyExam $exam, array $subjects): array
    {
        $exam->loadMissing('subjects');
        $activeSubjects = $exam->subjects
            ->where('is_active', true)
            ->keyBy(fn (TaxonomySubject $subject) => (int) $subject->id);

        return collect($subjects)
            ->map(fn ($row) => is_array($row) ? $row : [])
            ->map(function (array $row) use ($activeSubjects) {
                $subjectId = (int) ($row['subject_id'] ?? 0);
                $questionCount = (int) ($row['question_count'] ?? 0);

                if ($subjectId <= 0 || $questionCount <= 0 || ! $activeSubjects->has($subjectId)) {
                    return null;
                }

                return [
                    'subject_id' => $subjectId,
                    'question_count' => $questionCount,
                    'difficulty' => $this->normalizeConfiguredDifficultyTargets($row, $questionCount),
                    // Full AI keeps the existing subject-pool random behavior instead of inheriting manual master locks.
                    'masters' => [],
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function normalizeConfiguredDifficultyTargets(array $subjectConfig, int $questionCount): array
    {
        $difficultyTargets = (array) ($subjectConfig['difficulty_targets'] ?? $subjectConfig['difficulty'] ?? []);
        $easy = max(0, (int) ($difficultyTargets['easy'] ?? 0));
        $medium = max(0, (int) ($difficultyTargets['medium'] ?? 0));
        $hard = max(0, (int) ($difficultyTargets['hard'] ?? 0));

        if (($easy + $medium + $hard) !== $questionCount) {
            return $this->difficultySplit($questionCount);
        }

        return [
            'easy' => $easy,
            'medium' => $medium,
            'hard' => $hard,
        ];
    }

    protected function buildSubjectMockInput(TaxonomyExam $exam, TaxonomySubject $subject, int $sequence, array $excludeQuestionIds = []): array
    {
        $baseline = $this->resolveBaselineMockConfig($exam, 'subject');
        $questionCount = self::SUBJECT_AI_QUESTION_COUNT;

        return [
            'taxonomy_exam_id' => $exam->id,
            'name' => sprintf('%s %s AI Subject Mock %02d', $exam->name, $subject->name, $sequence),
            'mock_type' => 'subject',
            'total_questions' => $questionCount,
            'duration_minutes' => self::SUBJECT_AI_DURATION_MINUTES,
            'order_mode' => 'random',
            'mark_per_question' => (float) ($baseline['mark_per_question'] ?? MockExamRules::MARK_PER_QUESTION),
            'negative_mark_enabled' => (bool) ($baseline['negative_mark_enabled'] ?? MockExamRules::NEGATIVE_MARK_ENABLED),
            'negative_mark' => (float) ($baseline['negative_mark'] ?? MockExamRules::NEGATIVE_MARK),
            'unselected_penalty' => (float) ($baseline['unselected_penalty'] ?? MockExamRules::UNSELECTED_PENALTY),
            'comment' => 'AI-generated subject mock using random subject-pool selection.',
            'builder_state' => json_encode([
                'subjects' => [[
                    'subject_id' => $subject->id,
                    'question_count' => $questionCount,
                    'difficulty' => $this->difficultySplit($questionCount),
                    'masters' => [],
                ]],
                'exclude_question_ids' => array_values(array_unique(array_map('intval', $excludeQuestionIds))),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    protected function buildTopicMockInput(
        TaxonomyExam $exam,
        TaxonomySubject $subject,
        TaxonomyMasterTopic $masterTopic,
        int $sequence,
        array $excludeQuestionIds = []
    ): array {
        $baseline = $this->resolveBaselineMockConfig($exam, 'topic');
        $questionCount = self::TOPIC_AI_QUESTION_COUNT;

        return [
            'taxonomy_exam_id' => $exam->id,
            'name' => sprintf('%s %s %s AI Topic Mock %02d', $exam->name, $subject->name, $masterTopic->name, $sequence),
            'mock_type' => 'topic',
            'total_questions' => $questionCount,
            'duration_minutes' => self::TOPIC_AI_DURATION_MINUTES,
            'order_mode' => 'random',
            'mark_per_question' => (float) ($baseline['mark_per_question'] ?? MockExamRules::MARK_PER_QUESTION),
            'negative_mark_enabled' => (bool) ($baseline['negative_mark_enabled'] ?? MockExamRules::NEGATIVE_MARK_ENABLED),
            'negative_mark' => (float) ($baseline['negative_mark'] ?? MockExamRules::NEGATIVE_MARK),
            'unselected_penalty' => (float) ($baseline['unselected_penalty'] ?? MockExamRules::UNSELECTED_PENALTY),
            'comment' => 'AI-generated topic mock using random topic-pool selection.',
            'builder_state' => json_encode([
                'subjects' => [[
                    'subject_id' => $subject->id,
                    'question_count' => $questionCount,
                    'difficulty' => $this->difficultySplit($questionCount),
                    'masters' => [[
                        'master_topic_id' => $masterTopic->id,
                        'question_count' => $questionCount,
                        'categories' => [],
                    ]],
                ]],
                'exclude_question_ids' => array_values(array_unique(array_map('intval', $excludeQuestionIds))),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * @return array<int, int>
     */
    protected function recentAiCooldownQuestionIds(User $user, int $examId): array
    {
        $recentMockIds = $this->userOwnedFullAiMocks($user, $examId)
            ->take(self::AI_MOCK_QUESTION_COOLDOWN_WINDOW)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if (empty($recentMockIds)) {
            return [];
        }

        return \App\Models\TaxonomyMockQuestion::query()
            ->whereIn('taxonomy_mock_id', $recentMockIds)
            ->pluck('taxonomy_question_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    protected function recentScopedCooldownQuestionIds(
        User $user,
        int $examId,
        string $mode,
        int $subjectId,
        ?int $masterTopicId = null
    ): array {
        $eligibleMocks = $this->userOwnedScopedAiMocks($user, $examId, $mode, $subjectId, $masterTopicId)
            ->keyBy('id');

        if ($eligibleMocks->isEmpty()) {
            return [];
        }

        $recentMockIds = TaxonomyMockAttempt::query()
            ->where('user_id', $user->id)
            ->whereIn('taxonomy_mock_id', $eligibleMocks->keys()->all())
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->where('submitted_at', '>=', now()->subDays(self::SCOPED_AI_COOLDOWN_DAYS))
            ->orderByDesc('submitted_at')
            ->pluck('taxonomy_mock_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($recentMockIds === []) {
            return [];
        }

        return \App\Models\TaxonomyMockQuestion::query()
            ->whereIn('taxonomy_mock_id', $recentMockIds)
            ->pluck('taxonomy_question_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    protected function resolveBaselineFullMockConfig(TaxonomyExam $exam): array
    {
        return $this->resolveBaselineMockConfig($exam, 'full');
    }

    protected function resolveBaselineMockConfig(TaxonomyExam $exam, string $mockType): array
    {
        $fullMock = TaxonomyMock::query()
            ->where('taxonomy_exam_id', $exam->id)
            ->where('mock_type', $mockType)
            ->where('is_active', true)
            ->latest('id')
            ->get()
            ->first(fn (TaxonomyMock $mock) => ! $this->isAiGeneratedMock($mock));

        if (! $fullMock) {
            return [
                'duration_minutes' => 105,
                'mark_per_question' => MockExamRules::MARK_PER_QUESTION,
                'negative_mark_enabled' => MockExamRules::NEGATIVE_MARK_ENABLED,
                'negative_mark' => MockExamRules::NEGATIVE_MARK,
                'unselected_penalty' => MockExamRules::UNSELECTED_PENALTY,
            ];
        }

        $meta = $fullMock->meta;

        return [
            'duration_minutes' => (int) ($fullMock->duration_minutes ?: 105),
            'mark_per_question' => (float) ($meta['mark_per_question'] ?? MockExamRules::MARK_PER_QUESTION),
            'negative_mark_enabled' => (bool) ($meta['negative_mark_enabled'] ?? MockExamRules::NEGATIVE_MARK_ENABLED),
            'negative_mark' => (float) ($meta['negative_mark'] ?? MockExamRules::NEGATIVE_MARK),
            'unselected_penalty' => (float) ($meta['unselected_penalty'] ?? MockExamRules::UNSELECTED_PENALTY),
        ];
    }

    protected function difficultySplit(int $questionCount): array
    {
        $easy = (int) round($questionCount * 0.20);
        $medium = (int) round($questionCount * 0.50);
        $hard = max(0, $questionCount - $easy - $medium);

        return [
            'easy' => $easy,
            'medium' => $medium,
            'hard' => $hard,
        ];
    }

    protected function resolveSubjectForExam(TaxonomyExam $exam, int $subjectId): TaxonomySubject
    {
        if ($subjectId <= 0) {
            throw ValidationException::withMessages([
                'subject_id' => 'Select a subject before generating an AI mock.',
            ]);
        }

        $exam->loadMissing(['subjects' => fn ($query) => $query
            ->where('is_active', true)
            ->with(['masterTopics' => fn ($masterQuery) => $masterQuery
                ->where('is_active', true)
                ->with(['categoryTopics' => fn ($categoryQuery) => $categoryQuery
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('name')])
                ->orderBy('sort_order')
                ->orderBy('name')])
            ->orderBy('name')]);

        $subject = $exam->subjects->firstWhere('id', $subjectId);

        if (! $subject) {
            throw ValidationException::withMessages([
                'subject_id' => 'Selected subject does not belong to your active exam.',
            ]);
        }

        return $subject;
    }

    protected function resolveMasterTopicForSubject(TaxonomySubject $subject, int $masterTopicId): TaxonomyMasterTopic
    {
        if ($masterTopicId <= 0) {
            throw ValidationException::withMessages([
                'master_topic_id' => 'Select a topic before generating an AI mock.',
            ]);
        }

        $subject->loadMissing(['masterTopics' => fn ($query) => $query
            ->where('is_active', true)
            ->with(['categoryTopics' => fn ($categoryQuery) => $categoryQuery
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')]);

        $masterTopic = $subject->masterTopics->firstWhere('id', $masterTopicId);

        if (! $masterTopic) {
            throw ValidationException::withMessages([
                'master_topic_id' => 'Selected topic does not belong to the chosen subject.',
            ]);
        }

        return $masterTopic;
    }

    protected function findBlockingScopedAiMock(
        User $user,
        int $examId,
        string $mode,
        int $subjectId,
        ?int $masterTopicId = null
    ): ?TaxonomyMock {
        return $this->userOwnedScopedAiMocks($user, $examId, $mode, $subjectId, $masterTopicId)
            ->first(function (TaxonomyMock $mock) use ($user) {
                $hasSubmittedAttempt = TaxonomyMockAttempt::query()
                    ->where('user_id', $user->id)
                    ->where('taxonomy_mock_id', $mock->id)
                    ->where('status', 'submitted')
                    ->whereNotNull('submitted_at')
                    ->exists();

                $hasActiveAttempt = TaxonomyMockAttempt::query()
                    ->where('user_id', $user->id)
                    ->where('taxonomy_mock_id', $mock->id)
                    ->whereIn('status', ['in_progress', 'paused'])
                    ->exists();

                return ! $hasSubmittedAttempt || $hasActiveAttempt;
            });
    }

    protected function nextScopedAiSequence(
        User $user,
        int $examId,
        string $mode,
        int $subjectId,
        ?int $masterTopicId = null
    ): int {
        return $this->userOwnedScopedAiMocks($user, $examId, $mode, $subjectId, $masterTopicId)->count() + 1;
    }

    protected function userOwnedScopedAiMocks(
        User $user,
        int $examId,
        string $mode,
        int $subjectId,
        ?int $masterTopicId = null
    ): Collection {
        return TaxonomyMock::query()
            ->where('taxonomy_exam_id', $examId)
            ->where('created_by', $user->id)
            ->where('is_active', true)
            ->where('mock_type', $mode)
            ->latest('id')
            ->get()
            ->filter(fn (TaxonomyMock $mock) => $this->isScopedAiMock($mock, $mode, $subjectId, $masterTopicId) && $this->canUserAccessMock($user, $mock))
            ->values();
    }

    protected function isScopedAiMock(
        TaxonomyMock|array $mock,
        string $mode,
        int $subjectId,
        ?int $masterTopicId = null
    ): bool {
        if (! $this->isAiGeneratedMock($mock)) {
            return false;
        }

        $builderPayload = is_array($mock) ? (array) ($mock['builder_payload'] ?? []) : (array) ($mock->builder_payload ?? []);
        $summaryPayload = is_array($mock) ? (array) ($mock['summary_payload'] ?? []) : (array) ($mock->summary_payload ?? []);
        $generationMode = (string) Arr::get($summaryPayload, 'ai_generation_mode', Arr::get($builderPayload, 'ai_generation_mode'));
        $storedSubjectId = (int) Arr::get($summaryPayload, 'ai_subject_id', Arr::get($builderPayload, 'ai_subject_id', 0));
        $storedMasterTopicId = (int) Arr::get($summaryPayload, 'ai_master_topic_id', Arr::get($builderPayload, 'ai_master_topic_id', 0));

        if ($generationMode !== $mode || $storedSubjectId !== $subjectId) {
            return false;
        }

        if ($mode === 'topic') {
            return $storedMasterTopicId === (int) $masterTopicId;
        }

        return true;
    }

    protected function tagScopedAiMock(TaxonomyMock $mock, array $meta): TaxonomyMock
    {
        $builderPayload = (array) ($mock->builder_payload ?? []);
        $summaryPayload = (array) ($mock->summary_payload ?? []);
        $aiMeta = array_merge([
            'is_ai_generated' => true,
            'ai_owner_user_id' => (int) $mock->created_by,
        ], $meta);

        $mock->update([
            'builder_payload' => array_merge($builderPayload, $aiMeta),
            'summary_payload' => array_merge($summaryPayload, $aiMeta),
        ]);

        return $mock->fresh(['exam', 'creator']);
    }
}
