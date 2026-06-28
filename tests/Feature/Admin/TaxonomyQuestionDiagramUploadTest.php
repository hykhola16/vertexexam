<?php

namespace Tests\Feature\Admin;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\User;
use App\Services\TaxonomyQuestionDiagramService;
use App\Services\TaxonomyQuestionViewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TaxonomyQuestionDiagramUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_question_with_diagram_and_student_payload_receives_it(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $category = $this->seedQuestionTree();

        $response = $this->actingAs($admin)->post(route('admin.taxonomy.questions.store'), [
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'DIAG-001',
            'question_text' => 'Identify the labelled part in the diagram.',
            'language' => 'english',
            'difficulty' => 'medium',
            'source_name' => 'Unit Test',
            'payload' => json_encode([
                'question_text_en' => 'Identify the labelled part in the diagram.',
                'question_text_hi' => '',
                'option_a_en' => 'Part A',
                'option_b_en' => 'Part B',
                'option_c_en' => 'Part C',
                'option_d_en' => 'Part D',
                'correct_option' => 'B',
                'explanation_en' => 'Part B is correct.',
            ], JSON_THROW_ON_ERROR),
            'diagram' => UploadedFile::fake()->image('diagram-source.png', 2400, 1600),
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('admin.taxonomy.questions.index', [
            'category_topic_id' => $category->id,
        ]));

        $question = TaxonomyQuestion::query()->where('question_uid', 'DIAG-001')->firstOrFail();
        $diagramPath = (string) data_get($question->payload, 'diagram_path');

        $this->assertNotSame('', $diagramPath);
        $this->assertTrue(Str::endsWith($diagramPath, '.webp'));
        Storage::disk('public')->assertExists($diagramPath);
        $this->assertLessThanOrEqual(51200, Storage::disk('public')->size($diagramPath));
        $this->assertSame('image/webp', data_get($question->payload, 'diagram_mime_type'));
        $this->assertGreaterThan(0, (int) data_get($question->payload, 'diagram_width'));
        $this->assertGreaterThan(0, (int) data_get($question->payload, 'diagram_height'));

        $payload = app(TaxonomyQuestionViewService::class)->buildQuestionPayload(
            $question->fresh('categoryTopic.masterTopic.subject'),
            'english',
            false
        );

        $expectedDiagramUrl = app(TaxonomyQuestionDiagramService::class)->publicUrl($diagramPath);

        $this->assertSame($expectedDiagramUrl, $payload['diagram_url']);
        $this->assertSame($expectedDiagramUrl, data_get($payload, 'diagram.url'));
        $this->assertSame((int) data_get($question->payload, 'diagram_size_bytes'), data_get($payload, 'diagram.size_bytes'));
    }

    public function test_updating_question_without_new_diagram_keeps_existing_diagram(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $category = $this->seedQuestionTree();
        $question = $this->createQuestionWithDiagram($category);
        $originalPath = (string) data_get($question->payload, 'diagram_path');

        $response = $this->actingAs($admin)->put(route('admin.taxonomy.questions.update', $question), [
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => $question->question_uid,
            'question_text' => 'Updated question text without replacing diagram.',
            'language' => 'english',
            'difficulty' => 'hard',
            'source_name' => 'Updated Source',
            'payload' => json_encode([
                'question_text_en' => 'Updated question text without replacing diagram.',
                'option_a_en' => 'A',
                'option_b_en' => 'B',
                'option_c_en' => 'C',
                'option_d_en' => 'D',
                'correct_option' => 'C',
            ], JSON_THROW_ON_ERROR),
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('admin.taxonomy.questions.index', [
            'category_topic_id' => $category->id,
        ]));

        $fresh = $question->fresh();

        $this->assertSame($originalPath, data_get($fresh->payload, 'diagram_path'));
        Storage::disk('public')->assertExists($originalPath);
    }

    public function test_replacing_and_deleting_question_moves_it_to_bin_without_removing_diagram(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $category = $this->seedQuestionTree();
        $question = $this->createQuestionWithDiagram($category);
        $oldPath = (string) data_get($question->payload, 'diagram_path');

        $updateResponse = $this->actingAs($admin)->put(route('admin.taxonomy.questions.update', $question), [
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => $question->question_uid,
            'question_text' => $question->question_text,
            'language' => 'english',
            'difficulty' => 'medium',
            'source_name' => 'Replacement Source',
            'payload' => json_encode([
                'question_text_en' => $question->question_text,
                'option_a_en' => 'A',
                'option_b_en' => 'B',
                'option_c_en' => 'C',
                'option_d_en' => 'D',
                'correct_option' => 'A',
            ], JSON_THROW_ON_ERROR),
            'diagram' => UploadedFile::fake()->image('replacement-diagram.png', 1800, 1200),
            'is_active' => '1',
        ]);

        $updateResponse->assertRedirect();

        $fresh = $question->fresh();
        $newPath = (string) data_get($fresh->payload, 'diagram_path');

        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);

        $deleteResponse = $this->actingAs($admin)->delete(route('admin.taxonomy.questions.destroy', $fresh));

        $deleteResponse->assertRedirect(route('admin.taxonomy.questions.index', [
            'category_topic_id' => $category->id,
        ]));

        Storage::disk('public')->assertExists($newPath);
        $this->assertSoftDeleted('taxonomy_questions', [
            'id' => $fresh->id,
        ]);
    }

    public function test_admin_can_bulk_delete_selected_questions_to_bin_and_keep_diagrams(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $category = $this->seedQuestionTree();
        $first = $this->createQuestionWithDiagram($category);
        $second = $this->createQuestionWithDiagram($category);
        $third = $this->createQuestionWithDiagram($category);

        $firstPath = (string) data_get($first->payload, 'diagram_path');
        $secondPath = (string) data_get($second->payload, 'diagram_path');
        $thirdPath = (string) data_get($third->payload, 'diagram_path');

        $response = $this->actingAs($admin)->post(route('admin.taxonomy.questions.bulk-delete'), [
            'category_topic_id' => $category->id,
            'question_type' => 'all',
            'question_ids' => [$first->id, $second->id],
        ]);

        $response->assertRedirect(route('admin.taxonomy.questions.index', [
            'category_topic_id' => $category->id,
            'question_type' => 'all',
        ]));

        $this->assertSoftDeleted('taxonomy_questions', ['id' => $first->id]);
        $this->assertSoftDeleted('taxonomy_questions', ['id' => $second->id]);
        $this->assertDatabaseHas('taxonomy_questions', ['id' => $third->id]);

        Storage::disk('public')->assertExists($firstPath);
        Storage::disk('public')->assertExists($secondPath);
        Storage::disk('public')->assertExists($thirdPath);
    }

    public function test_bulk_delete_requires_at_least_one_selected_question(): void
    {
        $admin = $this->admin();
        $category = $this->seedQuestionTree();

        $response = $this->actingAs($admin)->post(route('admin.taxonomy.questions.bulk-delete'), [
            'category_topic_id' => $category->id,
            'question_type' => 'all',
        ]);

        $response->assertRedirect(route('admin.taxonomy.questions.index', [
            'category_topic_id' => $category->id,
            'question_type' => 'all',
        ]));
        $response->assertSessionHasErrors('question_ids');
    }

    public function test_admin_can_restore_selected_questions_from_bin(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $category = $this->seedQuestionTree();
        $first = $this->createQuestionWithDiagram($category);
        $second = $this->createQuestionWithDiagram($category);

        TaxonomyQuestion::withoutSyncingToSearch(function () use ($first, $second): void {
            $first->delete();
            $second->delete();
        });

        $response = $this->actingAs($admin)->post(route('admin.taxonomy.questions.bulk-restore'), [
            'scope' => 'bin',
            'category_topic_id' => $category->id,
            'question_type' => 'all',
            'question_ids' => [$first->id, $second->id],
        ]);

        $response->assertRedirect(route('admin.taxonomy.questions.index', [
            'category_topic_id' => $category->id,
            'question_type' => 'all',
            'scope' => 'bin',
        ]));

        $this->assertDatabaseHas('taxonomy_questions', [
            'id' => $first->id,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('taxonomy_questions', [
            'id' => $second->id,
            'deleted_at' => null,
        ]);
    }

    public function test_admin_can_permanently_delete_selected_questions_from_bin_and_cleanup_diagrams(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $category = $this->seedQuestionTree();
        $first = $this->createQuestionWithDiagram($category);
        $second = $this->createQuestionWithDiagram($category);

        $firstPath = (string) data_get($first->payload, 'diagram_path');
        $secondPath = (string) data_get($second->payload, 'diagram_path');

        TaxonomyQuestion::withoutSyncingToSearch(function () use ($first, $second): void {
            $first->delete();
            $second->delete();
        });

        $response = $this->actingAs($admin)->post(route('admin.taxonomy.questions.bulk-force-delete'), [
            'scope' => 'bin',
            'category_topic_id' => $category->id,
            'question_type' => 'all',
            'question_ids' => [$first->id, $second->id],
        ]);

        $response->assertRedirect(route('admin.taxonomy.questions.index', [
            'category_topic_id' => $category->id,
            'question_type' => 'all',
            'scope' => 'bin',
        ]));

        $this->assertDatabaseMissing('taxonomy_questions', ['id' => $first->id]);
        $this->assertDatabaseMissing('taxonomy_questions', ['id' => $second->id]);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_question_update_still_succeeds_when_meilisearch_is_unreachable(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $category = $this->seedQuestionTree();
        $question = $this->createQuestionWithDiagram($category);

        config()->set('scout.driver', 'meilisearch');
        config()->set('scout.queue', false);
        config()->set('scout.meilisearch.host', 'http://127.0.0.1:9');
        config()->set('scout.meilisearch.key', null);

        $response = $this->actingAs($admin)->put(route('admin.taxonomy.questions.update', $question), [
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => $question->question_uid,
            'question_text' => 'Meilisearch fallback update test.',
            'language' => 'english',
            'difficulty' => 'medium',
            'source_name' => 'Fallback Source',
            'payload' => json_encode([
                'question_text_en' => 'Meilisearch fallback update test.',
                'option_a_en' => 'A',
                'option_b_en' => 'B',
                'option_c_en' => 'C',
                'option_d_en' => 'D',
                'correct_option' => 'A',
            ], JSON_THROW_ON_ERROR),
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('admin.taxonomy.questions.index', [
            'category_topic_id' => $category->id,
        ]));
        $response->assertSessionHas('status', function ($status): bool {
            return str_contains((string) $status, 'search index sync is unavailable right now');
        });

        $this->assertDatabaseHas('taxonomy_questions', [
            'id' => $question->id,
            'question_text' => 'Meilisearch fallback update test.',
            'source_name' => 'Fallback Source',
        ]);
    }

    protected function admin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    protected function seedQuestionTree(): TaxonomyCategoryTopic
    {
        $exam = TaxonomyExam::query()->create([
            'name' => 'SSC CGL',
            'slug' => 'ssc-cgl',
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'General Science',
            'slug' => 'general-science',
            'is_active' => true,
        ]);

        $masterTopic = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Biology',
            'slug' => 'biology',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterTopic->id,
            'name' => 'Cell Structure',
            'slug' => 'cell-structure',
            'sort_order' => 1,
            'is_active' => true,
        ]);
    }

    protected function createQuestionWithDiagram(TaxonomyCategoryTopic $category): TaxonomyQuestion
    {
        $diagram = app(TaxonomyQuestionDiagramService::class)->storeUploadedDiagram(
            UploadedFile::fake()->image('existing-diagram.png', 2200, 1400)
        );

        return TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'Q-'.Str::uuid(),
            'question_text' => 'Question with existing diagram',
            'language' => 'english',
            'difficulty' => 'medium',
            'source_name' => 'Seed Source',
            'payload' => array_merge([
                'question_text_en' => 'Question with existing diagram',
                'option_a_en' => 'A',
                'option_b_en' => 'B',
                'option_c_en' => 'C',
                'option_d_en' => 'D',
                'correct_option' => 'A',
            ], $diagram),
            'is_active' => true,
        ]);
    }
}
