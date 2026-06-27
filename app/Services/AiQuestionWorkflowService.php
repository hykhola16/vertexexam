<?php

namespace App\Services;

use App\Models\AiGeneratedQuestion;
use App\Models\AiQuestionBatch;
use App\Models\AiQuestionJob;
use App\Models\AiQuestionJobCategory;
use App\Models\AiQuestionJobSubject;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomyExam;
use App\Models\TaxonomySubject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AiQuestionWorkflowService
{
    public function __construct(
        protected PlatformSettingsService $platformSettings,
        protected TaxonomyBulkQuestionImportService $bulkQuestionImportService,
        protected AiQuestionGenerationService $generationService,
    ) {
    }

    public function createJob(array $payload, ?int $userId = null): AiQuestionJob
    {
        $exam = TaxonomyExam::query()->findOrFail((int) $payload['taxonomy_exam_id']);
        $subjectPlans = collect((array) ($payload['subject_plans'] ?? []))
            ->map(function (array $row) {
                $hasTarget = filled($row['target_questions'] ?? null);
                $hasRuleText = trim((string) ($row['rule_text'] ?? '')) !== '';
                $row['enabled'] = (bool) ($row['enabled'] ?? false) || $hasTarget || $hasRuleText;

                return $row;
            })
            ->filter(fn (array $row) => (bool) ($row['enabled'] ?? false))
            ->values();

        if ($subjectPlans->isEmpty()) {
            throw ValidationException::withMessages([
                'subject_plans' => 'At least one subject must be enabled for an AI question job.',
            ]);
        }

        $settings = $this->platformSettings->section('ai_questions');

        return DB::transaction(function () use ($payload, $userId, $exam, $subjectPlans, $settings): AiQuestionJob {
            $job = AiQuestionJob::query()->create([
                'job_name' => $payload['job_name'],
                'taxonomy_exam_id' => $exam->id,
                'status' => 'planned',
                'language_mode' => $payload['language_mode'],
                'explanation_mode' => $payload['explanation_mode'],
                'options_count' => (int) $payload['options_count'],
                'batch_size' => (int) $payload['batch_size'],
                'cooldown_seconds' => (int) $payload['cooldown_seconds'],
                'target_total_questions' => 0,
                'created_by' => $userId,
                'meta' => [
                    'active_provider' => $settings['active_provider'] ?? 'gemini',
                    'active_model' => $this->activeModel($settings),
                    'active_endpoint' => $this->activeEndpoint($settings),
                    'prompt_version' => $settings['prompt_version'] ?? 'v1',
                    'ground_search' => (bool) ($payload['ground_search'] ?? true),
                ],
            ]);

            $targetTotalQuestions = 0;
            $estimatedBatchCount = 0;
            $subjectSortOrder = 1;

            foreach ($subjectPlans as $subjectPlan) {
                $subject = $this->resolveSubjectForJob($exam, (int) ($subjectPlan['taxonomy_subject_id'] ?? 0));
                $targetQuestions = (int) ($subjectPlan['target_questions'] ?? 0);
                $categories = $this->subjectCategories($subject);

                if ($targetQuestions <= 0) {
                    throw ValidationException::withMessages([
                        'subject_plans' => 'Every enabled subject needs a positive target question count.',
                    ]);
                }

                if ($categories->isEmpty()) {
                    throw ValidationException::withMessages([
                        'subject_plans' => 'Selected subject "'.$subject->name.'" has no active categories available for AI generation.',
                    ]);
                }

                $jobSubject = AiQuestionJobSubject::query()->create([
                    'ai_question_job_id' => $job->id,
                    'taxonomy_subject_id' => $subject->id,
                    'status' => 'pending',
                    'rule_text' => trim((string) ($subjectPlan['rule_text'] ?? '')),
                    'target_questions' => $targetQuestions,
                    'sort_order' => $subjectSortOrder++,
                ]);

                $categoryAllocations = $this->allocateCategoryTargets($categories, $targetQuestions);
                $categorySortOrder = 1;

                foreach ($categoryAllocations as $allocation) {
                    AiQuestionJobCategory::query()->create([
                        'ai_question_job_subject_id' => $jobSubject->id,
                        'taxonomy_master_topic_id' => $allocation['master_topic_id'],
                        'taxonomy_category_topic_id' => $allocation['category_id'],
                        'status' => $allocation['allocated_questions'] > 0 ? 'pending' : 'skipped',
                        'allocated_questions' => $allocation['allocated_questions'],
                        'category_rule_text' => $this->defaultCategoryRuleText(
                            $allocation['master_topic_name'],
                            $allocation['category_name']
                        ),
                        'sort_order' => $categorySortOrder++,
                    ]);
                }

                $targetTotalQuestions += $targetQuestions;
                $estimatedBatchCount += (int) ceil($targetQuestions / max((int) $payload['batch_size'], 1));
            }

            $meta = $job->meta ?? [];
            $meta['estimated_batch_count'] = $estimatedBatchCount;

            $job->update([
                'target_total_questions' => $targetTotalQuestions,
                'meta' => $meta,
            ]);

            return $this->refreshJob($job)->load([
                'exam',
                'subjects.subject',
                'subjects.categories.categoryTopic',
                'subjects.categories.masterTopic',
            ]);
        });
    }

    public function pauseJob(AiQuestionJob $job): AiQuestionJob
    {
        $job->forceFill([
            'status' => 'paused',
            'paused_at' => now(),
        ])->save();

        return $this->refreshJob($job);
    }

    public function resumeJob(AiQuestionJob $job): AiQuestionJob
    {
        $job->forceFill([
            'status' => 'planned',
            'paused_at' => null,
        ])->save();

        return $this->refreshJob($job);
    }

    public function updateCategoryRule(AiQuestionJob $job, AiQuestionJobCategory $category, string $ruleText): AiQuestionJobCategory
    {
        $this->ensureCategoryBelongsToJob($job, $category);

        $category->update([
            'category_rule_text' => trim($ruleText),
        ]);

        return $category->fresh(['jobSubject.subject', 'categoryTopic', 'masterTopic']);
    }

    public function storeManualBatch(
        AiQuestionJob $job,
        AiQuestionJobCategory $category,
        string $jsonPayload
    ): AiQuestionBatch {
        $this->ensureCategoryBelongsToJob($job, $category);
        $job->loadMissing('exam');
        $category->loadMissing('jobSubject.subject', 'masterTopic', 'categoryTopic');

        $questionRows = $this->decodeManualQuestionPayload($jsonPayload);
        $remaining = $this->remainingGenerationCount($category);

        if ($remaining <= 0) {
            throw ValidationException::withMessages([
                'json_payload' => 'This category already reached its allocated question target.',
            ]);
        }

        if (count($questionRows) > $remaining) {
            throw ValidationException::withMessages([
                'json_payload' => 'Manual batch is larger than the remaining category target. Remaining: '.$remaining.'.',
            ]);
        }

        return DB::transaction(function () use ($job, $category, $questionRows): AiQuestionBatch {
            $batch = AiQuestionBatch::query()->create([
                'ai_question_job_id' => $job->id,
                'ai_question_job_subject_id' => $category->ai_question_job_subject_id,
                'ai_question_job_category_id' => $category->id,
                'taxonomy_subject_id' => $category->jobSubject->taxonomy_subject_id,
                'taxonomy_master_topic_id' => $category->taxonomy_master_topic_id,
                'taxonomy_category_topic_id' => $category->taxonomy_category_topic_id,
                'batch_number' => $this->nextBatchNumber($job, $category),
                'requested_question_count' => count($questionRows),
                'status' => 'manual_imported',
                'prompt_version' => (string) data_get($job->meta, 'prompt_version', 'manual'),
                'rule_snapshot' => $this->ruleSnapshot($job, $category),
                'request_payload' => ['source' => 'manual_json'],
                'response_payload' => ['questions' => $questionRows],
                'api_provider' => 'manual',
                'api_model' => 'manual-json',
                'started_at' => now(),
                'completed_at' => now(),
                'cooldown_until' => now()->addSeconds(max($job->cooldown_seconds, 0)),
            ]);

            $summary = $this->persistGeneratedQuestions($job, $category, $batch, $questionRows);

            $batch->update([
                'generated_question_count' => $summary['generated'],
                'flagged_question_count' => $summary['flagged'],
                'validation_summary' => [
                    'generated' => $summary['generated'],
                    'flagged' => $summary['flagged'],
                ],
            ]);

            $this->refreshJob($job);

            return $batch->fresh(['questions']);
        });
    }

    public function runNextBatch(AiQuestionJob $job): AiQuestionBatch
    {
        $job = $job->fresh(['exam', 'subjects.subject', 'subjects.categories.categoryTopic', 'subjects.categories.masterTopic']);

        if ($this->isGenerationPaused($job)) {
            throw ValidationException::withMessages([
                'job' => 'This AI Questions job is paused. Resume it before generating the next batch.',
            ]);
        }

        $category = $this->nextCategoryForGeneration($job);

        if (! $category) {
            throw ValidationException::withMessages([
                'job' => 'No pending AI Questions category is left for generation in this job.',
            ]);
        }

        $latestCooldown = $job->batches()
            ->whereNotNull('cooldown_until')
            ->latest('id')
            ->first();

        if ($latestCooldown && $latestCooldown->cooldown_until?->isFuture()) {
            throw ValidationException::withMessages([
                'job' => 'Cooldown is still active until '.$latestCooldown->cooldown_until?->format('d M Y h:i A').'.',
            ]);
        }

        $requestedQuestionCount = min(max($job->batch_size, 1), $this->remainingGenerationCount($category));
        if ($requestedQuestionCount <= 0) {
            throw ValidationException::withMessages([
                'job' => 'Selected category has no generation target remaining.',
            ]);
        }

        $category->loadMissing('jobSubject.subject', 'masterTopic', 'categoryTopic');
        $retryBatch = $this->retryableBatchForCategory($job, $category);

        return DB::transaction(function () use ($job, $category, $requestedQuestionCount, $retryBatch): AiQuestionBatch {
            $jobSubject = $category->jobSubject;

            $job->update([
                'status' => 'running',
                'current_subject_id' => $jobSubject->taxonomy_subject_id,
                'current_master_topic_id' => $category->taxonomy_master_topic_id,
                'current_category_topic_id' => $category->taxonomy_category_topic_id,
                'started_at' => $job->started_at ?: now(),
                'paused_at' => null,
            ]);

            $category->update([
                'status' => 'running',
                'started_at' => $category->started_at ?: now(),
            ]);

            $jobSubject->update([
                'status' => 'running',
                'started_at' => $jobSubject->started_at ?: now(),
            ]);

            $batch = $retryBatch ?: AiQuestionBatch::query()->create([
                'ai_question_job_id' => $job->id,
                'ai_question_job_subject_id' => $jobSubject->id,
                'ai_question_job_category_id' => $category->id,
                'taxonomy_subject_id' => $jobSubject->taxonomy_subject_id,
                'taxonomy_master_topic_id' => $category->taxonomy_master_topic_id,
                'taxonomy_category_topic_id' => $category->taxonomy_category_topic_id,
                'batch_number' => $this->nextBatchNumber($job, $category),
                'requested_question_count' => $requestedQuestionCount,
                'status' => 'running',
                'prompt_version' => (string) data_get($job->meta, 'prompt_version', 'v1'),
                'rule_snapshot' => $this->ruleSnapshot($job, $category),
                'started_at' => now(),
            ]);

            if ($retryBatch) {
                $batch->update([
                    'status' => 'running',
                    'error_message' => null,
                    'completed_at' => null,
                    'started_at' => now(),
                    'rule_snapshot' => $this->ruleSnapshot($job, $category),
                    'request_payload' => null,
                    'response_payload' => null,
                    'validation_summary' => null,
                ]);
            }

            try {
                $generation = $this->generationService->generateBatch($job, $jobSubject, $category, $requestedQuestionCount);
                $summary = $this->persistGeneratedQuestions($job, $category, $batch, $generation['questions']);

                $batch->update([
                    'generated_question_count' => $summary['generated'],
                    'approved_question_count' => 0,
                    'flagged_question_count' => $summary['flagged'],
                    'status' => 'completed',
                    'request_prompt' => $generation['prompt'],
                    'request_payload' => $generation['request_payload'],
                    'response_payload' => $generation['response_payload'],
                    'validation_summary' => [
                        'generated' => $summary['generated'],
                        'flagged' => $summary['flagged'],
                        'requested' => $requestedQuestionCount,
                        'verification' => $generation['verification_summary'] ?? null,
                    ],
                    'api_provider' => $generation['provider'],
                    'api_model' => $generation['model'],
                    'input_tokens' => $generation['input_tokens'],
                    'output_tokens' => $generation['output_tokens'],
                    'estimated_cost_usd' => $generation['estimated_cost_usd'],
                    'completed_at' => now(),
                    'cooldown_until' => now()->addSeconds(max($job->cooldown_seconds, 0)),
                ]);
            } catch (\Throwable $throwable) {
                $batch->update([
                    'status' => 'failed',
                    'error_message' => $throwable->getMessage(),
                    'completed_at' => now(),
                ]);

                $this->refreshJob($job);

                throw $throwable;
            }

            $this->refreshJob($job);

            return $batch->fresh(['questions']);
        });
    }

    public function updateQuestion(AiQuestionJob $job, AiGeneratedQuestion $question, array $payload, ?int $userId = null): AiGeneratedQuestion
    {
        $this->ensureQuestionBelongsToJob($job, $question);

        $normalized = $this->sanitizeQuestionRowForLanguageMode($job, $payload);
        $flags = $this->questionValidationFlags($job, $normalized);
        $status = $flags === []
            ? ($question->status === 'imported' ? 'imported' : 'generated')
            : 'flagged';

        $question->update([
            ...$normalized,
            'status' => $status,
            'validation_flags' => $flags,
            'review_notes' => trim((string) ($payload['review_notes'] ?? $question->review_notes ?? '')) ?: null,
            'edited_by' => $userId,
            'approved_by' => $status === 'imported' ? $question->approved_by : null,
            'approved_at' => $status === 'imported' ? $question->approved_at : null,
        ]);

        $this->refreshJob($job);

        return $question->fresh(['categoryTopic', 'masterTopic', 'subject']);
    }

    public function approveQuestion(AiQuestionJob $job, AiGeneratedQuestion $question, ?int $userId = null, ?string $reviewNotes = null): AiGeneratedQuestion
    {
        $this->ensureQuestionBelongsToJob($job, $question);

        if (($question->validation_flags ?? []) !== []) {
            throw ValidationException::withMessages([
                'question' => 'Fix all validation flags before approving this AI-generated question.',
            ]);
        }

        $question->update([
            'status' => 'approved',
            'approved_by' => $userId,
            'approved_at' => now(),
            'review_notes' => trim((string) ($reviewNotes ?? $question->review_notes ?? '')) ?: null,
        ]);

        $this->refreshJob($job);

        return $question->fresh();
    }

    public function flagQuestion(AiQuestionJob $job, AiGeneratedQuestion $question, ?string $reviewNotes = null): AiGeneratedQuestion
    {
        $this->ensureQuestionBelongsToJob($job, $question);

        $flags = collect((array) ($question->validation_flags ?? []))
            ->push('Manually flagged by admin review.')
            ->unique()
            ->values()
            ->all();

        $question->update([
            'status' => 'flagged',
            'validation_flags' => $flags,
            'review_notes' => trim((string) ($reviewNotes ?? '')) ?: $question->review_notes,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        $this->refreshJob($job);

        return $question->fresh();
    }

    public function approveReadyCategory(AiQuestionJob $job, AiQuestionJobCategory $category, ?int $userId = null): int
    {
        $this->ensureCategoryBelongsToJob($job, $category);

        $count = 0;
        $questions = $category->questions()
            ->whereIn('status', ['generated', 'flagged'])
            ->get();

        foreach ($questions as $question) {
            if (($question->validation_flags ?? []) !== []) {
                continue;
            }

            $question->update([
                'status' => 'approved',
                'approved_by' => $userId,
                'approved_at' => now(),
            ]);
            $count++;
        }

        $this->refreshJob($job);

        return $count;
    }

    /**
     * @return array{imported:int, skipped:int, errors:int, messages:array<int, string>}
     */
    public function importApprovedQuestions(AiQuestionJob $job): array
    {
        $approvedQuestions = AiGeneratedQuestion::query()
            ->with(['exam', 'subject', 'masterTopic', 'categoryTopic'])
            ->where('ai_question_job_id', $job->id)
            ->where('status', 'approved')
            ->whereNull('imported_to_bank_at')
            ->orderBy('id')
            ->get();

        if ($approvedQuestions->isEmpty()) {
            throw ValidationException::withMessages([
                'job' => 'No approved AI-generated questions are waiting to be imported into the question bank.',
            ]);
        }

        $summary = [
            'imported' => 0,
            'skipped' => 0,
            'errors' => 0,
            'messages' => [],
        ];

        foreach ($approvedQuestions as $question) {
            try {
                $preview = $this->bulkQuestionImportService->previewRows([
                    $this->questionToImportRow($question),
                ]);

                $rowStatus = data_get($preview, 'rows.0.status');
                if ($rowStatus !== 'ready') {
                    $summary['skipped']++;
                    $summary['messages'][] = 'Skipped AI question #'.$question->id.' because preview status was '.$rowStatus.'.';

                    continue;
                }

                $result = $this->bulkQuestionImportService->commitPreview($preview);
                $importedQuestionId = data_get($result, 'question_ids.0');

                if ((int) ($result['imported'] ?? 0) > 0 && $importedQuestionId) {
                    $question->update([
                        'status' => 'imported',
                        'imported_to_bank_at' => now(),
                        'bank_question_id' => $importedQuestionId,
                    ]);

                    $summary['imported']++;
                } else {
                    $summary['skipped']++;
                    $summary['messages'][] = 'No bank question was created for AI question #'.$question->id.'.';
                }
            } catch (ValidationException $exception) {
                $summary['errors']++;
                $summary['messages'][] = 'AI question #'.$question->id.': '.collect($exception->errors())->flatten()->implode(' ');
            } catch (\Throwable $throwable) {
                $summary['errors']++;
                $summary['messages'][] = 'AI question #'.$question->id.': '.$throwable->getMessage();
            }
        }

        $this->refreshJob($job);

        return $summary;
    }

    public function refreshJob(AiQuestionJob $job): AiQuestionJob
    {
        $job = $job->fresh([
            'subjects.categories.questions',
            'batches',
        ]) ?? $job;

        if ($this->isGenerationPaused($job)) {
            $jobQuestions = AiGeneratedQuestion::query()->where('ai_question_job_id', $job->id);
            $generatedTotal = (int) $jobQuestions->count();
            $approvedTotal = (int) (clone $jobQuestions)->whereIn('status', ['approved', 'imported'])->count();
            $flaggedTotal = (int) (clone $jobQuestions)->where('status', 'flagged')->count();
            $importedTotal = (int) (clone $jobQuestions)->where('status', 'imported')->count();

            $job->update([
                'status' => 'paused',
                'generated_total_questions' => $generatedTotal,
                'approved_total_questions' => $approvedTotal,
                'flagged_total_questions' => $flaggedTotal,
                'imported_total_questions' => $importedTotal,
                'actual_cost_usd' => (float) AiQuestionBatch::query()
                    ->where('ai_question_job_id', $job->id)
                    ->sum('estimated_cost_usd'),
                'completed_at' => null,
            ]);

            return $job->fresh([
                'exam',
                'subjects.subject',
                'subjects.categories.categoryTopic',
                'subjects.categories.masterTopic',
                'batches',
            ]) ?? $job;
        }

        foreach ($job->subjects as $jobSubject) {
            $this->refreshJobSubject($jobSubject);
        }

        $job = $job->fresh(['subjects.categories.questions', 'batches']) ?? $job;

        $jobQuestions = AiGeneratedQuestion::query()->where('ai_question_job_id', $job->id);
        $generatedTotal = (int) $jobQuestions->count();
        $approvedTotal = (int) (clone $jobQuestions)->whereIn('status', ['approved', 'imported'])->count();
        $flaggedTotal = (int) (clone $jobQuestions)->where('status', 'flagged')->count();
        $importedTotal = (int) (clone $jobQuestions)->where('status', 'imported')->count();
        $runningBatchExists = AiQuestionBatch::query()
            ->where('ai_question_job_id', $job->id)
            ->where('status', 'running')
            ->exists();

        $status = 'planned';
        if ($runningBatchExists) {
            $status = 'running';
        } elseif ($importedTotal >= max($job->target_total_questions, 1) && $job->target_total_questions > 0) {
            $status = 'imported';
        } elseif ($approvedTotal >= max($job->target_total_questions, 1) && $job->target_total_questions > 0) {
            $status = 'ready_for_import';
        } elseif ($flaggedTotal > 0) {
            $status = 'review_needed';
        } elseif ($generatedTotal > 0) {
            $status = 'generated';
        }

        $job->update([
            'status' => $status,
            'generated_total_questions' => $generatedTotal,
            'approved_total_questions' => $approvedTotal,
            'flagged_total_questions' => $flaggedTotal,
            'imported_total_questions' => $importedTotal,
            'actual_cost_usd' => (float) AiQuestionBatch::query()
                ->where('ai_question_job_id', $job->id)
                ->sum('estimated_cost_usd'),
            'completed_at' => $importedTotal >= max($job->target_total_questions, 1) && $job->target_total_questions > 0
                ? ($job->completed_at ?: now())
                : null,
        ]);

        return $job->fresh([
            'exam',
            'subjects.subject',
            'subjects.categories.categoryTopic',
            'subjects.categories.masterTopic',
            'batches',
        ]) ?? $job;
    }

    public function hasPendingGeneration(AiQuestionJob $job): bool
    {
        if ($this->isGenerationPaused($job)) {
            return false;
        }

        $job = $job->fresh(['exam', 'subjects.subject', 'subjects.categories.categoryTopic', 'subjects.categories.masterTopic']) ?? $job;

        return $this->nextCategoryForGeneration($job) !== null;
    }

    public function nextGenerationDelaySeconds(AiQuestionJob $job): int
    {
        $latestCooldown = AiQuestionBatch::query()
            ->where('ai_question_job_id', $job->id)
            ->latest('id')
            ->first();

        if (! $latestCooldown?->cooldown_until?->isFuture()) {
            return 0;
        }

        return max(now()->diffInSeconds($latestCooldown->cooldown_until, false), 0);
    }

    protected function refreshJobSubject(AiQuestionJobSubject $jobSubject): void
    {
        $categories = $jobSubject->categories()->with('questions')->get();

        foreach ($categories as $category) {
            $this->refreshJobCategory($category);
        }

        $jobSubject = $jobSubject->fresh(['categories']) ?? $jobSubject;
        $generated = (int) AiGeneratedQuestion::query()
            ->where('ai_question_job_subject_id', $jobSubject->id)
            ->count();
        $approved = (int) AiGeneratedQuestion::query()
            ->where('ai_question_job_subject_id', $jobSubject->id)
            ->whereIn('status', ['approved', 'imported'])
            ->count();
        $flagged = (int) AiGeneratedQuestion::query()
            ->where('ai_question_job_subject_id', $jobSubject->id)
            ->where('status', 'flagged')
            ->count();
        $imported = (int) AiGeneratedQuestion::query()
            ->where('ai_question_job_subject_id', $jobSubject->id)
            ->where('status', 'imported')
            ->count();

        $status = 'pending';
        if ($jobSubject->categories->contains(fn (AiQuestionJobCategory $category) => $category->status === 'running')) {
            $status = 'running';
        } elseif ($imported >= max((int) $jobSubject->target_questions, 1) && $jobSubject->target_questions > 0) {
            $status = 'imported';
        } elseif ($approved >= max((int) $jobSubject->target_questions, 1) && $jobSubject->target_questions > 0) {
            $status = 'ready_for_import';
        } elseif ($flagged > 0) {
            $status = 'review_needed';
        } elseif ($generated > 0) {
            $status = 'generated';
        }

        $jobSubject->update([
            'status' => $status,
            'generated_questions' => $generated,
            'approved_questions' => $approved,
            'flagged_questions' => $flagged,
            'imported_questions' => $imported,
            'completed_at' => $imported >= max((int) $jobSubject->target_questions, 1) && $jobSubject->target_questions > 0
                ? ($jobSubject->completed_at ?: now())
                : null,
        ]);
    }

    protected function refreshJobCategory(AiQuestionJobCategory $category): void
    {
        $generated = (int) AiGeneratedQuestion::query()
            ->where('ai_question_job_category_id', $category->id)
            ->count();
        $approved = (int) AiGeneratedQuestion::query()
            ->where('ai_question_job_category_id', $category->id)
            ->whereIn('status', ['approved', 'imported'])
            ->count();
        $flagged = (int) AiGeneratedQuestion::query()
            ->where('ai_question_job_category_id', $category->id)
            ->where('status', 'flagged')
            ->count();
        $imported = (int) AiGeneratedQuestion::query()
            ->where('ai_question_job_category_id', $category->id)
            ->where('status', 'imported')
            ->count();
        $running = AiQuestionBatch::query()
            ->where('ai_question_job_category_id', $category->id)
            ->where('status', 'running')
            ->exists();

        $status = 'pending';
        if ((int) $category->allocated_questions === 0) {
            $status = 'skipped';
        } elseif ($running) {
            $status = 'running';
        } elseif ($imported >= max((int) $category->allocated_questions, 1)) {
            $status = 'imported';
        } elseif ($approved >= max((int) $category->allocated_questions, 1)) {
            $status = 'ready_for_import';
        } elseif ($flagged > 0) {
            $status = 'review_needed';
        } elseif ($generated > 0) {
            $status = 'generated';
        }

        $category->update([
            'status' => $status,
            'generated_questions' => $generated,
            'approved_questions' => $approved,
            'flagged_questions' => $flagged,
            'imported_questions' => $imported,
            'completed_at' => $imported >= max((int) $category->allocated_questions, 1) && $category->allocated_questions > 0
                ? ($category->completed_at ?: now())
                : null,
        ]);
    }

    protected function resolveSubjectForJob(TaxonomyExam $exam, int $subjectId): TaxonomySubject
    {
        $subject = TaxonomySubject::query()->findOrFail($subjectId);

        if ((int) $subject->taxonomy_exam_id !== (int) $exam->id) {
            throw ValidationException::withMessages([
                'subject_plans' => 'Selected subject does not belong to the chosen exam.',
            ]);
        }

        return $subject;
    }

    /**
     * @return Collection<int, array{category_id:int, category_name:string, master_topic_id:int, master_topic_name:string, allocated_questions:int}>
     */
    protected function allocateCategoryTargets(Collection $categories, int $targetQuestions): Collection
    {
        $categories = $categories->values();
        $count = $categories->count();
        $base = $count > 0 ? intdiv($targetQuestions, $count) : 0;
        $remainder = $count > 0 ? $targetQuestions % $count : 0;

        return $categories->map(function ($category, int $index) use ($base, $remainder) {
            return [
                'category_id' => $category->id,
                'category_name' => (string) $category->name,
                'master_topic_id' => (int) $category->masterTopic->id,
                'master_topic_name' => (string) $category->masterTopic->name,
                'allocated_questions' => $base + ($index < $remainder ? 1 : 0),
            ];
        });
    }

    /**
     * @return Collection<int, \App\Models\TaxonomyCategoryTopic>
     */
    protected function subjectCategories(TaxonomySubject $subject): Collection
    {
        return $subject->load([
            'masterTopics' => fn ($query) => $query
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->with([
                    'categoryTopics' => fn ($categoryQuery) => $categoryQuery
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->orderBy('name'),
                ]),
        ])->masterTopics
            ->flatMap(fn ($masterTopic) => $masterTopic->categoryTopics)
            ->values();
    }

    protected function defaultCategoryRuleText(string $masterTopicName, string $categoryName): string
    {
        return trim(
            'Stay inside master topic "'.$masterTopicName.'" and category "'.$categoryName.'". '.
            'Generate clean exam-style questions only for this category scope.'
        );
    }

    protected function activeModel(array $settings): string
    {
        return (string) (($settings['active_provider'] ?? 'gemini') === 'openai'
            ? ($settings['openai_model'] ?? 'gpt-4.1-mini')
            : ($settings['gemini_model'] ?? 'gemini-2.5-flash-lite'));
    }

    protected function activeEndpoint(array $settings): string
    {
        return (string) (($settings['active_provider'] ?? 'gemini') === 'openai'
            ? ($settings['openai_endpoint'] ?? '')
            : ($settings['gemini_endpoint'] ?? ''));
    }

    protected function ensureCategoryBelongsToJob(AiQuestionJob $job, AiQuestionJobCategory $category): void
    {
        $category->loadMissing('jobSubject');

        if ((int) ($category->jobSubject?->ai_question_job_id ?? 0) !== (int) $job->id) {
            throw ValidationException::withMessages([
                'job' => 'Selected AI Questions category does not belong to this job.',
            ]);
        }
    }

    protected function ensureQuestionBelongsToJob(AiQuestionJob $job, AiGeneratedQuestion $question): void
    {
        if ((int) $question->ai_question_job_id !== (int) $job->id) {
            throw ValidationException::withMessages([
                'job' => 'Selected AI-generated question does not belong to this job.',
            ]);
        }
    }

    protected function remainingGenerationCount(AiQuestionJobCategory $category): int
    {
        return max((int) $category->allocated_questions - (int) $category->generated_questions, 0);
    }

    protected function retryableBatchForCategory(AiQuestionJob $job, AiQuestionJobCategory $category): ?AiQuestionBatch
    {
        return AiQuestionBatch::query()
            ->where('ai_question_job_id', $job->id)
            ->where('ai_question_job_category_id', $category->id)
            ->where('status', 'failed')
            ->latest('id')
            ->first();
    }

    protected function nextBatchNumber(AiQuestionJob $job, AiQuestionJobCategory $category): int
    {
        return (int) AiQuestionBatch::query()
            ->where('ai_question_job_id', $job->id)
            ->where('ai_question_job_category_id', $category->id)
            ->max('batch_number') + 1;
    }

    protected function nextCategoryForGeneration(AiQuestionJob $job): ?AiQuestionJobCategory
    {
        if ($this->isGenerationPaused($job)) {
            return null;
        }

        return AiQuestionJobCategory::query()
            ->select('ai_question_job_categories.*')
            ->join('ai_question_job_subjects', 'ai_question_job_subjects.id', '=', 'ai_question_job_categories.ai_question_job_subject_id')
            ->where('ai_question_job_subjects.ai_question_job_id', $job->id)
            ->whereColumn('ai_question_job_categories.generated_questions', '<', 'ai_question_job_categories.allocated_questions')
            ->orderBy('ai_question_job_subjects.sort_order')
            ->orderBy('ai_question_job_categories.sort_order')
            ->with(['jobSubject.subject', 'masterTopic', 'categoryTopic'])
            ->first();
    }

    public function isGenerationPaused(AiQuestionJob $job): bool
    {
        return $job->status === 'paused' || filled($job->paused_at);
    }

    /**
     * @param  array<int, array<string, mixed>>  $questionRows
     * @return array{generated:int, flagged:int}
     */
    protected function persistGeneratedQuestions(
        AiQuestionJob $job,
        AiQuestionJobCategory $category,
        AiQuestionBatch $batch,
        array $questionRows
    ): array {
        $generated = 0;
        $flagged = 0;
        $jobSubject = $category->jobSubject;
        $exam = $job->exam ?? $job->loadMissing('exam')->exam;
        $existingBankQuestions = TaxonomyQuestion::query()
            ->where('taxonomy_category_topic_id', $category->taxonomy_category_topic_id)
            ->get(['question_text', 'payload']);
        $seenRows = [];

        foreach (array_values($questionRows) as $index => $row) {
            $rowFlags = array_values(array_unique(array_filter((array) ($row['validation_flags'] ?? []))));
            $normalized = $this->sanitizeQuestionRowForLanguageMode($job, $row);
            $rowFlags = array_merge(
                $rowFlags,
                $this->questionDuplicateFlags($normalized, $seenRows, $existingBankQuestions)
            );
            $flags = array_values(array_unique(array_filter(array_merge(
                $rowFlags,
                $this->questionValidationFlags($job, $normalized)
            ))));
            $status = $flags === [] ? 'generated' : 'flagged';

            AiGeneratedQuestion::query()->create([
                'ai_question_job_id' => $job->id,
                'ai_question_batch_id' => $batch->id,
                'ai_question_job_subject_id' => $jobSubject->id,
                'ai_question_job_category_id' => $category->id,
                'taxonomy_exam_id' => $exam?->id,
                'taxonomy_subject_id' => $jobSubject->taxonomy_subject_id,
                'taxonomy_master_topic_id' => $category->taxonomy_master_topic_id,
                'taxonomy_category_topic_id' => $category->taxonomy_category_topic_id,
                'status' => $status,
                'row_number' => $index + 1,
                'question_uid' => $normalized['question_uid'],
                'question_text_en' => $normalized['question_text_en'],
                'question_text_hi' => $normalized['question_text_hi'],
                'option_a_en' => $normalized['option_a_en'],
                'option_b_en' => $normalized['option_b_en'],
                'option_c_en' => $normalized['option_c_en'],
                'option_d_en' => $normalized['option_d_en'],
                'option_a_hi' => $normalized['option_a_hi'],
                'option_b_hi' => $normalized['option_b_hi'],
                'option_c_hi' => $normalized['option_c_hi'],
                'option_d_hi' => $normalized['option_d_hi'],
                'correct_option' => $normalized['correct_option'],
                'explanation_en' => $normalized['explanation_en'],
                'explanation_hi' => $normalized['explanation_hi'],
                'difficulty' => $normalized['difficulty'],
                'source_name' => $normalized['source_name'],
                'tag' => $normalized['tag'],
                'is_active' => true,
                'validation_flags' => $flags,
                'raw_payload' => $row,
            ]);

            $generated++;
            if ($status === 'flagged') {
                $flagged++;
            }

            $seenRows[] = $normalized;
        }

        return [
            'generated' => $generated,
            'flagged' => $flagged,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function normalizeQuestionRow(array $row): array
    {
        return [
            'question_uid' => trim((string) ($row['question_uid'] ?? '')),
            'question_text_en' => trim((string) ($row['question_text_en'] ?? '')),
            'question_text_hi' => trim((string) ($row['question_text_hi'] ?? '')),
            'option_a_en' => trim((string) ($row['option_a_en'] ?? '')),
            'option_b_en' => trim((string) ($row['option_b_en'] ?? '')),
            'option_c_en' => trim((string) ($row['option_c_en'] ?? '')),
            'option_d_en' => trim((string) ($row['option_d_en'] ?? '')),
            'option_a_hi' => trim((string) ($row['option_a_hi'] ?? '')),
            'option_b_hi' => trim((string) ($row['option_b_hi'] ?? '')),
            'option_c_hi' => trim((string) ($row['option_c_hi'] ?? '')),
            'option_d_hi' => trim((string) ($row['option_d_hi'] ?? '')),
            'correct_option' => Str::upper(trim((string) ($row['correct_option'] ?? ''))),
            'explanation_en' => trim((string) ($row['explanation_en'] ?? '')),
            'explanation_hi' => trim((string) ($row['explanation_hi'] ?? '')),
            'difficulty' => Str::lower(trim((string) ($row['difficulty'] ?? 'easy'))),
            'source_name' => trim((string) ($row['source_name'] ?? $row['source'] ?? 'AI Generated')) ?: 'AI Generated',
            'tag' => trim((string) ($row['tag'] ?? '')),
        ];
    }

    /**
     * Keep AI-generated rows strict to the selected language mode.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function sanitizeQuestionRowForLanguageMode(AiQuestionJob $job, array $row): array
    {
        $normalized = $this->normalizeQuestionRow($row);

        if ($job->language_mode === 'english') {
            foreach ([
                'question_text_hi',
                'option_a_hi',
                'option_b_hi',
                'option_c_hi',
                'option_d_hi',
                'explanation_hi',
            ] as $field) {
                $normalized[$field] = '';
            }
        } elseif ($job->language_mode === 'hindi') {
            foreach ([
                'question_text_en',
                'option_a_en',
                'option_b_en',
                'option_c_en',
                'option_d_en',
                'explanation_en',
            ] as $field) {
                $normalized[$field] = '';
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<int, string>
     */
    protected function questionValidationFlags(AiQuestionJob $job, array $row): array
    {
        $flags = [];

        if ($job->language_mode === 'bilingual') {
            foreach ([
                'question_text_en',
                'question_text_hi',
                'option_a_en',
                'option_b_en',
                'option_c_en',
                'option_d_en',
                'option_a_hi',
                'option_b_hi',
                'option_c_hi',
                'option_d_hi',
            ] as $field) {
                if (blank($row[$field] ?? null)) {
                    $flags[] = $field.' is required for bilingual mode.';
                }
            }
        } elseif ($job->language_mode === 'english') {
            foreach (['question_text_en', 'option_a_en', 'option_b_en', 'option_c_en', 'option_d_en'] as $field) {
                if (blank($row[$field] ?? null)) {
                    $flags[] = $field.' is required for English mode.';
                }
            }
            foreach (['question_text_hi', 'option_a_hi', 'option_b_hi', 'option_c_hi', 'option_d_hi', 'explanation_hi'] as $field) {
                if (filled($row[$field] ?? null)) {
                    $flags[] = $field.' must be blank for English mode.';
                }
            }
        } elseif ($job->language_mode === 'hindi') {
            foreach (['question_text_hi', 'option_a_hi', 'option_b_hi', 'option_c_hi', 'option_d_hi'] as $field) {
                if (blank($row[$field] ?? null)) {
                    $flags[] = $field.' is required for Hindi mode.';
                }
            }
            foreach (['question_text_en', 'option_a_en', 'option_b_en', 'option_c_en', 'option_d_en', 'explanation_en'] as $field) {
                if (filled($row[$field] ?? null)) {
                    $flags[] = $field.' must be blank for Hindi mode.';
                }
            }
        }

        if ($job->explanation_mode === 'required') {
            if ($job->language_mode === 'bilingual') {
                if (blank($row['explanation_en'] ?? null) || blank($row['explanation_hi'] ?? null)) {
                    $flags[] = 'Both English and Hindi explanations are required.';
                }
            } elseif ($job->language_mode === 'english') {
                if (blank($row['explanation_en'] ?? null)) {
                    $flags[] = 'explanation_en is required for English mode when explanation is required.';
                }
            } elseif ($job->language_mode === 'hindi') {
                if (blank($row['explanation_hi'] ?? null)) {
                    $flags[] = 'explanation_hi is required for Hindi mode when explanation is required.';
                }
            }
        }

        if (! in_array(($row['correct_option'] ?? ''), ['A', 'B', 'C', 'D'], true)) {
            $flags[] = 'correct_option must be A, B, C, or D.';
        }

        if (! in_array(($row['difficulty'] ?? ''), ['easy', 'medium', 'hard'], true)) {
            $flags[] = 'difficulty must be easy, medium, or hard.';
        }

        $englishOptions = collect([
            $row['option_a_en'] ?? null,
            $row['option_b_en'] ?? null,
            $row['option_c_en'] ?? null,
            $row['option_d_en'] ?? null,
        ])->filter(fn ($value) => filled($value))->map(fn ($value) => Str::lower(trim((string) $value)));

        if ($englishOptions->count() !== $englishOptions->unique()->count()) {
            $flags[] = 'English options contain duplicate values.';
        }

        return array_values(array_unique($flags));
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @param  array<int, array<string, mixed>>  $seenRows
     * @param  \Illuminate\Support\Collection<int, \App\Models\TaxonomyQuestion>  $existingBankQuestions
     * @return array<int, string>
     */
    protected function questionDuplicateFlags(array $candidate, array $seenRows, Collection $existingBankQuestions): array
    {
        $flags = [];
        $candidateFingerprint = $this->questionDedupeFingerprint($candidate);

        foreach ($seenRows as $seenRow) {
            if ($candidateFingerprint !== '' && $candidateFingerprint === $this->questionDedupeFingerprint($seenRow)) {
                $flags[] = 'Duplicate question detected inside the same AI batch.';

                break;
            }

            if ($this->isNearDuplicateQuestion($candidate, $seenRow)) {
                $flags[] = 'Near-duplicate question detected inside the same AI batch.';

                break;
            }
        }

        foreach ($existingBankQuestions as $existingQuestion) {
            $existingRow = $this->bankQuestionToComparisonRow($existingQuestion);

            if ($candidateFingerprint !== '' && $candidateFingerprint === $this->questionDedupeFingerprint($existingRow)) {
                $flags[] = 'Question already exists in the question bank.';

                break;
            }

            if ($this->isNearDuplicateQuestion($candidate, $existingRow)) {
                $flags[] = 'Near-duplicate question already exists in the question bank.';

                break;
            }
        }

        return array_values(array_unique($flags));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function questionDedupeFingerprint(array $row): string
    {
        $stem = $this->normalizedDedupeText($this->primaryQuestionText($row));
        $options = collect([
            $row['option_a_en'] ?? null,
            $row['option_b_en'] ?? null,
            $row['option_c_en'] ?? null,
            $row['option_d_en'] ?? null,
            $row['option_a_hi'] ?? null,
            $row['option_b_hi'] ?? null,
            $row['option_c_hi'] ?? null,
            $row['option_d_hi'] ?? null,
        ])
            ->filter(fn ($value) => filled($value))
            ->map(fn ($value) => $this->normalizedDedupeText((string) $value))
            ->sort()
            ->implode('|');
        $answer = strtoupper(trim((string) ($row['correct_option'] ?? '')));

        if ($stem === '' && $options === '' && $answer === '') {
            return '';
        }

        return sha1($stem.'|'.$options.'|'.$answer);
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @param  array<string, mixed>  $existing
     */
    protected function isNearDuplicateQuestion(array $candidate, array $existing): bool
    {
        $candidateStem = $this->normalizedDedupeText($this->primaryQuestionText($candidate));
        $existingStem = $this->normalizedDedupeText($this->primaryQuestionText($existing));

        if ($candidateStem === '' || $existingStem === '') {
            return false;
        }

        $stemScore = $this->jaccardSimilarity($candidateStem, $existingStem);

        if ($stemScore < 0.78) {
            return false;
        }

        $candidateOptions = $this->normalizedOptionsText($candidate);
        $existingOptions = $this->normalizedOptionsText($existing);

        if ($candidateOptions !== '' && $existingOptions !== '') {
            $optionScore = $this->jaccardSimilarity($candidateOptions, $existingOptions);

            return $optionScore >= 0.62;
        }

        return true;
    }

    protected function jaccardSimilarity(string $left, string $right): float
    {
        $leftTokens = array_values(array_unique(array_filter(explode(' ', $left), fn ($token) => $token !== '')));
        $rightTokens = array_values(array_unique(array_filter(explode(' ', $right), fn ($token) => $token !== '')));

        if ($leftTokens === [] || $rightTokens === []) {
            return 0.0;
        }

        $intersection = count(array_intersect($leftTokens, $rightTokens));
        $union = count(array_unique(array_merge($leftTokens, $rightTokens)));

        if ($union === 0) {
            return 0.0;
        }

        return $intersection / $union;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function primaryQuestionText(array $row): string
    {
        return trim((string) ($row['question_text_en'] ?? $row['question_text_hi'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function normalizedOptionsText(array $row): string
    {
        return collect([
            $row['option_a_en'] ?? null,
            $row['option_b_en'] ?? null,
            $row['option_c_en'] ?? null,
            $row['option_d_en'] ?? null,
            $row['option_a_hi'] ?? null,
            $row['option_b_hi'] ?? null,
            $row['option_c_hi'] ?? null,
            $row['option_d_hi'] ?? null,
        ])
            ->filter(fn ($value) => filled($value))
            ->map(fn ($value) => $this->normalizedDedupeText((string) $value))
            ->sort()
            ->implode(' ');
    }

    protected function normalizedDedupeText(string $value): string
    {
        $value = Str::lower(trim($value));
        $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    /**
     * @return array<string, mixed>
     */
    protected function bankQuestionToComparisonRow(TaxonomyQuestion $question): array
    {
        $payload = (array) ($question->payload ?? []);

        return [
            'question_text_en' => (string) ($payload['question_text_en'] ?? $question->question_text ?? ''),
            'question_text_hi' => (string) ($payload['question_text_hi'] ?? ''),
            'option_a_en' => (string) ($payload['option_a_en'] ?? ''),
            'option_b_en' => (string) ($payload['option_b_en'] ?? ''),
            'option_c_en' => (string) ($payload['option_c_en'] ?? ''),
            'option_d_en' => (string) ($payload['option_d_en'] ?? ''),
            'option_a_hi' => (string) ($payload['option_a_hi'] ?? ''),
            'option_b_hi' => (string) ($payload['option_b_hi'] ?? ''),
            'option_c_hi' => (string) ($payload['option_c_hi'] ?? ''),
            'option_d_hi' => (string) ($payload['option_d_hi'] ?? ''),
            'correct_option' => (string) ($payload['correct_option'] ?? ''),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function decodeManualQuestionPayload(string $jsonPayload): array
    {
        $decoded = json_decode($jsonPayload, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw ValidationException::withMessages([
                'json_payload' => 'Manual batch JSON is invalid: '.json_last_error_msg(),
            ]);
        }

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'json_payload' => 'Manual batch must be a JSON array or an object with a "questions" array.',
            ]);
        }

        $questions = isset($decoded['questions']) && is_array($decoded['questions'])
            ? $decoded['questions']
            : $decoded;

        if (! is_array($questions) || ! array_is_list($questions) || $questions === []) {
            throw ValidationException::withMessages([
                'json_payload' => 'Manual batch must contain at least one question object.',
            ]);
        }

        return collect($questions)
            ->map(function ($row) {
                if (! is_array($row)) {
                    throw ValidationException::withMessages([
                        'json_payload' => 'Each manual batch item must be a question object.',
                    ]);
                }

                return $row;
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function ruleSnapshot(AiQuestionJob $job, AiQuestionJobCategory $category): array
    {
        return [
            'job_name' => $job->job_name,
            'exam' => $job->exam?->name,
            'subject' => $category->jobSubject?->subject?->name,
            'master_topic' => $category->masterTopic?->name,
            'category_topic' => $category->categoryTopic?->name,
            'language_mode' => $job->language_mode,
            'explanation_mode' => $job->explanation_mode,
            'options_count' => $job->options_count,
            'subject_rule_text' => $category->jobSubject?->rule_text,
            'category_rule_text' => $category->category_rule_text,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function questionToImportRow(AiGeneratedQuestion $question): array
    {
        return [
            'question_uid' => '',
            'exam' => $question->exam?->name,
            'exam_slug' => $question->exam?->slug,
            'subject' => $question->subject?->name,
            'subject_slug' => $question->subject?->slug,
            'master_topic' => $question->masterTopic?->name,
            'master_topic_slug' => $question->masterTopic?->slug,
            'category_topic' => $question->categoryTopic?->name,
            'category_slug' => $question->categoryTopic?->slug,
            'question_text_en' => $question->question_text_en,
            'question_text_hi' => $question->question_text_hi,
            'option_a_en' => $question->option_a_en,
            'option_b_en' => $question->option_b_en,
            'option_c_en' => $question->option_c_en,
            'option_d_en' => $question->option_d_en,
            'option_a_hi' => $question->option_a_hi,
            'option_b_hi' => $question->option_b_hi,
            'option_c_hi' => $question->option_c_hi,
            'option_d_hi' => $question->option_d_hi,
            'correct_option' => $question->correct_option,
            'explanation_en' => $question->explanation_en,
            'explanation_hi' => $question->explanation_hi,
            'difficulty' => $question->difficulty,
            'source' => $question->source_name ?: 'AI Generated',
            'tag' => $question->tag ?: 'ai-generated',
            'is_active' => $question->is_active ? 'true' : 'false',
        ];
    }
}
