<?php

namespace App\Services;

use App\Models\TaxonomyExam;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomySubject;
use App\Models\User;
use App\Support\Mocks\MockExamRules;
use App\Support\PlanType;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AiMockGenerationService
{
    protected const AI_MOCK_QUESTION_COOLDOWN_WINDOW = 50;

    protected const SUPPORTED_SUBJECT_BLUEPRINT = [
        'haryana-gk' => 25,
        'general-science' => 15,
        'mathematics' => 15,
        'logical-reasoning' => 10,
        'hindi' => 10,
        'english' => 10,
        'general-awareness' => 15,
    ];

    public function __construct(
        protected ExamCatalogBridgeService $examCatalogBridge,
        protected PlanService $planService,
        protected TaxonomyMockBuilderService $mockBuilderService,
    ) {
    }

    public function buildGeneratorCard(User $user, ?TaxonomyExam $selectedExam): ?array
    {
        if (! $selectedExam || ! $this->supportsExam($selectedExam)) {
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
            'description' => 'Create a fresh full-length HSSC CET Group D mock with random subject-pool questions using the live exam blueprint.',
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

    public function generate(User $user): TaxonomyMock
    {
        $planType = $this->planService->syncUserPlan($user);
        if ($planType !== PlanType::PREMIUM) {
            throw ValidationException::withMessages([
                'plan' => 'Premium access is required to generate AI mocks.',
            ]);
        }

        $selectedExam = $this->resolveSelectedExam($user);
        if (! $selectedExam || ! $this->supportsExam($selectedExam)) {
            throw ValidationException::withMessages([
                'exam' => 'AI mock generation is currently available only for the active HSSC CET Group D exam.',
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
            $this->recentAiCooldownQuestionIds($user, $selectedExam->id)
        );
        $mock = $this->mockBuilderService->create($input, $user->id);

        $builderPayload = (array) ($mock->builder_payload ?? []);
        $summaryPayload = (array) ($mock->summary_payload ?? []);
        $aiMeta = [
            'is_ai_generated' => true,
            'ai_owner_user_id' => (int) $user->id,
            'ai_mock_sequence' => $sequence,
            'ai_mock_key' => 'hssc_cet_group_d',
            'ai_generation_mode' => 'random_subject_pool',
        ];

        $mock->update([
            'builder_payload' => array_merge($builderPayload, $aiMeta),
            'summary_payload' => array_merge($summaryPayload, $aiMeta),
        ]);

        return $mock->fresh(['exam', 'creator']);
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

    protected function supportsExam(TaxonomyExam $exam): bool
    {
        $exam->loadMissing('subjects');

        $normalizedExam = Str::lower(trim($exam->name.' '.$exam->slug));
        if (! Str::contains($normalizedExam, ['hssc', 'group d', 'cet'])) {
            return false;
        }

        $subjectSlugs = $exam->subjects
            ->where('is_active', true)
            ->pluck('slug')
            ->map(fn ($slug) => Str::lower(trim((string) $slug)))
            ->values()
            ->all();

        foreach (array_keys(self::SUPPORTED_SUBJECT_BLUEPRINT) as $requiredSlug) {
            if (! in_array($requiredSlug, $subjectSlugs, true)) {
                return false;
            }
        }

        return true;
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
        return $this->userOwnedAiMocks($user, $examId)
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
        return $this->userOwnedAiMocks($user, $examId)->count() + 1;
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

    protected function buildMockInput(TaxonomyExam $exam, int $sequence, array $excludeQuestionIds = []): array
    {
        $exam->loadMissing('subjects');
        $subjectIdsBySlug = $exam->subjects
            ->where('is_active', true)
            ->keyBy(fn (TaxonomySubject $subject) => Str::lower((string) $subject->slug));

        $subjects = [];
        $totalQuestions = 0;

        foreach (self::SUPPORTED_SUBJECT_BLUEPRINT as $slug => $questionCount) {
            /** @var TaxonomySubject|null $subject */
            $subject = $subjectIdsBySlug->get($slug);

            if (! $subject) {
                throw ValidationException::withMessages([
                    'exam' => "Required subject pool is missing for {$slug}.",
                ]);
            }

            $subjects[] = [
                'subject_id' => $subject->id,
                'question_count' => $questionCount,
                'difficulty' => $this->difficultySplit($questionCount),
                'masters' => [],
            ];
            $totalQuestions += $questionCount;
        }

        $baseline = $this->resolveBaselineFullMockConfig($exam);

        return [
            'taxonomy_exam_id' => $exam->id,
            'name' => sprintf('%s AI Mock %02d', $exam->name, $sequence),
            'mock_type' => 'full',
            'total_questions' => $totalQuestions,
            'duration_minutes' => (int) ($baseline['duration_minutes'] ?? 105),
            'order_mode' => 'random',
            'mark_per_question' => (float) ($baseline['mark_per_question'] ?? MockExamRules::MARK_PER_QUESTION),
            'negative_mark_enabled' => (bool) ($baseline['negative_mark_enabled'] ?? MockExamRules::NEGATIVE_MARK_ENABLED),
            'negative_mark' => (float) ($baseline['negative_mark'] ?? MockExamRules::NEGATIVE_MARK),
            'unselected_penalty' => (float) ($baseline['unselected_penalty'] ?? MockExamRules::UNSELECTED_PENALTY),
            'comment' => 'AI-generated full mock using random subject-pool selection.',
            'builder_state' => json_encode([
                'subjects' => $subjects,
                'exclude_question_ids' => array_values(array_unique(array_map('intval', $excludeQuestionIds))),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * @return array<int, int>
     */
    protected function recentAiCooldownQuestionIds(User $user, int $examId): array
    {
        $recentMockIds = $this->userOwnedAiMocks($user, $examId)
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

    protected function resolveBaselineFullMockConfig(TaxonomyExam $exam): array
    {
        $fullMock = TaxonomyMock::query()
            ->where('taxonomy_exam_id', $exam->id)
            ->where('mock_type', 'full')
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
}
