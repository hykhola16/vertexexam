<?php

namespace Tests\Feature;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaxonomyBulkPyqImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('scout.driver', null);
    }

    public function test_admin_can_import_questions_and_create_a_fixed_order_pyq_mock(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'Sample Exam',
            'slug' => 'sample-exam',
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

        $payload = json_encode([
            [
                'question_uid' => 'PYQ-001',
                'question_text_en' => 'Question one?',
                'question_text_hi' => '',
                'option_a_en' => 'A1',
                'option_b_en' => 'B1',
                'option_c_en' => 'C1',
                'option_d_en' => 'D1',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'correct_option' => 'B',
                'explanation_en' => '',
                'explanation_hi' => '',
                'category_slug' => $category->slug,
                'difficulty' => 'medium',
                'source' => 'Sample PYQ Paper',
                'tag' => 'pyq',
                'is_active' => true,
            ],
            [
                'question_uid' => 'PYQ-002',
                'question_text_en' => 'Question two?',
                'question_text_hi' => '',
                'option_a_en' => 'A2',
                'option_b_en' => 'B2',
                'option_c_en' => 'C2',
                'option_d_en' => 'D2',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'correct_option' => 'C',
                'explanation_en' => '',
                'explanation_hi' => '',
                'category_slug' => $category->slug,
                'difficulty' => 'hard',
                'source' => 'Sample PYQ Paper',
                'tag' => 'pyq',
                'is_active' => true,
            ],
        ], JSON_THROW_ON_ERROR);

        $response = $this
            ->actingAs($admin)
            ->from(route('admin.taxonomy.questions.bulk.index'))
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'pyq_with_mock',
                'mock_title' => 'Sample PYQ Mock',
                'duration_minutes' => 75,
                'mark_per_question' => 2,
                'negative_mark_enabled' => '1',
                'negative_mark' => 0.5,
                'unselected_penalty' => 1,
                'comment' => 'Fixed paper order.',
                'json_payload' => $payload,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.taxonomy.questions.bulk.index'));

        $this->assertDatabaseHas('taxonomy_questions', [
            'question_uid' => 'PYQ-001',
            'taxonomy_category_topic_id' => $category->id,
        ]);

        $this->assertDatabaseHas('taxonomy_questions', [
            'question_uid' => 'PYQ-002',
            'taxonomy_category_topic_id' => $category->id,
        ]);

        $mock = TaxonomyMock::query()->where('name', 'Sample PYQ Mock')->firstOrFail();

        $this->assertSame('pyq', $mock->mock_type);
        $this->assertSame('fixed', $mock->order_mode);
        $this->assertTrue((bool) data_get($mock->summary_payload, 'is_pyq'));
        $this->assertSame(2.0, (float) data_get($mock->summary_payload, 'mark_per_question'));
        $this->assertSame(0.5, (float) data_get($mock->summary_payload, 'negative_mark'));
        $this->assertSame(1.0, (float) data_get($mock->summary_payload, 'unselected_penalty'));
        $this->assertSame(2.0, (float) data_get($mock->meta, 'mark_per_question'));

        $orderedUids = TaxonomyQuestion::query()
            ->join('taxonomy_mock_questions', 'taxonomy_mock_questions.taxonomy_question_id', '=', 'taxonomy_questions.id')
            ->where('taxonomy_mock_questions.taxonomy_mock_id', $mock->id)
            ->orderBy('taxonomy_mock_questions.position')
            ->pluck('taxonomy_questions.question_uid')
            ->all();

        $this->assertSame(['PYQ-001', 'PYQ-002'], $orderedUids);
    }

    public function test_pyq_auto_mock_mode_requires_question_uid_for_every_row(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'Sample Exam',
            'slug' => 'sample-exam',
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

        $payload = json_encode([
            [
                'question_uid' => '',
                'question_text_en' => 'Question one?',
                'question_text_hi' => '',
                'option_a_en' => 'A1',
                'option_b_en' => 'B1',
                'option_c_en' => 'C1',
                'option_d_en' => 'D1',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'correct_option' => 'B',
                'explanation_en' => '',
                'explanation_hi' => '',
                'category_slug' => $category->slug,
                'difficulty' => 'medium',
                'source' => 'Sample PYQ Paper',
                'tag' => 'pyq',
                'is_active' => true,
            ],
        ], JSON_THROW_ON_ERROR);

        $response = $this
            ->actingAs($admin)
            ->from(route('admin.taxonomy.questions.bulk.index'))
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'pyq_with_mock',
                'mock_title' => 'Broken PYQ Mock',
                'duration_minutes' => 75,
                'mark_per_question' => 2,
                'negative_mark_enabled' => '0',
                'unselected_penalty' => 1,
                'comment' => 'Should fail.',
                'json_payload' => $payload,
            ]);

        $response
            ->assertSessionHasErrors('json_payload')
            ->assertRedirect(route('admin.taxonomy.questions.bulk.index'));

        $this->assertDatabaseCount('taxonomy_questions', 0);
        $this->assertDatabaseCount('taxonomy_mocks', 0);
    }

    public function test_bulk_question_import_rejects_batch_when_any_category_slug_does_not_match_taxonomy(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'Sample Exam',
            'slug' => 'sample-exam',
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

        $payload = json_encode([
            [
                'question_uid' => 'MATCH-001',
                'question_text_en' => 'Matched category question?',
                'question_text_hi' => '',
                'option_a_en' => 'A1',
                'option_b_en' => 'B1',
                'option_c_en' => 'C1',
                'option_d_en' => 'D1',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'correct_option' => 'A',
                'explanation_en' => '',
                'explanation_hi' => '',
                'category_slug' => $category->slug,
                'difficulty' => 'easy',
                'source' => 'Sample Import',
                'tag' => 'sample',
                'is_active' => true,
            ],
            [
                'question_uid' => 'MISMATCH-001',
                'question_text_en' => 'Wrong category question?',
                'question_text_hi' => '',
                'option_a_en' => 'A2',
                'option_b_en' => 'B2',
                'option_c_en' => 'C2',
                'option_d_en' => 'D2',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'correct_option' => 'B',
                'explanation_en' => '',
                'explanation_hi' => '',
                'category_slug' => 'does-not-exist',
                'difficulty' => 'medium',
                'source' => 'Sample Import',
                'tag' => 'sample',
                'is_active' => true,
            ],
        ], JSON_THROW_ON_ERROR);

        $response = $this
            ->actingAs($admin)
            ->from(route('admin.taxonomy.questions.bulk.index'))
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'questions_only',
                'json_payload' => $payload,
            ]);

        $response
            ->assertSessionHasErrors('json_payload')
            ->assertRedirect(route('admin.taxonomy.questions.bulk.index'));

        $this->assertStringContainsString(
            'These category slugs do not exist in Taxonomy V2: does-not-exist',
            session('errors')->first('json_payload')
        );

        $this->assertDatabaseCount('taxonomy_questions', 0);
        $this->assertDatabaseMissing('taxonomy_questions', [
            'question_uid' => 'MATCH-001',
        ]);
    }
}
