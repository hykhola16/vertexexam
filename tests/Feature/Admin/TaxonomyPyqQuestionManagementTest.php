<?php

namespace Tests\Feature\Admin;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Services\MockService;
use App\Services\TaxonomyQuestionDiagramService;
use Tests\TestCase;
use ZipArchive;

class TaxonomyPyqQuestionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.url', 'http://localhost');
        config()->set('scout.driver', null);
        url()->forceRootUrl('http://localhost');
    }

    public function test_admin_can_create_and_update_pyq_question_from_question_workspace(): void
    {
        $admin = $this->admin();
        $category = $this->seedQuestionTree();

        $createResponse = $this->actingAs($admin)->post(route('admin.taxonomy.questions.store'), [
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'PYQ-MANUAL-001',
            'question_text' => 'Who led the revolt?',
            'language' => 'english',
            'difficulty' => 'medium',
            'source_name' => 'HSSC Group D Previous Paper',
            'is_pyq' => '1',
            'pyq_year' => '2022',
            'payload' => json_encode([
                'question_text_en' => 'Who led the revolt?',
                'option_a_en' => 'A',
                'option_b_en' => 'B',
                'option_c_en' => 'C',
                'option_d_en' => 'D',
                'correct_option' => 'A',
            ], JSON_THROW_ON_ERROR),
            'is_active' => '1',
        ]);

        $createResponse->assertRedirect(route('admin.taxonomy.questions.index', [
            'category_topic_id' => $category->id,
        ]));

        $question = TaxonomyQuestion::query()->where('question_uid', 'PYQ-MANUAL-001')->firstOrFail();
        $this->assertTrue((bool) $question->is_pyq);
        $this->assertSame(2022, $question->pyq_year);

        $updateResponse = $this->actingAs($admin)->put(route('admin.taxonomy.questions.update', $question), [
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'PYQ-MANUAL-001',
            'question_text' => 'Who led the revolt? (updated)',
            'language' => 'english',
            'difficulty' => 'hard',
            'source_name' => 'Editorial Rewrite',
            'payload' => json_encode([
                'question_text_en' => 'Who led the revolt? (updated)',
                'option_a_en' => 'A',
                'option_b_en' => 'B',
                'option_c_en' => 'C',
                'option_d_en' => 'D',
                'correct_option' => 'B',
            ], JSON_THROW_ON_ERROR),
            'is_active' => '1',
        ]);

        $updateResponse->assertRedirect(route('admin.taxonomy.questions.index', [
            'category_topic_id' => $category->id,
        ]));

        $question->refresh();
        $this->assertFalse((bool) $question->is_pyq);
        $this->assertNull($question->pyq_year);
    }

    public function test_admin_can_filter_pyq_questions_in_question_workspace_and_export_contains_pyq_columns(): void
    {
        $admin = $this->admin();
        [$pyqCategory, $regularCategory] = $this->seedTwoCategories();

        TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $pyqCategory->id,
            'question_uid' => 'PYQ-FLT-001',
            'question_text' => 'PYQ question text',
            'language' => 'english',
            'difficulty' => 'easy',
            'source_name' => 'PYQ Source',
            'is_pyq' => true,
            'pyq_year' => 2021,
            'payload' => [
                'question_text_en' => 'PYQ question text',
                'option_a_en' => 'A',
                'option_b_en' => 'B',
                'option_c_en' => 'C',
                'option_d_en' => 'D',
                'correct_option' => 'A',
            ],
            'is_active' => true,
        ]);

        TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $regularCategory->id,
            'question_uid' => 'REG-FLT-001',
            'question_text' => 'Regular question text',
            'language' => 'english',
            'difficulty' => 'easy',
            'source_name' => 'Regular Source',
            'is_pyq' => false,
            'pyq_year' => null,
            'payload' => [
                'question_text_en' => 'Regular question text',
                'option_a_en' => 'A',
                'option_b_en' => 'B',
                'option_c_en' => 'C',
                'option_d_en' => 'D',
                'correct_option' => 'A',
            ],
            'is_active' => true,
        ]);

        $indexResponse = $this->actingAs($admin)->get(route('admin.taxonomy.questions.index', [
            'question_type' => 'pyq',
        ]));

        $indexResponse->assertOk();
        $indexResponse->assertSee('PYQ-FLT-001');
        $indexResponse->assertDontSee('REG-FLT-001');
        $indexResponse->assertSee('PYQ');
        $indexResponse->assertSee('2021');

        $exportResponse = $this->actingAs($admin)->get(route('admin.taxonomy.questions.export.excel', [
            'question_type' => 'pyq',
        ]));

        $exportResponse->assertOk();
        $exportResponse->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $sheetXml = $this->extractSheetXmlFromWorkbook($exportResponse->streamedContent(), 'pyq-export-');

        $this->assertStringContainsString('is_pyq', $sheetXml);
        $this->assertStringContainsString('pyq_year', $sheetXml);
        $this->assertStringContainsString('PYQ-FLT-001', $sheetXml);
        $this->assertStringContainsString('2021', $sheetXml);
        $this->assertStringContainsString('Yes', $sheetXml);
        $this->assertStringNotContainsString('REG-FLT-001', $sheetXml);
    }

    public function test_pyq_question_diagram_is_present_in_mock_runner_payload(): void
    {
        Storage::fake('public');

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'preferred_language' => 'english',
        ]);

        $category = $this->seedQuestionTree();
        $diagram = app(TaxonomyQuestionDiagramService::class)->storeUploadedDiagram(
            UploadedFile::fake()->image('pyq-diagram.png', 1800, 1200)
        );

        $question = TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'PYQ-DIAGRAM-001',
            'question_text' => 'Identify the symbol in this PYQ diagram.',
            'language' => 'english',
            'difficulty' => 'medium',
            'source_name' => 'PYQ Diagram Source',
            'is_pyq' => true,
            'pyq_year' => 2020,
            'payload' => array_merge([
                'question_text_en' => 'Identify the symbol in this PYQ diagram.',
                'option_a_en' => 'A',
                'option_b_en' => 'B',
                'option_c_en' => 'C',
                'option_d_en' => 'D',
                'correct_option' => 'A',
            ], $diagram),
            'is_active' => true,
        ]);

        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $category->masterTopic->subject->exam->id,
            'name' => 'PYQ Diagram Mock',
            'slug' => 'pyq-diagram-mock',
            'mock_type' => 'pyq',
            'total_questions' => 1,
            'duration_minutes' => 30,
            'order_mode' => 'fixed',
            'builder_payload' => ['import_mode' => 'pyq'],
            'summary_payload' => ['is_pyq' => true, 'mark_per_question' => 1, 'negative_mark_enabled' => false, 'negative_mark' => 0, 'unselected_penalty' => 0],
            'is_active' => true,
        ]);

        TaxonomyMockQuestion::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'taxonomy_question_id' => $question->id,
            'position' => 1,
            'selection_meta' => ['source_type' => 'pyq_fixed'],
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
        $serializedQuestion = data_get($payload, 'answers.0.question');

        $this->assertNotNull($serializedQuestion);
        $this->assertTrue((bool) data_get($serializedQuestion, 'metadata.is_pyq'));
        $this->assertSame(2020, data_get($serializedQuestion, 'metadata.pyq_year'));
        $this->assertNotNull(data_get($serializedQuestion, 'diagram.url'));
        $this->assertSame((int) data_get($question->payload, 'diagram_width'), data_get($serializedQuestion, 'diagram.width'));
    }

    protected function admin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    protected function extractSheetXmlFromWorkbook(string $content, string $prefix): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), $prefix);
        file_put_contents($tmpFile, $content);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmpFile));
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($tmpFile);

        $this->assertIsString($sheetXml);

        return $sheetXml;
    }

    protected function seedQuestionTree(): TaxonomyCategoryTopic
    {
        $exam = TaxonomyExam::query()->create([
            'name' => 'HSSC CET',
            'slug' => 'hssc-cet',
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'History',
            'slug' => 'history',
            'is_active' => true,
        ]);

        $masterTopic = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Modern India',
            'slug' => 'modern-india',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterTopic->id,
            'name' => 'Revolt of 1857',
            'slug' => 'revolt-of-1857',
            'sort_order' => 1,
            'is_active' => true,
        ]);
    }

    /**
     * @return array{0:TaxonomyCategoryTopic,1:TaxonomyCategoryTopic}
     */
    protected function seedTwoCategories(): array
    {
        $first = $this->seedQuestionTree();

        $secondExam = TaxonomyExam::query()->create([
            'name' => 'SSC CGL',
            'slug' => 'ssc-cgl-extra',
            'is_active' => true,
        ]);

        $secondSubject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $secondExam->id,
            'name' => 'Polity',
            'slug' => 'polity',
            'is_active' => true,
        ]);

        $secondMaster = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $secondSubject->id,
            'name' => 'Constitution',
            'slug' => 'constitution',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $second = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $secondMaster->id,
            'name' => 'Fundamental Rights',
            'slug' => 'fundamental-rights',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$first, $second];
    }
}
