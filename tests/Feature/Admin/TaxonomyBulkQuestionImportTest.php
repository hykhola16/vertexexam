<?php

namespace Tests\Feature\Admin;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TaxonomyBulkQuestionImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_import_accepts_optional_language_fields_and_normalizes_format_fields(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
        $category = $this->createCategory();

        $payload = json_encode([
            [
                'question_text_en' => 'Sample question',
                'question_text_hi' => '',
                'option_a_en' => 'same option',
                'option_b_en' => 'Second option',
                'option_c_en' => '',
                'option_d_en' => '',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => 'तीसरा विकल्प',
                'option_d_hi' => '',
                'correct_option' => 'b',
                'explanation_en' => '',
                'explanation_hi' => '',
                'category_slug' => $category->slug,
                'difficulty' => 'MeDIum',
                'source' => 'Unit test',
                'tag' => 'demo',
                'is_active' => true,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $response = $this
            ->actingAs($admin)
            ->from(route('admin.taxonomy.questions.bulk.index'))
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'questions_only',
                'json_payload' => $payload,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.taxonomy.questions.bulk.index'));

        $question = TaxonomyQuestion::query()->sole();

        $this->assertSame('Sample question', $question->question_text);
        $this->assertSame('bilingual', $question->language);
        $this->assertSame('medium', $question->difficulty);
        $this->assertTrue($question->is_active);
        $this->assertSame('B', $question->payload['correct_option']);
        $this->assertNull($question->payload['question_text_hi']);
        $this->assertNull($question->payload['option_c_en']);
        $this->assertSame('तीसरा विकल्प', $question->payload['option_c_hi']);
    }

    public function test_bulk_import_accepts_yes_string_for_is_active_and_converts_it_to_true(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
        $category = $this->createCategory();

        $payload = json_encode([
            [
                'question_text_en' => 'Sample question',
                'correct_option' => 'a',
                'category_slug' => $category->slug,
                'difficulty' => 'easy',
                'source' => 'Unit test',
                'tag' => '',
                'is_active' => 'yes',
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
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.taxonomy.questions.bulk.index'));

        $question = TaxonomyQuestion::query()->latest('id')->firstOrFail();

        $this->assertTrue($question->is_active);
        $this->assertTrue($question->payload['is_active']);
    }

    public function test_bulk_import_rejects_other_string_is_active_values(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
        $category = $this->createCategory();

        $payload = json_encode([
            [
                'question_text_en' => 'Sample question',
                'correct_option' => 'a',
                'category_slug' => $category->slug,
                'difficulty' => 'easy',
                'source' => 'Unit test',
                'tag' => '',
                'is_active' => 'no',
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
            ->assertRedirect(route('admin.taxonomy.questions.bulk.index'))
            ->assertSessionHasErrors('json_payload');
    }

    public function test_bulk_import_accepts_csv_upload_using_same_schema_columns(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
        $category = $this->createCategory();

        $csv = implode("\n", [
            'question_uid,question_text_en,question_text_hi,option_a_en,option_b_en,option_c_en,option_d_en,option_a_hi,option_b_hi,option_c_hi,option_d_hi,correct_option,explanation_en,explanation_hi,category_slug,difficulty,source,tag,is_active',
            'CSV-001,"CSV sample question","","Option A","Option B","Option C","Option D","","","","",a,"","","'.$category->slug.'",easy,"CSV Unit Test",bulk,yes',
        ]);

        $file = UploadedFile::fake()->createWithContent('taxonomy-questions.csv', $csv);

        $response = $this
            ->actingAs($admin)
            ->from(route('admin.taxonomy.questions.bulk.index'))
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'questions_only',
                'payload_file' => $file,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.taxonomy.questions.bulk.index'));

        $question = TaxonomyQuestion::query()->sole();

        $this->assertSame('CSV-001', $question->question_uid);
        $this->assertSame('CSV sample question', $question->question_text);
        $this->assertSame('english', $question->language);
        $this->assertSame('A', $question->payload['correct_option']);
        $this->assertTrue($question->is_active);
    }

    protected function createCategory(): TaxonomyCategoryTopic
    {
        $exam = TaxonomyExam::query()->create([
            'name' => 'English Exam',
            'slug' => 'english-exam',
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'English',
            'slug' => 'english',
            'is_active' => true,
        ]);

        $master = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Vocabulary',
            'slug' => 'vocabulary',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $master->id,
            'name' => 'Spelling',
            'slug' => 'english-vocab-spelling-'.uniqid(),
            'sort_order' => 1,
            'is_active' => true,
        ]);
    }
}
