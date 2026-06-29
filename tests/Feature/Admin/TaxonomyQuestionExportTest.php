<?php

namespace Tests\Feature\Admin;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class TaxonomyQuestionExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.url', 'http://localhost');
        config()->set('scout.driver', null);
        url()->forceRootUrl('http://localhost');
    }

    public function test_admin_can_export_filtered_questions_as_excel_readable_file(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        [$scienceCategory, $englishCategory] = $this->seedQuestionTree();

        TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $scienceCategory->id,
            'question_uid' => 'SCI-EXP-001',
            'question_text' => 'What is force?',
            'language' => 'bilingual',
            'difficulty' => 'easy',
            'source_name' => 'Physics Book',
            'payload' => [
                'question_text_en' => 'What is force?',
                'question_text_hi' => 'Bal kya hai?',
                'option_a_en' => 'Push or pull',
                'option_b_en' => 'Energy',
                'option_c_en' => 'Light',
                'option_d_en' => 'Sound',
                'option_a_hi' => 'Dhakka ya khinchav',
                'option_b_hi' => 'Urja',
                'option_c_hi' => 'Prakash',
                'option_d_hi' => 'Dhwani',
                'correct_option' => 'A',
                'explanation_en' => 'Force is a push or pull.',
                'explanation_hi' => 'Bal dhakka ya khinchav hai.',
                'tag' => 'physics',
            ],
            'is_active' => true,
        ]);

        TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $englishCategory->id,
            'question_uid' => 'ENG-EXP-001',
            'question_text' => 'Choose the synonym.',
            'language' => 'english',
            'difficulty' => 'medium',
            'source_name' => 'English Book',
            'payload' => [
                'question_text_en' => 'Choose the synonym.',
                'option_a_en' => 'Happy',
                'option_b_en' => 'Joyful',
                'option_c_en' => 'Angry',
                'option_d_en' => 'Weak',
                'correct_option' => 'B',
                'explanation_en' => 'Joyful is a synonym of happy.',
                'tag' => 'vocab',
            ],
            'is_active' => true,
        ]);

        $response = $this
            ->actingAs($admin)
            ->get(route('admin.taxonomy.questions.export.excel', [
                'subject_id' => $scienceCategory->masterTopic->subject->id,
            ]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $sheetXml = $this->extractSheetXmlFromWorkbook($response->streamedContent(), 'taxonomy-export-');

        $this->assertStringContainsString('SCI-EXP-001', $sheetXml);
        $this->assertStringContainsString('What is force?', $sheetXml);
        $this->assertStringNotContainsString('ENG-EXP-001', $sheetXml);
        $this->assertStringContainsString('General Science', $sheetXml);
        $this->assertStringContainsString('is_pyq', $sheetXml);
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

    /**
     * @return array{0:TaxonomyCategoryTopic,1:TaxonomyCategoryTopic}
     */
    protected function seedQuestionTree(): array
    {
        $exam = TaxonomyExam::query()->create([
            'name' => 'SSC CGL',
            'slug' => 'ssc-cgl',
            'is_active' => true,
        ]);

        $scienceSubject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'General Science',
            'slug' => 'general-science',
            'is_active' => true,
        ]);

        $scienceMaster = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $scienceSubject->id,
            'name' => 'Physics',
            'slug' => 'physics',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $scienceCategory = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $scienceMaster->id,
            'name' => 'Force',
            'slug' => 'force',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $englishSubject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'English',
            'slug' => 'english',
            'is_active' => true,
        ]);

        $englishMaster = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $englishSubject->id,
            'name' => 'Vocabulary',
            'slug' => 'vocabulary',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $englishCategory = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $englishMaster->id,
            'name' => 'Synonyms',
            'slug' => 'synonyms',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [
            $scienceCategory->fresh('masterTopic.subject'),
            $englishCategory->fresh('masterTopic.subject'),
        ];
    }
}
