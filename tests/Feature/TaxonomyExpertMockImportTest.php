<?php

namespace Tests\Feature;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\User;
use App\Services\MockService;
use App\Support\PlanType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaxonomyExpertMockImportTest extends TestCase
{
    use RefreshDatabase;

    protected function mockPreview(TaxonomyMock $mock): ?array
    {
        $sessionKey = 'admin.taxonomy.questions.bulk.preview.mock.'.$mock->id;
        $stored = session($sessionKey);

        if (is_array($stored)) {
            return $stored;
        }

        if (! is_string($stored) || trim($stored) === '') {
            return null;
        }

        $path = storage_path('app/taxonomy-question-preview-batches/'.$stored.'.json');

        if (! is_file($path)) {
            return null;
        }

        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.url', 'http://localhost');
        config()->set('scout.driver', null);
        url()->forceRootUrl('http://localhost');
    }

    public function test_expert_mock_import_overwrites_existing_question_and_links_it_into_mock(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        [$exam, $category] = $this->createTaxonomyPath();

        $existingQuestion = TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => null,
            'question_text' => 'Existing question?',
            'language' => 'bilingual',
            'difficulty' => 'easy',
            'source_name' => 'Old Source',
            'is_pyq' => false,
            'pyq_year' => null,
            'payload' => [
                'question_text_en' => 'Existing question?',
                'question_text_hi' => 'पुराना प्रश्न?',
                'option_a_en' => 'A',
                'option_b_en' => 'B',
                'option_c_en' => 'C',
                'option_d_en' => 'D',
                'option_a_hi' => 'अ',
                'option_b_hi' => 'ब',
                'option_c_hi' => 'स',
                'option_d_hi' => 'द',
                'correct_option' => 'A',
                'explanation_en' => 'Old explanation.',
                'explanation_hi' => 'पुरानी व्याख्या।',
            ],
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.taxonomy.expert-mocks.store'), [
                'taxonomy_exam_id' => $exam->id,
                'name' => 'Sample Expert Mock',
                'max_questions' => 200,
                'student_view_mode' => 'fixed',
                'duration_minutes' => 90,
                'mark_per_question' => 2,
                'negative_mark_enabled' => '1',
                'negative_mark' => 0.5,
                'unselected_penalty' => 1,
                'comment' => 'Expert shell',
            ])
            ->assertSessionHasNoErrors();

        $mock = TaxonomyMock::query()->where('mock_type', 'expert')->firstOrFail();
        $this->assertFalse((bool) $mock->is_active);
        $this->assertSame(200, (int) data_get($mock->meta, 'max_questions'));
        $this->assertSame('fixed', data_get($mock->meta, 'student_view_mode'));

        $payload = json_encode([
            [
                'exam' => $exam->name,
                'subject' => 'General Awareness',
                'master_topic' => 'History',
                'category_topic' => 'Modern History',
                'category_slug' => $category->slug,
                'question_text_en' => 'Existing question?',
                'question_text_hi' => 'पुराना प्रश्न?',
                'option_a_en' => 'A updated',
                'option_b_en' => 'B updated',
                'option_c_en' => 'C updated',
                'option_d_en' => 'D updated',
                'option_a_hi' => 'अ अपडेट',
                'option_b_hi' => 'ब अपडेट',
                'option_c_hi' => 'स अपडेट',
                'option_d_hi' => 'द अपडेट',
                'correct_option' => 'B',
                'explanation_en' => 'Updated explanation.',
                'explanation_hi' => 'अपडेटेड व्याख्या।',
                'difficulty' => 'hard',
                'source' => 'Updated Source',
                'tag' => 'expert-import',
                'is_active' => true,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $this->actingAs($admin)
            ->post(route('admin.taxonomy.mocks.questions.import.store', $mock), [
                'mock_title' => $mock->name,
                'duration_minutes' => 90,
                'mark_per_question' => 2,
                'negative_mark_enabled' => '1',
                'negative_mark' => 0.5,
                'unselected_penalty' => 1,
                'comment' => 'Expert import update',
                'json_payload' => $payload,
            ])
            ->assertSessionHasNoErrors();

        $preview = $this->mockPreview($mock);
        $this->assertSame(1, data_get($preview, 'summary.ready'));
        $this->assertSame(0, data_get($preview, 'summary.duplicates'));
        $this->assertStringContainsString('updated + linked', (string) data_get($preview, 'rows.0.duplicate_reason'));

        $this->actingAs($admin)
            ->post(route('admin.taxonomy.mocks.questions.import.commit', $mock))
            ->assertSessionHasNoErrors();

        $existingQuestion->refresh();
        $mock->refresh();

        $this->assertSame(1, TaxonomyQuestion::query()->count());
        $this->assertSame('hard', $existingQuestion->difficulty);
        $this->assertSame('Updated Source', $existingQuestion->source_name);
        $this->assertSame('B', data_get($existingQuestion->payload, 'correct_option'));
        $this->assertSame('Updated explanation.', data_get($existingQuestion->payload, 'explanation_en'));
        $this->assertTrue((bool) $mock->is_active);
        $this->assertSame(1, $mock->mockQuestions()->count());
        $this->assertSame($existingQuestion->id, (int) $mock->mockQuestions()->value('taxonomy_question_id'));
    }

    public function test_expert_mock_preview_still_flags_internal_duplicate_rows(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        [$exam, $category] = $this->createTaxonomyPath();

        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'created_by' => $admin->id,
            'name' => 'Duplicate Check Expert Mock',
            'slug' => 'duplicate-check-expert-mock',
            'mock_type' => 'expert',
            'total_questions' => 0,
            'duration_minutes' => 90,
            'order_mode' => 'fixed',
            'comment' => null,
            'builder_payload' => ['import_mode' => 'expert', 'question_ids' => [], 'is_expert' => true],
            'summary_payload' => ['is_expert' => true, 'is_pyq' => false, 'question_count' => 0, 'mark_per_question' => 1, 'negative_mark_enabled' => false, 'negative_mark' => 0, 'unselected_penalty' => 1],
            'is_active' => false,
        ]);

        $row = [
            'exam' => $exam->name,
            'subject' => 'General Awareness',
            'master_topic' => 'History',
            'category_topic' => 'Modern History',
            'category_slug' => $category->slug,
            'question_text_en' => 'Duplicate in upload?',
            'question_text_hi' => 'अपलोड डुप्लिकेट?',
            'option_a_en' => 'A',
            'option_b_en' => 'B',
            'option_c_en' => 'C',
            'option_d_en' => 'D',
            'option_a_hi' => 'अ',
            'option_b_hi' => 'ब',
            'option_c_hi' => 'स',
            'option_d_hi' => 'द',
            'correct_option' => 'C',
            'explanation_en' => 'Same row twice.',
            'explanation_hi' => 'एक ही row दो बार।',
            'difficulty' => 'medium',
            'source' => 'Bulk Sheet',
            'tag' => 'duplicate-sheet',
            'is_active' => true,
        ];

        $payload = json_encode([$row, $row], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $this->actingAs($admin)
            ->post(route('admin.taxonomy.mocks.questions.import.store', $mock), [
                'mock_title' => $mock->name,
                'duration_minutes' => 90,
                'mark_per_question' => 1,
                'negative_mark_enabled' => '0',
                'unselected_penalty' => 1,
                'comment' => 'Duplicate check',
                'json_payload' => $payload,
            ])
            ->assertSessionHasNoErrors();

        $preview = $this->mockPreview($mock);

        $this->assertSame(1, data_get($preview, 'summary.ready'));
        $this->assertSame(1, data_get($preview, 'summary.duplicates'));
        $this->assertSame('duplicate', data_get($preview, 'rows.1.status'));
    }

    public function test_expert_mock_import_restores_matching_question_from_bin_and_links_it_into_mock(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        [$exam, $category] = $this->createTaxonomyPath();

        $trashedQuestion = $this->createQuestion($category, 'Restore from bin');
        $trashedQuestion->delete();

        $mock = $this->createExpertMock($admin, $exam, [
            'name' => 'Restore Expert Mock',
        ]);

        $payload = json_encode([
            $this->importRow($exam, $category, 'Restore from bin', [
                'source' => 'Restored Source',
                'difficulty' => 'hard',
                'correct_option' => 'B',
            ]),
        ], JSON_THROW_ON_ERROR);

        $this->actingAs($admin)
            ->post(route('admin.taxonomy.mocks.questions.import.store', $mock), [
                'mock_title' => $mock->name,
                'duration_minutes' => 90,
                'mark_per_question' => 1,
                'negative_mark_enabled' => '0',
                'unselected_penalty' => 0,
                'comment' => 'Restore bin flow',
                'json_payload' => $payload,
            ])
            ->assertSessionHasNoErrors();

        $preview = $this->mockPreview($mock);
        $this->assertStringContainsString('restored', (string) data_get($preview, 'rows.0.duplicate_reason'));

        $this->actingAs($admin)
            ->post(route('admin.taxonomy.mocks.questions.import.commit', $mock))
            ->assertSessionHasNoErrors();

        $trashedQuestion->refresh();
        $mock->refresh();

        $this->assertNull($trashedQuestion->deleted_at);
        $this->assertSame('Restored Source', $trashedQuestion->source_name);
        $this->assertSame('hard', $trashedQuestion->difficulty);
        $this->assertSame(1, TaxonomyQuestion::query()->count());
        $this->assertSame(1, $mock->mockQuestions()->count());
        $this->assertSame($trashedQuestion->id, (int) $mock->mockQuestions()->value('taxonomy_question_id'));
    }

    public function test_expert_mock_import_does_not_duplicate_existing_mock_link_when_same_question_is_appended_again(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        [$exam, $category] = $this->createTaxonomyPath();
        $mock = $this->createExpertMock($admin, $exam, [
            'name' => 'No Duplicate Link Expert Mock',
        ]);

        $payload = json_encode([
            $this->importRow($exam, $category, 'Repeat append question', [
                'question_uid' => 'EXPERT-REPEAT-001',
                'source' => 'First Upload',
            ]),
        ], JSON_THROW_ON_ERROR);

        foreach ([1, 2] as $attempt) {
            $this->actingAs($admin)
                ->post(route('admin.taxonomy.mocks.questions.import.store', $mock), [
                    'mock_title' => $mock->name,
                    'duration_minutes' => 75,
                    'mark_per_question' => 1,
                    'negative_mark_enabled' => '0',
                    'unselected_penalty' => 0,
                    'comment' => 'Repeat append',
                    'json_payload' => $payload,
                ])
                ->assertSessionHasNoErrors();

            $this->actingAs($admin)
                ->post(route('admin.taxonomy.mocks.questions.import.commit', $mock))
                ->assertSessionHasNoErrors();
        }

        $mock->refresh();

        $this->assertSame(1, TaxonomyQuestion::query()->count());
        $this->assertSame(1, $mock->mockQuestions()->count());
        $this->assertSame(1, $mock->total_questions);
        $this->assertSame(
            [$mock->mockQuestions()->value('taxonomy_question_id')],
            array_values((array) data_get($mock->builder_payload, 'question_ids', []))
        );
    }

    public function test_admin_can_move_replace_and_remove_expert_mock_questions_and_keep_payload_in_sync(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        [$exam, $category] = $this->createTaxonomyPath();
        $mock = $this->createExpertMock($admin, $exam, [
            'name' => 'Manage Expert Mock',
            'total_questions' => 3,
            'is_active' => true,
        ]);

        $questionOne = $this->createQuestion($category, 'Manage question one', ['question_uid' => 'MANAGE-001']);
        $questionTwo = $this->createQuestion($category, 'Manage question two', ['question_uid' => 'MANAGE-002']);
        $questionThree = $this->createQuestion($category, 'Manage question three', ['question_uid' => 'MANAGE-003']);
        $questionFour = $this->createQuestion($category, 'Manage question four', ['question_uid' => 'MANAGE-004']);

        $rowOne = TaxonomyMockQuestion::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'taxonomy_question_id' => $questionOne->id,
            'position' => 1,
            'selection_meta' => ['source_type' => 'expert_fixed'],
        ]);
        $rowTwo = TaxonomyMockQuestion::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'taxonomy_question_id' => $questionTwo->id,
            'position' => 2,
            'selection_meta' => ['source_type' => 'expert_fixed'],
        ]);
        $rowThree = TaxonomyMockQuestion::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'taxonomy_question_id' => $questionThree->id,
            'position' => 3,
            'selection_meta' => ['source_type' => 'expert_fixed'],
        ]);

        $mock->update([
            'builder_payload' => ['import_mode' => 'expert', 'is_expert' => true, 'question_ids' => [$questionOne->id, $questionTwo->id, $questionThree->id]],
            'summary_payload' => ['is_expert' => true, 'is_pyq' => false, 'question_count' => 3, 'mark_per_question' => 1, 'negative_mark_enabled' => false, 'negative_mark' => 0, 'unselected_penalty' => 0],
        ]);

        $this->actingAs($admin)
            ->post(route('admin.taxonomy.expert-mocks.questions.move', ['taxonomyMock' => $mock, 'taxonomyMockQuestion' => $rowOne]), [
                'direction' => 'down',
            ])
            ->assertSessionHasNoErrors();

        $rowOne->refresh();
        $rowTwo->refresh();

        $this->assertSame(2, $rowOne->position);
        $this->assertSame(1, $rowTwo->position);

        $this->actingAs($admin)
            ->put(route('admin.taxonomy.expert-mocks.questions.replace', ['taxonomyMock' => $mock, 'taxonomyMockQuestion' => $rowOne]), [
                'question_identifier' => $questionFour->question_uid,
            ])
            ->assertSessionHasNoErrors();

        $rowOne->refresh();
        $this->assertSame($questionFour->id, $rowOne->taxonomy_question_id);

        $this->actingAs($admin)
            ->delete(route('admin.taxonomy.expert-mocks.questions.destroy', ['taxonomyMock' => $mock, 'taxonomyMockQuestion' => $rowThree]))
            ->assertSessionHasNoErrors();

        $mock->refresh();

        $orderedQuestionIds = $mock->mockQuestions()
            ->orderBy('position')
            ->pluck('taxonomy_question_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $orderedPositions = $mock->mockQuestions()
            ->orderBy('position')
            ->pluck('position')
            ->map(fn ($position) => (int) $position)
            ->all();

        $this->assertSame([$questionTwo->id, $questionFour->id], $orderedQuestionIds);
        $this->assertSame([1, 2], $orderedPositions);
        $this->assertSame([$questionTwo->id, $questionFour->id], array_values((array) data_get($mock->builder_payload, 'question_ids', [])));
        $this->assertSame(2, (int) data_get($mock->summary_payload, 'question_count'));
        $this->assertSame(2, $mock->total_questions);
        $this->assertTrue((bool) $mock->is_active);
    }

    public function test_expert_mock_attempt_payload_loads_like_full_mock(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'preferred_language' => 'english',
        ]);

        [$exam, $category] = $this->createTaxonomyPath();
        $question = $this->createQuestion($category, 'Attempt payload question', ['question_uid' => 'ATTEMPT-001']);
        $mock = $this->createExpertMock($student, $exam, [
            'name' => 'Attempt Expert Mock',
            'total_questions' => 1,
            'duration_minutes' => 60,
            'is_active' => true,
        ]);

        TaxonomyMockQuestion::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'taxonomy_question_id' => $question->id,
            'position' => 1,
            'selection_meta' => ['source_type' => 'expert_fixed'],
        ]);

        $attempt = TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $student->id,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);

        TaxonomyMockAttemptAnswer::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $question->id,
            'position' => 1,
        ]);

        $payload = app(MockService::class)->load($attempt->fresh());

        $this->assertSame('expert', data_get($payload, 'mock_test.mock_type'));
        $this->assertSame('full', data_get($payload, 'mock_test.category'));
        $this->assertTrue((bool) data_get($payload, 'submit_lock.required'));
        $this->assertSame(1, data_get($payload, 'instruction_snapshot.question_count'));
        $this->assertSame($question->id, data_get($payload, 'answers.0.question_id'));
        $this->assertSame('Attempt payload question?', data_get($payload, 'answers.0.question.question_text'));
    }

    public function test_expert_mock_random_student_view_mode_shuffles_attempt_order(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'preferred_language' => 'english',
        ]);

        [$exam, $category] = $this->createTaxonomyPath();
        $questionOne = $this->createQuestion($category, 'Random question one', ['question_uid' => 'RAND-001']);
        $questionTwo = $this->createQuestion($category, 'Random question two', ['question_uid' => 'RAND-002']);
        $questionThree = $this->createQuestion($category, 'Random question three', ['question_uid' => 'RAND-003']);
        $questionFour = $this->createQuestion($category, 'Random question four', ['question_uid' => 'RAND-004']);

        $mock = $this->createExpertMock($student, $exam, [
            'name' => 'Random Expert Mock',
            'total_questions' => 4,
            'is_active' => true,
            'builder_payload' => ['import_mode' => 'expert', 'question_ids' => [$questionOne->id, $questionTwo->id, $questionThree->id, $questionFour->id], 'is_expert' => true, 'max_questions' => 4, 'student_view_mode' => 'random'],
            'summary_payload' => ['is_expert' => true, 'is_pyq' => false, 'question_count' => 4, 'max_questions' => 4, 'student_view_mode' => 'random', 'mark_per_question' => 1, 'negative_mark_enabled' => false, 'negative_mark' => 0, 'unselected_penalty' => 0],
        ]);

        foreach ([$questionOne, $questionTwo, $questionThree, $questionFour] as $index => $question) {
            TaxonomyMockQuestion::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'taxonomy_question_id' => $question->id,
                'position' => $index + 1,
                'selection_meta' => ['source_type' => 'expert_fixed'],
            ]);
        }

        $payload = app(MockService::class)->start($student, $mock);
        $attempt = TaxonomyMockAttempt::query()->findOrFail((int) data_get($payload, 'id'));
        $expectedOrder = $this->expectedRandomQuestionOrder($mock, $attempt);
        $actualOrder = $attempt->answers()->orderBy('position')->pluck('taxonomy_question_id')->map(fn ($id) => (int) $id)->all();

        $this->assertSame('random', data_get($payload, 'mock_test.meta.student_view_mode'));
        $this->assertSame($expectedOrder, $actualOrder);
        $this->assertNotSame([$questionOne->id, $questionTwo->id, $questionThree->id, $questionFour->id], $actualOrder);
    }

    public function test_expert_mock_fixed_student_view_mode_preserves_series_order(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'preferred_language' => 'english',
        ]);

        [$exam, $category] = $this->createTaxonomyPath();
        $questionOne = $this->createQuestion($category, 'Fixed question one', ['question_uid' => 'FIX-001']);
        $questionTwo = $this->createQuestion($category, 'Fixed question two', ['question_uid' => 'FIX-002']);
        $questionThree = $this->createQuestion($category, 'Fixed question three', ['question_uid' => 'FIX-003']);

        $mock = $this->createExpertMock($student, $exam, [
            'name' => 'Fixed Expert Mock',
            'total_questions' => 3,
            'is_active' => true,
            'builder_payload' => ['import_mode' => 'expert', 'question_ids' => [$questionOne->id, $questionTwo->id, $questionThree->id], 'is_expert' => true, 'max_questions' => 3, 'student_view_mode' => 'fixed'],
            'summary_payload' => ['is_expert' => true, 'is_pyq' => false, 'question_count' => 3, 'max_questions' => 3, 'student_view_mode' => 'fixed', 'mark_per_question' => 1, 'negative_mark_enabled' => false, 'negative_mark' => 0, 'unselected_penalty' => 0],
        ]);

        foreach ([$questionOne, $questionTwo, $questionThree] as $index => $question) {
            TaxonomyMockQuestion::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'taxonomy_question_id' => $question->id,
                'position' => $index + 1,
                'selection_meta' => ['source_type' => 'expert_fixed'],
            ]);
        }

        $payload = app(MockService::class)->start($student, $mock);
        $attempt = TaxonomyMockAttempt::query()->findOrFail((int) data_get($payload, 'id'));
        $actualOrder = $attempt->answers()->orderBy('position')->pluck('taxonomy_question_id')->map(fn ($id) => (int) $id)->all();

        $this->assertSame('fixed', data_get($payload, 'mock_test.meta.student_view_mode'));
        $this->assertSame([$questionOne->id, $questionTwo->id, $questionThree->id], $actualOrder);
    }

    public function test_admin_can_store_expert_mock_activation_and_plan_access_rules(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        [$exam] = $this->createTaxonomyPath();

        $this->actingAs($admin)
            ->post(route('admin.taxonomy.expert-mocks.store'), [
                'taxonomy_exam_id' => $exam->id,
                'name' => 'Premium Expert Only',
                'max_questions' => 150,
                'student_view_mode' => 'fixed',
                'admin_active' => '0',
                'allowed_plan_types' => [PlanType::PREMIUM],
                'duration_minutes' => 105,
                'mark_per_question' => 1,
                'negative_mark_enabled' => '0',
                'unselected_penalty' => 0,
                'comment' => 'Premium only mock',
            ])
            ->assertSessionHasNoErrors();

        $mock = TaxonomyMock::query()->where('name', 'Premium Expert Only')->firstOrFail();

        $this->assertFalse((bool) $mock->is_active);
        $this->assertFalse((bool) data_get($mock->meta, 'admin_active'));
        $this->assertSame([PlanType::PREMIUM], data_get($mock->meta, 'allowed_plan_types'));
    }

    public function test_expert_mock_plan_restrictions_hide_ineligible_students_and_block_start(): void
    {
        [$exam, $category] = $this->createTaxonomyPath();
        $question = $this->createQuestion($category, 'Premium access question', ['question_uid' => 'PREMIUM-ONLY-001']);

        $premiumStudent = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => PlanType::PREMIUM,
            'premium_ends_at' => now()->addWeek(),
            'selected_exam_id' => $exam->id,
        ]);

        $freeStudent = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => PlanType::FREE,
            'trial_ends_at' => now()->subDay(),
            'selected_exam_id' => $exam->id,
        ]);

        $mock = $this->createExpertMock($premiumStudent, $exam, [
            'name' => 'Premium Exclusive Expert Mock',
            'total_questions' => 1,
            'is_active' => true,
            'builder_payload' => [
                'import_mode' => 'expert',
                'question_ids' => [$question->id],
                'is_expert' => true,
                'max_questions' => 100,
                'student_view_mode' => 'fixed',
                'admin_active' => true,
                'allowed_plan_types' => [PlanType::PREMIUM],
            ],
            'summary_payload' => [
                'is_expert' => true,
                'is_pyq' => false,
                'question_count' => 1,
                'max_questions' => 100,
                'student_view_mode' => 'fixed',
                'admin_active' => true,
                'allowed_plan_types' => [PlanType::PREMIUM],
                'mark_per_question' => 1,
                'negative_mark_enabled' => false,
                'negative_mark' => 0,
                'unselected_penalty' => 0,
            ],
        ]);

        TaxonomyMockQuestion::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'taxonomy_question_id' => $question->id,
            'position' => 1,
            'selection_meta' => ['source_type' => 'expert_fixed'],
        ]);

        $freeTitles = collect(
            $this->actingAs($freeStudent)
                ->getJson('/student-api/bootstrap')
                ->assertOk()
                ->json('ui.mock_center.full_mocks')
        )->pluck('title')->all();

        $this->assertNotContains('Premium Exclusive Expert Mock', $freeTitles);

        $this->actingAs($freeStudent)
            ->postJson("/student-api/mock-tests/{$mock->id}/start")
            ->assertStatus(422)
            ->assertJsonValidationErrors('mock');

        $premiumTitles = collect(
            $this->actingAs($premiumStudent)
                ->getJson('/student-api/bootstrap')
                ->assertOk()
                ->json('ui.mock_center.full_mocks')
        )->pluck('title')->all();

        $this->assertContains('Premium Exclusive Expert Mock', $premiumTitles);

        $this->actingAs($premiumStudent)
            ->postJson("/student-api/mock-tests/{$mock->id}/start")
            ->assertCreated();
    }

    public function test_expert_mock_multiple_uploads_stop_at_max_question_limit(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        [$exam, $category] = $this->createTaxonomyPath();
        $mock = $this->createExpertMock($admin, $exam, [
            'name' => 'Limited Expert Mock',
            'builder_payload' => [
                'import_mode' => 'expert',
                'question_ids' => [],
                'is_expert' => true,
                'max_questions' => 1,
                'student_view_mode' => 'fixed',
                'admin_active' => true,
                'allowed_plan_types' => PlanType::all(),
            ],
            'summary_payload' => [
                'is_expert' => true,
                'is_pyq' => false,
                'question_count' => 0,
                'max_questions' => 1,
                'student_view_mode' => 'fixed',
                'admin_active' => true,
                'allowed_plan_types' => PlanType::all(),
                'mark_per_question' => 1,
                'negative_mark_enabled' => false,
                'negative_mark' => 0,
                'unselected_penalty' => 0,
            ],
        ]);

        $firstPayload = json_encode([
            $this->importRow($exam, $category, 'First limited question', ['question_uid' => 'LIMIT-001']),
        ], JSON_THROW_ON_ERROR);

        $secondPayload = json_encode([
            $this->importRow($exam, $category, 'Second limited question', ['question_uid' => 'LIMIT-002']),
        ], JSON_THROW_ON_ERROR);

        $this->actingAs($admin)
            ->post(route('admin.taxonomy.mocks.questions.import.store', $mock), [
                'mock_title' => $mock->name,
                'duration_minutes' => 90,
                'mark_per_question' => 1,
                'negative_mark_enabled' => '0',
                'unselected_penalty' => 0,
                'comment' => 'First limited upload',
                'json_payload' => $firstPayload,
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->post(route('admin.taxonomy.mocks.questions.import.commit', $mock))
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->post(route('admin.taxonomy.mocks.questions.import.store', $mock), [
                'mock_title' => $mock->name,
                'duration_minutes' => 90,
                'mark_per_question' => 1,
                'negative_mark_enabled' => '0',
                'unselected_penalty' => 0,
                'comment' => 'Second limited upload',
                'json_payload' => $secondPayload,
            ])
            ->assertSessionHasErrors('json_payload');

        $mock->refresh();

        $this->assertSame(1, $mock->total_questions);
        $this->assertSame(1, $mock->mockQuestions()->count());
    }

    protected function createExpertMock(User $creator, TaxonomyExam $exam, array $overrides = []): TaxonomyMock
    {
        return TaxonomyMock::query()->create(array_merge([
            'taxonomy_exam_id' => $exam->id,
            'created_by' => $creator->id,
            'name' => 'Expert Mock',
            'slug' => 'expert-mock-'.uniqid(),
            'mock_type' => 'expert',
            'total_questions' => 0,
            'duration_minutes' => 90,
            'order_mode' => 'fixed',
            'comment' => null,
            'builder_payload' => ['import_mode' => 'expert', 'question_ids' => [], 'is_expert' => true, 'max_questions' => 100, 'student_view_mode' => 'fixed', 'admin_active' => true, 'allowed_plan_types' => PlanType::all()],
            'summary_payload' => ['is_expert' => true, 'is_pyq' => false, 'question_count' => 0, 'max_questions' => 100, 'student_view_mode' => 'fixed', 'admin_active' => true, 'allowed_plan_types' => PlanType::all(), 'mark_per_question' => 1, 'negative_mark_enabled' => false, 'negative_mark' => 0, 'unselected_penalty' => 0],
            'is_active' => false,
        ], $overrides));
    }

    /**
     * @return array<int, int>
     */
    protected function expectedRandomQuestionOrder(TaxonomyMock $mock, TaxonomyMockAttempt $attempt): array
    {
        return $mock->mockQuestions()
            ->orderBy('position')
            ->get()
            ->sortBy(fn (TaxonomyMockQuestion $mockQuestion) => hash('sha256', $attempt->id.'|'.$mockQuestion->taxonomy_question_id.'|'.$mockQuestion->position))
            ->pluck('taxonomy_question_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    protected function createQuestion(TaxonomyCategoryTopic $category, string $stem, array $overrides = []): TaxonomyQuestion
    {
        return TaxonomyQuestion::query()->create(array_merge([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => null,
            'question_text' => $stem.'?',
            'language' => 'bilingual',
            'difficulty' => 'medium',
            'source_name' => 'Seed Source',
            'is_pyq' => false,
            'pyq_year' => null,
            'payload' => [
                'question_text_en' => $stem.'?',
                'question_text_hi' => $stem.' hi?',
                'option_a_en' => 'Option A',
                'option_b_en' => 'Option B',
                'option_c_en' => 'Option C',
                'option_d_en' => 'Option D',
                'option_a_hi' => 'Option A hi',
                'option_b_hi' => 'Option B hi',
                'option_c_hi' => 'Option C hi',
                'option_d_hi' => 'Option D hi',
                'correct_option' => 'A',
                'explanation_en' => 'Explanation for '.$stem,
                'explanation_hi' => 'Explanation hi for '.$stem,
            ],
            'is_active' => true,
        ], $overrides));
    }

    protected function importRow(TaxonomyExam $exam, TaxonomyCategoryTopic $category, string $stem, array $overrides = []): array
    {
        return array_merge([
            'exam' => $exam->name,
            'subject' => 'General Awareness',
            'master_topic' => 'History',
            'category_topic' => 'Modern History',
            'category_slug' => $category->slug,
            'question_uid' => null,
            'question_text_en' => $stem.'?',
            'question_text_hi' => $stem.' hi?',
            'option_a_en' => 'Option A',
            'option_b_en' => 'Option B',
            'option_c_en' => 'Option C',
            'option_d_en' => 'Option D',
            'option_a_hi' => 'Option A hi',
            'option_b_hi' => 'Option B hi',
            'option_c_hi' => 'Option C hi',
            'option_d_hi' => 'Option D hi',
            'correct_option' => 'A',
            'explanation_en' => 'Explanation for '.$stem,
            'explanation_hi' => 'Explanation hi for '.$stem,
            'difficulty' => 'medium',
            'source' => 'Bulk Import Source',
            'tag' => 'expert-import',
            'is_active' => true,
        ], $overrides);
    }

    /**
     * @return array{0: TaxonomyExam, 1: TaxonomyCategoryTopic}
     */
    protected function createTaxonomyPath(): array
    {
        $exam = TaxonomyExam::query()->create([
            'name' => 'Sample Expert Exam',
            'slug' => 'sample-expert-exam',
            'description' => 'Sample',
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'General Awareness',
            'slug' => 'general-awareness',
            'description' => 'Sample',
            'is_active' => true,
        ]);

        $master = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'History',
            'slug' => 'history',
            'description' => 'Sample',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $master->id,
            'name' => 'Modern History',
            'slug' => 'modern-history',
            'description' => 'Sample',
            'pattern_description' => 'Sample',
            'sort_order' => 1,
            'is_uc' => false,
            'is_active' => true,
        ]);

        return [$exam, $category];
    }
}
