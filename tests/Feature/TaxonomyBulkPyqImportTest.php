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

    protected function bulkPreview(string $sessionKey = 'admin.taxonomy.questions.bulk.preview'): ?array
    {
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

    public function test_admin_can_preview_and_commit_pyq_import_with_fixed_order_mock(): void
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
                'exam' => 'Sample Exam',
                'subject' => 'General Awareness',
                'master_topic' => 'History',
                'category_topic' => 'Modern History',
                'category_slug' => $category->slug,
                'question_text_en' => 'Question one?',
                'question_text_hi' => 'प्रश्न एक?',
                'option_a_en' => 'A1',
                'option_b_en' => 'B1',
                'option_c_en' => 'C1',
                'option_d_en' => 'D1',
                'option_a_hi' => 'अ1',
                'option_b_hi' => 'ब1',
                'option_c_hi' => 'स1',
                'option_d_hi' => 'द1',
                'correct_option' => 'B',
                'explanation_en' => 'Answer is B.',
                'explanation_hi' => 'उत्तर B है।',
                'difficulty' => 'medium',
                'source' => 'Sample PYQ Paper',
                'tag' => 'pyq',
                'is_active' => true,
            ],
            [
                'question_uid' => 'PYQ-002',
                'exam' => 'Sample Exam',
                'subject' => 'General Awareness',
                'master_topic' => 'History',
                'category_topic' => 'Modern History',
                'category_slug' => $category->slug,
                'question_text_en' => 'Question two?',
                'question_text_hi' => 'प्रश्न दो?',
                'option_a_en' => 'A2',
                'option_b_en' => 'B2',
                'option_c_en' => 'C2',
                'option_d_en' => 'D2',
                'option_a_hi' => 'अ2',
                'option_b_hi' => 'ब2',
                'option_c_hi' => 'स2',
                'option_d_hi' => 'द2',
                'correct_option' => 'C',
                'explanation_en' => 'Answer is C.',
                'explanation_hi' => 'उत्तर C है।',
                'difficulty' => 'hard',
                'source' => 'Sample PYQ Paper',
                'tag' => 'pyq',
                'is_active' => true,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $this
            ->actingAs($admin)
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
            ])
            ->assertSessionHasNoErrors();

        $preview = $this->bulkPreview();
        $this->assertSame(2, data_get($preview, 'summary.ready'));
        $this->assertTrue((bool) data_get($preview, 'can_commit'));

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.commit'))
            ->assertSessionHasNoErrors();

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
        $this->assertSame(2, TaxonomyQuestion::query()->where('is_pyq', true)->count());
    }

    public function test_pyq_preview_blocks_commit_when_valid_rows_are_missing_question_uid(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $payload = json_encode([
            [
                'question_uid' => '',
                'exam' => 'Sample Exam',
                'subject' => 'General Awareness',
                'master_topic' => 'History',
                'category_topic' => 'Modern History',
                'question_text_en' => 'Question one?',
                'question_text_hi' => 'प्रश्न एक?',
                'option_a_en' => 'A1',
                'option_b_en' => 'B1',
                'option_c_en' => 'C1',
                'option_d_en' => 'D1',
                'option_a_hi' => 'अ1',
                'option_b_hi' => 'ब1',
                'option_c_hi' => 'स1',
                'option_d_hi' => 'द1',
                'correct_option' => 'B',
                'explanation_en' => 'Answer is B.',
                'explanation_hi' => 'उत्तर B है।',
                'difficulty' => 'medium',
                'source' => 'Sample PYQ Paper',
                'tag' => 'pyq',
                'is_active' => true,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'pyq_with_mock',
                'mock_title' => 'Broken PYQ Mock',
                'duration_minutes' => 75,
                'mark_per_question' => 2,
                'negative_mark_enabled' => '0',
                'unselected_penalty' => 1,
                'comment' => 'Should fail.',
                'json_payload' => $payload,
            ])
            ->assertSessionHasNoErrors();

        $preview = $this->bulkPreview();

        $this->assertFalse((bool) data_get($preview, 'can_commit'));
        $this->assertNotEmpty(data_get($preview, 'global_errors', []));
        $this->assertDatabaseCount('taxonomy_questions', 0);
        $this->assertDatabaseCount('taxonomy_mocks', 0);
    }
}
