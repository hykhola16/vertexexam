<?php

namespace Tests\Feature\Admin;

use App\Models\AiGeneratedQuestion;
use App\Models\AiQuestionJob;
use App\Models\SystemSetting;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\User;
use App\Jobs\ProcessAiQuestionGenerationJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use ZipArchive;

class AiQuestionWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_an_ai_question_job_with_even_category_allocation(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();

        $response = $this->actingAs($admin)->post(route('admin.ai-questions.store'), [
            'job_name' => 'Haryana GK Batch 1',
            'taxonomy_exam_id' => $exam->id,
            'language_mode' => 'bilingual',
            'explanation_mode' => 'required',
            'options_count' => 4,
            'batch_size' => 20,
            'cooldown_seconds' => 30,
            'subject_plans' => [
                [
                    'taxonomy_subject_id' => $subject->id,
                    'enabled' => 1,
                    'target_questions' => 5,
                    'rule_text' => 'Generate only factual Haryana GK questions.',
                ],
            ],
        ]);

        $job = AiQuestionJob::query()->first();

        $response->assertRedirect(route('admin.ai-questions.show', ['aiQuestionJob' => $job->id]));
        $this->assertNotNull($job);
        $this->assertSame(5, $job->target_total_questions);
        $this->assertCount(2, $job->subjects()->first()->categories);
        $this->assertSame([3, 2], $job->categories()->orderBy('ai_question_job_categories.sort_order')->pluck('allocated_questions')->all());
    }

    public function test_admin_create_queues_background_ai_generation(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();

        $response = $this->actingAs($admin)->post(route('admin.ai-questions.store'), [
            'job_name' => 'Haryana GK Batch Queue',
            'taxonomy_exam_id' => $exam->id,
            'language_mode' => 'bilingual',
            'explanation_mode' => 'required',
            'options_count' => 4,
            'batch_size' => 20,
            'cooldown_seconds' => 30,
            'subject_plans' => [
                [
                    'taxonomy_subject_id' => $subject->id,
                    'enabled' => 1,
                    'target_questions' => 5,
                    'rule_text' => 'Generate only factual Haryana GK questions.',
                ],
            ],
        ]);

        $job = AiQuestionJob::query()->first();

        $response->assertRedirect(route('admin.ai-questions.show', ['aiQuestionJob' => $job->id]));
        Queue::assertPushed(ProcessAiQuestionGenerationJob::class, function (ProcessAiQuestionGenerationJob $queuedJob) use ($job) {
            return $queuedJob->aiQuestionJobId === $job->id;
        });
    }

    public function test_subject_target_enables_subject_plan_even_when_checkbox_is_missing(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();

        $response = $this->actingAs($admin)->post(route('admin.ai-questions.store'), [
            'job_name' => 'Haryana GK Batch 1',
            'taxonomy_exam_id' => $exam->id,
            'language_mode' => 'bilingual',
            'explanation_mode' => 'required',
            'options_count' => 4,
            'batch_size' => 20,
            'cooldown_seconds' => 30,
            'subject_plans' => [
                [
                    'taxonomy_subject_id' => $subject->id,
                    'target_questions' => 5,
                    'rule_text' => 'Generate only factual Haryana GK questions.',
                ],
            ],
        ]);

        $job = AiQuestionJob::query()->first();

        $response->assertRedirect(route('admin.ai-questions.show', ['aiQuestionJob' => $job->id]));
        $this->assertNotNull($job);
        $this->assertSame(5, $job->target_total_questions);
    }

    public function test_admin_can_review_and_import_manual_ai_question_batch_into_bank(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();
        $job = $this->createSingleQuestionJob($admin, $exam, $subject);
        $category = $job->categories()->orderBy('sort_order')->firstOrFail();

        $response = $this->actingAs($admin)->post(route('admin.ai-questions.categories.manual-batches.store', [$job, $category]), [
            'json_payload' => json_encode([
                'questions' => [
                    $this->sampleQuestionRow(),
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $response->assertRedirect();
        $this->assertDatabaseCount('ai_generated_questions', 1);

        $generatedQuestion = AiGeneratedQuestion::query()->firstOrFail();
        $this->assertSame('generated', $generatedQuestion->status);

        $approveResponse = $this->actingAs($admin)->post(route('admin.ai-questions.questions.approve', [$job, $generatedQuestion]), []);
        $approveResponse->assertRedirect();

        $this->assertDatabaseHas('ai_generated_questions', [
            'id' => $generatedQuestion->id,
            'status' => 'approved',
        ]);

        $importResponse = $this->actingAs($admin)->post(route('admin.ai-questions.import-approved', $job));
        $importResponse->assertRedirect();

        $generatedQuestion->refresh();

        $this->assertDatabaseCount('taxonomy_questions', 1);
        $this->assertSame('imported', $generatedQuestion->status);
        $this->assertNotNull($generatedQuestion->bank_question_id);

        $bankQuestion = TaxonomyQuestion::query()->firstOrFail();
        $this->assertSame('What is the capital of Haryana?', $bankQuestion->question_text);
    }

    public function test_admin_can_import_english_mode_ai_batch_with_hindi_fields_blank(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();
        $job = $this->createSingleQuestionJob($admin, $exam, $subject, 'english');
        $category = $job->categories()->orderBy('sort_order')->firstOrFail();

        $response = $this->actingAs($admin)->post(route('admin.ai-questions.categories.manual-batches.store', [$job, $category]), [
            'json_payload' => json_encode([
                'questions' => [
                    $this->sampleQuestionRow(),
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $response->assertRedirect();

        $sample = $this->sampleQuestionRow();
        $generatedQuestion = AiGeneratedQuestion::query()->firstOrFail();
        $this->assertSame('generated', $generatedQuestion->status);
        $this->assertSame($sample['question_text_en'], $generatedQuestion->question_text_en);
        $this->assertSame('', $generatedQuestion->question_text_hi);
        $this->assertSame($sample['option_a_en'], $generatedQuestion->option_a_en);
        $this->assertSame('', $generatedQuestion->option_a_hi);
        $this->assertSame($sample['explanation_en'], $generatedQuestion->explanation_en);
        $this->assertSame('', $generatedQuestion->explanation_hi);
    }

    public function test_admin_can_import_hindi_mode_ai_batch_with_english_fields_blank(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();
        $job = $this->createSingleQuestionJob($admin, $exam, $subject, 'hindi');
        $category = $job->categories()->orderBy('sort_order')->firstOrFail();

        $response = $this->actingAs($admin)->post(route('admin.ai-questions.categories.manual-batches.store', [$job, $category]), [
            'json_payload' => json_encode([
                'questions' => [
                    $this->sampleQuestionRow(),
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $response->assertRedirect();

        $sample = $this->sampleQuestionRow();
        $generatedQuestion = AiGeneratedQuestion::query()->firstOrFail();
        $this->assertSame('generated', $generatedQuestion->status);
        $this->assertSame('', $generatedQuestion->question_text_en);
        $this->assertSame($sample['question_text_hi'], $generatedQuestion->question_text_hi);
        $this->assertSame('', $generatedQuestion->option_a_en);
        $this->assertSame($sample['option_a_hi'], $generatedQuestion->option_a_hi);
        $this->assertSame('', $generatedQuestion->explanation_en);
        $this->assertSame($sample['explanation_hi'], $generatedQuestion->explanation_hi);
    }

    public function test_admin_can_export_ai_questions_as_a_real_xlsx_workbook(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();
        $job = $this->createSingleQuestionJob($admin, $exam, $subject);
        $category = $job->categories()->orderBy('sort_order')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.ai-questions.categories.manual-batches.store', [$job, $category]), [
            'json_payload' => json_encode([
                'questions' => [
                    $this->sampleQuestionRow(),
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.ai-questions.export', [$job, 'xlsx']));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $content = $response->streamedContent();
        $tmpFile = tempnam(sys_get_temp_dir(), 'ai-questions-export-');
        file_put_contents($tmpFile, $content);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmpFile));
        $this->assertNotFalse($zip->locateName('xl/workbook.xml'));
        $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($tmpFile);

        $this->assertIsString($sheetXml);
        $this->assertStringContainsString('What is the capital of Haryana?', $sheetXml);
        $this->assertStringContainsString('question_uid', $sheetXml);
        $this->assertStringContainsString('exam_slug', $sheetXml);
        $this->assertStringContainsString('option_e_en', $sheetXml);
        $this->assertStringContainsString('is_active', $sheetXml);
    }

    public function test_admin_can_export_review_ai_questions_separately(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();
        $job = $this->createSingleQuestionJob($admin, $exam, $subject);
        $category = $job->categories()->orderBy('sort_order')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.ai-questions.categories.manual-batches.store', [$job, $category]), [
            'json_payload' => json_encode([
                'questions' => [
                    $this->sampleQuestionRow(),
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $generatedQuestion = AiGeneratedQuestion::query()->firstOrFail();
        $this->actingAs($admin)->post(route('admin.ai-questions.questions.flag', [$job, $generatedQuestion]), []);

        $mainExportResponse = $this->actingAs($admin)->get(route('admin.ai-questions.export', [$job, 'xlsx']));

        $mainExportResponse->assertOk();
        $mainExportResponse->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $mainContent = $mainExportResponse->streamedContent();
        $mainTmpFile = tempnam(sys_get_temp_dir(), 'ai-questions-main-export-');
        file_put_contents($mainTmpFile, $mainContent);

        $mainZip = new ZipArchive();
        $this->assertTrue($mainZip->open($mainTmpFile));
        $mainSheetXml = $mainZip->getFromName('xl/worksheets/sheet1.xml');
        $mainZip->close();
        unlink($mainTmpFile);

        $this->assertIsString($mainSheetXml);
        $this->assertStringNotContainsString('What is the capital of Haryana?', $mainSheetXml);

        $response = $this->actingAs($admin)->get(route('admin.ai-questions.export-review', [$job, 'xlsx']));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $content = $response->streamedContent();
        $tmpFile = tempnam(sys_get_temp_dir(), 'ai-questions-review-export-');
        file_put_contents($tmpFile, $content);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmpFile));
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($tmpFile);

        $this->assertIsString($sheetXml);
        $this->assertStringContainsString('validation_flags', $sheetXml);
        $this->assertStringContainsString('Manually flagged by admin review.', $sheetXml);
    }

    public function test_admin_can_run_next_ai_batch_using_gemini_settings(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();
        $job = $this->createSingleQuestionJob($admin, $exam, $subject);

        SystemSetting::query()->create([
            'group' => 'platform_settings',
            'key' => 'platform_settings.ai_questions',
            'value' => [
                'active_provider' => 'gemini',
                'openai_api_key' => '',
                'openai_model' => 'gpt-4.1-mini',
                'openai_endpoint' => 'https://api.openai.com/v1/chat/completions',
                'openai_timeout' => 40,
                'openai_temperature' => 0.3,
                'openai_max_output_tokens' => 8192,
                'gemini_api_key' => 'gemini-test-key',
                'gemini_model' => 'gemini-2.5-flash-lite',
                'gemini_endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
                'gemini_timeout' => 40,
                'gemini_temperature' => 0.3,
                'gemini_max_output_tokens' => 8192,
                'prompt_version' => 'v1',
            ],
        ]);

        Http::fake([
            '*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'questions' => [
                                        $this->sampleQuestionRow(),
                                    ],
                                ], JSON_THROW_ON_ERROR),
                            ]],
                        ],
                    ]],
                    'usageMetadata' => [
                        'promptTokenCount' => 100,
                        'candidatesTokenCount' => 200,
                    ],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'results' => [
                                        [
                                            'row_number' => 1,
                                            'verdict' => 'accept',
                                            'issue' => 'ok',
                                            'reason' => 'Verified against official sources.',
                                        ],
                                    ],
                                ], JSON_THROW_ON_ERROR),
                            ]],
                        ],
                    ]],
                    'usageMetadata' => [
                        'promptTokenCount' => 80,
                        'candidatesTokenCount' => 80,
                    ],
                ], 200),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.ai-questions.run-next-batch', $job));

        $response->assertRedirect();
        $this->assertDatabaseCount('ai_generated_questions', 1);
        $this->assertDatabaseHas('ai_question_batches', [
            'ai_question_job_id' => $job->id,
            'status' => 'completed',
            'api_provider' => 'gemini',
        ]);
        Http::assertSentCount(2);
        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return isset($data['generationConfig']['responseMimeType'])
                && $data['generationConfig']['responseMimeType'] === 'application/json'
                && ! isset($data['tools']);
        });
        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return isset($data['tools'])
                && ! isset($data['generationConfig']['responseMimeType']);
        });
    }

    public function test_admin_can_run_next_ai_batch_without_ground_search_verification(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();
        $job = $this->createSingleQuestionJob($admin, $exam, $subject, 'english', 'required', false);

        SystemSetting::query()->create([
            'group' => 'platform_settings',
            'key' => 'platform_settings.ai_questions',
            'value' => [
                'active_provider' => 'gemini',
                'openai_api_key' => '',
                'openai_model' => 'gpt-4.1-mini',
                'openai_endpoint' => 'https://api.openai.com/v1/chat/completions',
                'openai_timeout' => 40,
                'openai_temperature' => 0.3,
                'openai_max_output_tokens' => 8192,
                'gemini_api_key' => 'gemini-test-key',
                'gemini_model' => 'gemini-2.5-flash-lite',
                'gemini_endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
                'gemini_timeout' => 40,
                'gemini_temperature' => 0.3,
                'gemini_max_output_tokens' => 8192,
                'prompt_version' => 'v1',
            ],
        ]);

        Http::fake([
            '*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'questions' => [
                                        $this->sampleQuestionRow(),
                                    ],
                                ], JSON_THROW_ON_ERROR),
                            ]],
                        ],
                    ]],
                    'usageMetadata' => [
                        'promptTokenCount' => 100,
                        'candidatesTokenCount' => 200,
                    ],
                ], 200),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.ai-questions.run-next-batch', $job));

        $response->assertRedirect();
        $this->assertDatabaseCount('ai_generated_questions', 1);
        $this->assertDatabaseHas('ai_question_batches', [
            'ai_question_job_id' => $job->id,
            'status' => 'completed',
            'api_provider' => 'gemini',
        ]);
        Http::assertSentCount(1);
        $job->refresh();
        $batch = $job->batches()->firstOrFail();
        $this->assertSame(1, $batch->generated_question_count);
        $this->assertSame(0, $batch->flagged_question_count);
        $this->assertSame(false, (bool) data_get($job->meta, 'ground_search', true));
    }

    public function test_admin_can_run_next_ai_batch_with_gemini_retry_on_transient_503(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();
        $job = $this->createSingleQuestionJob($admin, $exam, $subject);

        SystemSetting::query()->create([
            'group' => 'platform_settings',
            'key' => 'platform_settings.ai_questions',
            'value' => [
                'active_provider' => 'gemini',
                'openai_api_key' => '',
                'openai_model' => 'gpt-4.1-mini',
                'openai_endpoint' => 'https://api.openai.com/v1/chat/completions',
                'openai_timeout' => 40,
                'openai_temperature' => 0.3,
                'openai_max_output_tokens' => 8192,
                'gemini_api_key' => 'gemini-test-key',
                'gemini_model' => 'gemini-2.5-flash-lite',
                'gemini_endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
                'gemini_timeout' => 40,
                'gemini_temperature' => 0.3,
                'gemini_max_output_tokens' => 8192,
                'prompt_version' => 'v1',
            ],
        ]);

        Http::fake([
            '*' => Http::sequence()
                ->push('temporary unavailable', 503)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'questions' => [
                                        $this->sampleQuestionRow(),
                                    ],
                                ], JSON_THROW_ON_ERROR),
                            ]],
                        ],
                    ]],
                    'usageMetadata' => [
                        'promptTokenCount' => 100,
                        'candidatesTokenCount' => 200,
                    ],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'results' => [
                                        [
                                            'row_number' => 1,
                                            'verdict' => 'accept',
                                            'issue' => 'ok',
                                            'reason' => 'Verified against official sources.',
                                        ],
                                    ],
                                ], JSON_THROW_ON_ERROR),
                            ]],
                        ],
                    ]],
                    'usageMetadata' => [
                        'promptTokenCount' => 80,
                        'candidatesTokenCount' => 80,
                    ],
                ], 200),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.ai-questions.run-next-batch', $job));

        $response->assertRedirect();
        $this->assertDatabaseCount('ai_generated_questions', 1);
        $this->assertDatabaseHas('ai_question_batches', [
            'ai_question_job_id' => $job->id,
            'status' => 'completed',
            'api_provider' => 'gemini',
        ]);
        Http::assertSentCount(3);
    }

    public function test_admin_can_pause_and_resume_an_ai_question_job(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();
        $job = $this->createSingleQuestionJob($admin, $exam, $subject);

        $pauseResponse = $this->actingAs($admin)->post(route('admin.ai-questions.pause', $job));
        $pauseResponse->assertRedirect(route('admin.ai-questions.show', ['aiQuestionJob' => $job->id]));

        $job->refresh();
        $this->assertSame('paused', $job->status);
        $this->assertNotNull($job->paused_at);

        $workflowService = app(\App\Services\AiQuestionWorkflowService::class);
        $this->assertFalse($workflowService->hasPendingGeneration($job));

        $resumeResponse = $this->actingAs($admin)->post(route('admin.ai-questions.resume', $job));
        $resumeResponse->assertRedirect(route('admin.ai-questions.show', ['aiQuestionJob' => $job->id]));

        $job->refresh();
        $this->assertSame('planned', $job->status);
        $this->assertNull($job->paused_at);
        Queue::assertPushed(\App\Jobs\ProcessAiQuestionGenerationJob::class);
    }

    public function test_admin_can_delete_an_ai_question_job_and_its_generated_data(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        [$exam, $subject] = $this->seedExamWithTwoCategories();
        $job = $this->createSingleQuestionJob($admin, $exam, $subject);
        $category = $job->categories()->orderBy('sort_order')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.ai-questions.categories.manual-batches.store', [$job, $category]), [
            'json_payload' => json_encode([
                'questions' => [
                    $this->sampleQuestionRow(),
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $this->assertDatabaseCount('ai_generated_questions', 1);
        $this->assertDatabaseCount('ai_question_batches', 1);

        $response = $this->actingAs($admin)->delete(route('admin.ai-questions.destroy', $job));
        $response->assertRedirect(route('admin.ai-questions.index'));

        $this->assertDatabaseMissing('ai_question_jobs', ['id' => $job->id]);
        $this->assertDatabaseCount('ai_question_batches', 0);
        $this->assertDatabaseCount('ai_generated_questions', 0);
    }

    /**
     * @return array{0:TaxonomyExam,1:TaxonomySubject}
     */
    protected function seedExamWithTwoCategories(): array
    {
        $exam = TaxonomyExam::query()->create([
            'name' => 'Haryana Police',
            'slug' => 'haryana-police',
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Haryana GK',
            'slug' => 'haryana-gk',
            'is_active' => true,
        ]);

        $masterTopicOne = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'History',
            'slug' => 'history',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterTopicOne->id,
            'name' => 'Ancient Haryana',
            'slug' => 'ancient-haryana',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $masterTopicTwo = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Geography',
            'slug' => 'geography',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterTopicTwo->id,
            'name' => 'Districts',
            'slug' => 'districts',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$exam, $subject];
    }

    protected function createSingleQuestionJob(
        User $admin,
        TaxonomyExam $exam,
        TaxonomySubject $subject,
        string $languageMode = 'bilingual',
        string $explanationMode = 'required',
        bool $groundSearch = true
    ): AiQuestionJob
    {
        $this->actingAs($admin)->post(route('admin.ai-questions.store'), [
            'job_name' => 'Single Category Batch',
            'taxonomy_exam_id' => $exam->id,
            'language_mode' => $languageMode,
            'ground_search' => $groundSearch ? '1' : '0',
            'explanation_mode' => $explanationMode,
            'options_count' => 4,
            'batch_size' => 1,
            'cooldown_seconds' => 0,
            'subject_plans' => [
                [
                    'taxonomy_subject_id' => $subject->id,
                    'enabled' => 1,
                    'target_questions' => 1,
                    'rule_text' => 'Stay inside Haryana GK and use factual questions only.',
                ],
            ],
        ]);

        return AiQuestionJob::query()->latest('id')->firstOrFail();
    }

    /**
     * @return array<string, string>
     */
    protected function sampleQuestionRow(): array
    {
        return [
            'question_uid' => '',
            'question_text_en' => 'What is the capital of Haryana?',
            'question_text_hi' => 'हरियाणा की राजधानी क्या है?',
            'option_a_en' => 'Hisar',
            'option_b_en' => 'Chandigarh',
            'option_c_en' => 'Karnal',
            'option_d_en' => 'Rohtak',
            'option_a_hi' => 'हिसार',
            'option_b_hi' => 'चंडीगढ़',
            'option_c_hi' => 'करनाल',
            'option_d_hi' => 'रोहतक',
            'correct_option' => 'B',
            'explanation_en' => 'Chandigarh is the capital of Haryana.',
            'explanation_hi' => 'चंडीगढ़ हरियाणा की राजधानी है।',
            'difficulty' => 'easy',
            'source_name' => 'AI Generated',
            'tag' => 'capital',
        ];
    }
}
