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

        $preview = $this->bulkPreview();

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

        $preview = $this->bulkPreview();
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

        $preview = $this->bulkPreview();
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

        $updatedPreview = $this->bulkPreview();
        $this->assertSame(1, data_get($updatedPreview, 'summary.ready'));
        $this->assertSame(0, data_get($updatedPreview, 'summary.errors'));

        $this
            ->actingAs($admin)
            ->delete(route('admin.taxonomy.questions.bulk.preview.destroy', 0))
            ->assertSessionHasNoErrors();

        $this->assertNull($this->bulkPreview());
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

        $preview = $this->bulkPreview();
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

    public function test_duplicate_question_uid_updates_existing_row_instead_of_skipping_it(): void
    {
        $admin = $this->admin();
        [$scienceCategory, ] = $this->seedQuestionTree();

        TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $scienceCategory->id,
            'question_uid' => 'SCI-UPSERT-001',
            'question_text' => 'Which organelle is the powerhouse of the cell?',
            'language' => 'bilingual',
            'difficulty' => 'easy',
            'source_name' => 'Original Source',
            'payload' => [
                'question_text_en' => 'Which organelle is the powerhouse of the cell?',
                'question_text_hi' => 'कोशिका का पावरहाउस किसे कहते हैं?',
                'option_a_en' => 'Nucleus',
                'option_b_en' => 'Mitochondria',
                'option_c_en' => 'Ribosome',
                'option_d_en' => 'Golgi body',
                'option_a_hi' => 'नाभिक',
                'option_b_hi' => 'माइटोकॉन्ड्रिया',
                'option_c_hi' => 'राइबोसोम',
                'option_d_hi' => 'गोल्जी बॉडी',
                'correct_option' => 'B',
                'explanation_en' => 'Original explanation.',
                'explanation_hi' => 'मूल व्याख्या।',
                'tag' => 'bio',
            ],
            'is_active' => true,
        ]);

        $csv = implode("\n", [
            'question_uid,exam,exam_slug,subject,subject_slug,master_topic,master_topic_slug,category_topic,category_slug,question_text_en,question_text_hi,option_a_en,option_b_en,option_c_en,option_d_en,option_e_en,option_a_hi,option_b_hi,option_c_hi,option_d_hi,option_e_hi,correct_option,explanation_en,explanation_hi,difficulty,source,tag,is_active',
            'SCI-UPSERT-001,"SSC CGL",ssc-cgl,"General Science",general-science,Biology,biology,Cell Structure,cell-structure,"Which organelle is the powerhouse of the cell?","कोशिका का पावरहाउस किसे कहते हैं?","Updated Nucleus","Mitochondria","Ribosome","Golgi body","","नाभिक","माइटोकॉन्ड्रिया","राइबोसोम","गोल्जी बॉडी","","B","Updated explanation.","अपडेटेड व्याख्या।","easy","Updated Source","bio","true"',
        ]);

        $file = UploadedFile::fake()->createWithContent('taxonomy-questions.csv', $csv);

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'questions_only',
                'payload_file' => $file,
            ])
            ->assertSessionHasNoErrors();

        $preview = $this->bulkPreview();
        $this->assertSame(1, data_get($preview, 'summary.ready'));
        $this->assertSame(0, data_get($preview, 'summary.duplicates'));
        $this->assertSame('question_uid already exists and will be updated on import.', data_get($preview, 'rows.0.duplicate_reason'));

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.commit'))
            ->assertSessionHasNoErrors();

        $question = TaxonomyQuestion::query()->where('question_uid', 'SCI-UPSERT-001')->firstOrFail();

        $this->assertSame('Updated Nucleus', data_get($question->payload, 'option_a_en'));
        $this->assertSame('Updated explanation.', data_get($question->payload, 'explanation_en'));
        $this->assertSame('Updated Source', $question->source_name);
        $this->assertSame('bilingual', $question->language);
        $this->assertSame(1, TaxonomyQuestion::query()->where('question_uid', 'SCI-UPSERT-001')->count());
    }

    public function test_exported_question_workbook_round_trips_back_into_bulk_import(): void
    {
        $admin = $this->admin();
        [$scienceCategory, ] = $this->seedQuestionTree();

        TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $scienceCategory->id,
            'question_uid' => 'SCI-EXPORT-001',
            'question_text' => 'What is force?',
            'language' => 'bilingual',
            'difficulty' => 'easy',
            'source_name' => 'Physics Book',
            'payload' => [
                'question_text_en' => 'What is force?',
                'question_text_hi' => 'बल क्या है?',
                'option_a_en' => 'Push or pull',
                'option_b_en' => 'Energy',
                'option_c_en' => 'Light',
                'option_d_en' => 'Sound',
                'option_a_hi' => 'धक्का या खींचाव',
                'option_b_hi' => 'ऊर्जा',
                'option_c_hi' => 'प्रकाश',
                'option_d_hi' => 'ध्वनि',
                'correct_option' => 'A',
                'explanation_en' => 'Force is a push or pull.',
                'explanation_hi' => 'बल धक्का या खींचाव है।',
                'tag' => 'physics',
            ],
            'is_active' => true,
        ]);

        $exportResponse = $this
            ->actingAs($admin)
            ->get(route('admin.taxonomy.questions.export.excel', [
                'subject_id' => $scienceCategory->masterTopic->subject->id,
            ]));

        $exportResponse->assertOk();

        $file = UploadedFile::fake()->createWithContent('taxonomy-questions.xlsx', $exportResponse->streamedContent());

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.store'), [
                'import_mode' => 'questions_only',
                'payload_file' => $file,
            ])
            ->assertSessionHasNoErrors();

        $preview = $this->bulkPreview();
        $this->assertSame(1, data_get($preview, 'summary.ready'));
        $this->assertSame('question_uid already exists and will be updated on import.', data_get($preview, 'rows.0.duplicate_reason'));

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.commit'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('taxonomy_questions', [
            'question_uid' => 'SCI-EXPORT-001',
            'language' => 'bilingual',
        ]);
        $this->assertSame(1, TaxonomyQuestion::query()->where('question_uid', 'SCI-EXPORT-001')->count());
    }

    public function test_bulk_import_allows_same_category_slug_in_different_exams(): void
    {
        $admin = $this->admin();

        $sourceExam = TaxonomyExam::query()->create([
            'name' => 'HSSC CET Group D',
            'slug' => 'hssc-cet-group-d',
            'description' => null,
            'is_active' => true,
        ]);

        $sourceSubject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $sourceExam->id,
            'name' => 'General Science',
            'slug' => 'general-science',
            'description' => null,
            'is_active' => true,
        ]);

        $sourceMaster = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $sourceSubject->id,
            'name' => 'Biology',
            'slug' => 'biology',
            'description' => null,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $sourceMaster->id,
            'name' => 'Cell Structure',
            'slug' => 'cell-structure',
            'description' => null,
            'pattern_description' => null,
            'sort_order' => 1,
            'is_uc' => false,
            'is_active' => true,
        ]);

        $payload = json_encode([
            [
                'question_uid' => '',
                'exam' => 'Haryana Police',
                'subject' => 'General Science',
                'master_topic' => 'Biology',
                'category_topic' => 'Cell Structure',
                'category_slug' => 'cell-structure',
                'question_text_en' => 'Which part of the cell controls its activities?',
                'question_text_hi' => 'कोशिका की क्रियाओं को कौन नियंत्रित करता है?',
                'option_a_en' => 'Nucleus',
                'option_b_en' => 'Cytoplasm',
                'option_c_en' => 'Membrane',
                'option_d_en' => 'Ribosome',
                'option_a_hi' => 'नाभिक',
                'option_b_hi' => 'कोशिकाद्रव्य',
                'option_c_hi' => 'झिल्ली',
                'option_d_hi' => 'राइबोसोम',
                'correct_option' => 'A',
                'explanation_en' => 'The nucleus controls cell activities.',
                'explanation_hi' => 'नाभिक कोशिका की क्रियाओं को नियंत्रित करता है।',
                'difficulty' => 'easy',
                'source' => 'Migration Test',
                'tag' => 'cross-exam',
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

        $preview = $this->bulkPreview();
        $this->assertSame(1, data_get($preview, 'summary.ready'));

        $this
            ->actingAs($admin)
            ->post(route('admin.taxonomy.questions.bulk.commit'))
            ->assertSessionHasNoErrors();

        $targetExam = TaxonomyExam::query()->where('slug', 'haryana-police')->firstOrFail();
        $targetSubject = TaxonomySubject::query()
            ->where('taxonomy_exam_id', $targetExam->id)
            ->where('slug', 'general-science')
            ->firstOrFail();
        $targetMaster = TaxonomyMasterTopic::query()
            ->where('taxonomy_subject_id', $targetSubject->id)
            ->where('slug', 'biology')
            ->firstOrFail();

        $this->assertDatabaseHas('taxonomy_category_topics', [
            'taxonomy_master_topic_id' => $targetMaster->id,
            'slug' => 'cell-structure',
        ]);
        $this->assertSame(2, TaxonomyCategoryTopic::query()->where('slug', 'cell-structure')->count());
    }

    public function test_legacy_category_slug_only_preview_errors_when_slug_is_ambiguous_across_exams(): void
    {
        $admin = $this->admin();

        foreach (['exam-a', 'exam-b'] as $index => $examSlug) {
            $exam = TaxonomyExam::query()->create([
                'name' => 'Exam '.($index + 1),
                'slug' => $examSlug,
                'description' => null,
                'is_active' => true,
            ]);

            $subject = TaxonomySubject::query()->create([
                'taxonomy_exam_id' => $exam->id,
                'name' => 'General Science',
                'slug' => 'general-science',
                'description' => null,
                'is_active' => true,
            ]);

            $master = TaxonomyMasterTopic::query()->create([
                'taxonomy_subject_id' => $subject->id,
                'name' => 'Biology',
                'slug' => 'biology',
                'description' => null,
                'sort_order' => 1,
                'is_active' => true,
            ]);

            TaxonomyCategoryTopic::query()->create([
                'taxonomy_master_topic_id' => $master->id,
                'name' => 'Cell Structure',
                'slug' => 'cell-structure',
                'description' => null,
                'pattern_description' => null,
                'sort_order' => 1,
                'is_uc' => false,
                'is_active' => true,
            ]);
        }

        $payload = json_encode([
            [
                'question_uid' => '',
                'category_slug' => 'cell-structure',
                'question_text_en' => 'Which part of the cell controls its activities?',
                'question_text_hi' => 'कोशिका की क्रियाओं को कौन नियंत्रित करता है?',
                'option_a_en' => 'Nucleus',
                'option_b_en' => 'Cytoplasm',
                'option_c_en' => 'Membrane',
                'option_d_en' => 'Ribosome',
                'option_a_hi' => 'नाभिक',
                'option_b_hi' => 'कोशिकाद्रव्य',
                'option_c_hi' => 'झिल्ली',
                'option_d_hi' => 'राइबोसोम',
                'correct_option' => 'A',
                'explanation_en' => 'The nucleus controls cell activities.',
                'explanation_hi' => 'नाभिक कोशिका की क्रियाओं को नियंत्रित करता है।',
                'difficulty' => 'easy',
                'source' => 'Legacy Slug Test',
                'tag' => 'ambiguous-slug',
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

        $preview = $this->bulkPreview();
        $rows = data_get($preview, 'rows', []);

        $this->assertSame('error', $rows[0]['status']);
        $this->assertContains(
            'category_slug matches multiple exams or master topics. Provide exam, subject, master_topic, and category_topic with the slug.',
            $rows[0]['errors']
        );
    }

    protected function admin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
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
            'name' => 'Biology',
            'slug' => 'biology',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $scienceCategory = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $scienceMaster->id,
            'name' => 'Cell Structure',
            'slug' => 'cell-structure',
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
