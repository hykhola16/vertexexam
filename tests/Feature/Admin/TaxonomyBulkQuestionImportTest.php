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

    public function test_preview_shows_partial_results_and_commit_imports_only_valid_rows(): void
    {
        $admin = $this->admin();

        $payload = json_encode([
            [
                'question_uid' => 'SCI-001',
                'exam' => 'SSC CGL',
                'subject' => 'General Science',
                'master_topic' => 'Biology',
                'category_topic' => 'Cell Structure',
                'question_text_en' => 'Which organelle is the powerhouse of the cell?',
                'question_text_hi' => 'कोशिका का पावरहाउस किस अंगक को कहा जाता है?',
                'option_a_en' => 'Nucleus',
                'option_b_en' => 'Mitochondria',
                'option_c_en' => 'Ribosome',
                'option_d_en' => 'Golgi body',
                'option_a_hi' => 'नाभिक',
                'option_b_hi' => 'माइटोकॉन्ड्रिया',
                'option_c_hi' => 'राइबोसोम',
                'option_d_hi' => 'गोल्जी बॉडी',
                'correct_option' => 'B',
                'explanation_en' => 'Mitochondria release usable energy.',
                'explanation_hi' => 'माइटोकॉन्ड्रिया उपयोगी ऊर्जा बनाते हैं।',
                'difficulty' => 'easy',
                'source' => 'Editorial',
                'tag' => 'bio',
                'is_active' => true,
            ],
            [
                'question_uid' => 'SCI-001-DUP',
                'exam' => 'SSC CGL',
                'subject' => 'General Science',
                'master_topic' => 'Biology',
                'category_topic' => 'Cell Structure',
                'question_text_en' => 'Which organelle is the powerhouse of the cell?',
                'question_text_hi' => 'कोशिका का पावरहाउस किस अंगक को कहा जाता है?',
                'option_a_en' => 'Nucleus',
                'option_b_en' => 'Mitochondria',
                'option_c_en' => 'Ribosome',
                'option_d_en' => 'Golgi body',
                'option_a_hi' => 'नाभिक',
                'option_b_hi' => 'माइटोकॉन्ड्रिया',
                'option_c_hi' => 'राइबोसोम',
                'option_d_hi' => 'गोल्जी बॉडी',
                'correct_option' => 'B',
                'explanation_en' => 'Mitochondria release usable energy.',
                'explanation_hi' => 'माइटोकॉन्ड्रिया उपयोगी ऊर्जा बनाते हैं।',
                'difficulty' => 'easy',
                'source' => 'Editorial',
                'tag' => 'bio',
                'is_active' => true,
            ],
            [
                'question_uid' => 'ENG-001',
                'exam' => 'SSC CGL',
                'subject' => 'English',
                'master_topic' => 'Grammar',
                'category_topic' => 'Parts of Speech',
                'question_text_en' => 'Choose the noun in the sentence.',
                'question_text_hi' => 'वाक्य में संज्ञा चुनिए।',
                'option_a_en' => 'Run',
                'option_b_en' => 'School',
                'option_c_en' => 'Quickly',
                'option_d_en' => 'Blue',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'correct_option' => 'B',
                'explanation_en' => 'School is a noun.',
                'explanation_hi' => '',
                'difficulty' => 'medium',
                'source' => 'Editorial',
                'tag' => 'eng',
                'is_active' => true,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $response = $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'questions_only',
                'json_payload' => $payload,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.taxonomy.questions.bulk.index'));

        $preview = session('admin.taxonomy.questions.bulk.preview');

        $this->assertSame(3, data_get($preview, 'summary.total'));
        $this->assertSame(1, data_get($preview, 'summary.ready'));
        $this->assertSame(1, data_get($preview, 'summary.duplicates'));
        $this->assertSame(1, data_get($preview, 'summary.errors'));
        $this->assertDatabaseCount('taxonomy_questions', 0);

        $commitResponse = $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.commit'));

        $commitResponse
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.taxonomy.questions.bulk.index'));

        $this->assertDatabaseHas('taxonomy_exams', ['name' => 'SSC CGL']);
        $this->assertDatabaseHas('taxonomy_subjects', ['name' => 'General Science']);
        $this->assertDatabaseHas('taxonomy_master_topics', ['name' => 'Biology']);
        $this->assertDatabaseHas('taxonomy_category_topics', ['name' => 'Cell Structure']);
        $this->assertDatabaseCount('taxonomy_questions', 1);
        $this->assertDatabaseHas('taxonomy_questions', [
            'question_uid' => 'SCI-001',
            'language' => 'bilingual',
        ]);
    }

    public function test_commit_still_succeeds_when_search_sync_is_unavailable(): void
    {
        config()->set('scout.driver', 'meilisearch');
        config()->set('scout.queue', false);
        config()->set('scout.meilisearch.host', 'http://127.0.0.1:65500');

        $admin = $this->admin();

        $payload = json_encode([
            [
                'question_uid' => 'ENG-SAFE-001',
                'exam' => 'SSC CGL',
                'subject' => 'English',
                'master_topic' => 'Grammar',
                'category_topic' => 'Parts of Speech',
                'question_text_en' => 'Choose the noun in the sentence.',
                'question_text_hi' => '',
                'option_a_en' => 'Run',
                'option_b_en' => 'School',
                'option_c_en' => 'Quickly',
                'option_d_en' => 'Blue',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'correct_option' => 'B',
                'explanation_en' => 'School is a noun.',
                'explanation_hi' => '',
                'difficulty' => 'easy',
                'source' => 'Unit Test',
                'tag' => 'eng',
                'is_active' => true,
            ],
        ], JSON_THROW_ON_ERROR);

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'questions_only',
                'json_payload' => $payload,
            ])
            ->assertSessionHasNoErrors();

        $response = $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.commit'));

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.taxonomy.questions.bulk.index'))
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'search index sync is unavailable right now'));

        $this->assertDatabaseHas('taxonomy_questions', [
            'question_uid' => 'ENG-SAFE-001',
            'language' => 'english',
        ]);
    }

    public function test_preview_enforces_subject_language_rules(): void
    {
        $admin = $this->admin();

        $payload = json_encode([
            [
                'question_uid' => 'ENG-001',
                'exam' => 'SSC CGL',
                'subject' => 'English',
                'master_topic' => 'Grammar',
                'category_topic' => 'Parts of Speech',
                'question_text_en' => 'Choose the noun.',
                'question_text_hi' => 'संज्ञा चुनिए।',
                'option_a_en' => 'Run',
                'option_b_en' => 'School',
                'option_c_en' => 'Quickly',
                'option_d_en' => 'Blue',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'correct_option' => 'B',
                'explanation_en' => 'School is a noun.',
                'explanation_hi' => '',
                'difficulty' => 'easy',
                'source' => 'Unit Test',
                'tag' => 'eng',
                'is_active' => true,
            ],
            [
                'question_uid' => 'HIN-001',
                'exam' => 'SSC CGL',
                'subject' => 'Hindi',
                'master_topic' => 'Vyakaran',
                'category_topic' => 'Sangya',
                'question_text_en' => 'Select the noun.',
                'question_text_hi' => 'संज्ञा चुनिए।',
                'option_a_en' => '',
                'option_b_en' => '',
                'option_c_en' => '',
                'option_d_en' => '',
                'option_a_hi' => 'चलना',
                'option_b_hi' => 'विद्यालय',
                'option_c_hi' => 'तेजी से',
                'option_d_hi' => 'नीला',
                'correct_option' => 'B',
                'explanation_en' => '',
                'explanation_hi' => 'विद्यालय संज्ञा है।',
                'difficulty' => 'easy',
                'source' => 'Unit Test',
                'tag' => 'hin',
                'is_active' => true,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'questions_only',
                'json_payload' => $payload,
            ])
            ->assertSessionHasNoErrors();

        $preview = session('admin.taxonomy.questions.bulk.preview');
        $rows = data_get($preview, 'rows', []);

        $this->assertSame('error', $rows[0]['status']);
        $this->assertSame('error', $rows[1]['status']);
        $this->assertNotEmpty($rows[0]['errors']);
        $this->assertNotEmpty($rows[1]['errors']);
    }

    public function test_preview_row_can_be_updated_and_deleted_before_commit(): void
    {
        $admin = $this->admin();

        $payload = json_encode([
            [
                'question_uid' => 'SCI-002',
                'exam' => 'SSC CGL',
                'subject' => 'General Science',
                'master_topic' => 'Physics',
                'category_topic' => 'Motion',
                'question_text_en' => 'What is velocity?',
                'question_text_hi' => '',
                'option_a_en' => 'Distance',
                'option_b_en' => 'Speed with direction',
                'option_c_en' => 'Mass',
                'option_d_en' => 'Force',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'correct_option' => 'B',
                'explanation_en' => 'Velocity is speed with direction.',
                'explanation_hi' => '',
                'difficulty' => 'easy',
                'source' => 'Unit Test',
                'tag' => 'physics',
                'is_active' => true,
            ],
        ], JSON_THROW_ON_ERROR);

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'questions_only',
                'json_payload' => $payload,
            ])
            ->assertSessionHasNoErrors();

        $preview = session('admin.taxonomy.questions.bulk.preview');
        $this->assertSame(1, data_get($preview, 'summary.errors'));

        $this
            ->actingAs($admin)
            ->put(route('admin.taxonomy.questions.bulk.preview.update', 0), [
                'question_uid' => 'SCI-002',
                'exam' => 'SSC CGL',
                'exam_slug' => '',
                'subject' => 'General Science',
                'subject_slug' => '',
                'master_topic' => 'Physics',
                'master_topic_slug' => '',
                'category_topic' => 'Motion',
                'category_slug' => '',
                'question_text_en' => 'What is velocity?',
                'question_text_hi' => 'वेग क्या है?',
                'option_a_en' => 'Distance',
                'option_b_en' => 'Speed with direction',
                'option_c_en' => 'Mass',
                'option_d_en' => 'Force',
                'option_a_hi' => 'दूरी',
                'option_b_hi' => 'दिशा सहित चाल',
                'option_c_hi' => 'द्रव्यमान',
                'option_d_hi' => 'बल',
                'correct_option' => 'B',
                'explanation_en' => 'Velocity is speed with direction.',
                'explanation_hi' => 'वेग दिशा सहित चाल है।',
                'difficulty' => 'easy',
                'source' => 'Unit Test',
                'tag' => 'physics',
                'is_active' => 'true',
            ])
            ->assertSessionHasNoErrors();

        $updatedPreview = session('admin.taxonomy.questions.bulk.preview');
        $this->assertSame(1, data_get($updatedPreview, 'summary.ready'));
        $this->assertSame(0, data_get($updatedPreview, 'summary.errors'));

        $this
            ->actingAs($admin)
            ->delete(route('admin.taxonomy.questions.bulk.preview.destroy', 0))
            ->assertSessionHasNoErrors();

        $this->assertNull(session('admin.taxonomy.questions.bulk.preview'));
    }

    public function test_csv_preview_and_commit_support_exam_wise_schema(): void
    {
        $admin = $this->admin();
        $csv = implode("\n", [
            'question_uid,exam,exam_slug,subject,subject_slug,master_topic,master_topic_slug,category_topic,category_slug,question_text_en,question_text_hi,option_a_en,option_b_en,option_c_en,option_d_en,option_e_en,option_a_hi,option_b_hi,option_c_hi,option_d_hi,option_e_hi,correct_option,explanation_en,explanation_hi,difficulty,source,tag,is_active',
            'ENG-002,"SSC CGL","","English","","Vocabulary","","Synonyms","","Choose the synonym of happy.","","Joyful","Sad","Angry","Tired","","","","","","","A","Joyful means happy.","","easy","CSV Import","english","true"',
        ]);

        $file = UploadedFile::fake()->createWithContent('taxonomy-questions.csv', $csv);

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'questions_only',
                'payload_file' => $file,
            ])
            ->assertSessionHasNoErrors();

        $preview = session('admin.taxonomy.questions.bulk.preview');
        $this->assertSame(1, data_get($preview, 'summary.ready'));

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.commit'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('taxonomy_questions', [
            'question_uid' => 'ENG-002',
            'language' => 'english',
        ]);
    }

    protected function admin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
    }
}
