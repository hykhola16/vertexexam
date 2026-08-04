<?php

namespace Tests\Feature;

use App\Jobs\RebuildStudentDashboardSnapshot;
use App\Models\Exam;
use App\Models\StudentDashboardSnapshot;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\User;
use App\Services\Payments\GooglePlayBillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentDashboardV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_bootstrap_shell_is_lightweight_and_excludes_heavy_sections(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v2/student/bootstrap-shell');

        $response->assertOk();
        $response->assertJsonPath('user.id', $user->id);
        $response->assertJsonPath('notifications_meta.unread_count', 0);

        $payload = $response->json();

        $this->assertArrayHasKey('catalog', $payload);
        $this->assertArrayHasKey('exams', $payload['catalog']);
        $this->assertArrayNotHasKey('subjects', $payload['catalog']);
        $this->assertArrayNotHasKey('notifications', $payload);
        $this->assertArrayNotHasKey('pricing', $payload);
        $this->assertArrayNotHasKey('mock_library', $payload);
        $this->assertArrayNotHasKey('mock_attempt_history', $payload);
    }

    public function test_bootstrap_and_profile_do_not_refresh_google_play_linked_purchases(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        Sanctum::actingAs($user);

        $googlePlayBilling = \Mockery::mock(GooglePlayBillingService::class);
        $googlePlayBilling->shouldNotReceive('refreshLinkedPurchases');
        $this->app->instance(GooglePlayBillingService::class, $googlePlayBilling);

        $this->getJson('/api/student/bootstrap')->assertOk();
        $this->getJson('/api/user/profile')->assertOk();
    }

    public function test_home_summary_returns_safe_defaults_and_queues_rebuild_when_snapshot_is_missing(): void
    {
        Queue::fake();

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v2/student/home-summary');

        $response->assertOk()
            ->assertJsonPath('overview.accuracy', 0)
            ->assertJsonPath('readiness.score', 0)
            ->assertJsonPath('meta.calculation_status', 'pending');

        Queue::assertPushed(RebuildStudentDashboardSnapshot::class);
    }

    public function test_home_summary_uses_ready_snapshot_without_requeueing(): void
    {
        Queue::fake();

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        StudentDashboardSnapshot::query()->create([
            'user_id' => $user->id,
            'exam_id' => null,
            'overview' => [
                'accuracy' => 78,
                'attempted' => 42,
            ],
            'readiness' => [
                'score' => 61,
                'band' => 'Improving',
            ],
            'subject_performance' => [
                ['subject' => 'Math', 'accuracy' => 82],
            ],
            'trends' => [
                ['label' => 'Up', 'direction' => 'up'],
            ],
            'revision_summary' => [
                'count' => 2,
                'items' => [],
                'next_item' => null,
            ],
            'coach' => [
                'enabled' => true,
                'headline' => 'Keep going',
            ],
            'recommendation' => [
                'title' => 'Practice Algebra',
            ],
            'today_target' => [
                'title' => '20 questions',
            ],
            'computed_at' => now(),
            'calculation_status' => 'ready',
            'calculation_version' => 1,
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v2/student/home-summary');

        $response->assertOk()
            ->assertJsonPath('overview.accuracy', 78)
            ->assertJsonPath('readiness.score', 61)
            ->assertJsonPath('coach.enabled', true)
            ->assertJsonPath('meta.calculation_status', 'ready');

        Queue::assertNothingPushed();
    }

    public function test_home_summary_reuses_stale_ready_snapshot_while_queueing_refresh(): void
    {
        Queue::fake();

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        StudentDashboardSnapshot::query()->create([
            'user_id' => $user->id,
            'exam_id' => null,
            'exam_scope_key' => 'default',
            'overview' => [
                'accuracy' => 64,
                'attempted' => 18,
            ],
            'readiness' => [
                'score' => 52,
                'band' => 'Recovering',
            ],
            'subject_performance' => [],
            'trends' => [],
            'revision_summary' => [
                'count' => 1,
                'items' => [],
                'next_item' => null,
            ],
            'coach' => [
                'enabled' => false,
            ],
            'recommendation' => [
                'title' => 'Retry the weak set',
            ],
            'today_target' => [
                'title' => '15 questions',
            ],
            'supplement' => [
                'wallet' => [
                    'coins_balance' => 9,
                ],
                'milestones' => [
                    ['label' => 'Snapshot cache'],
                ],
            ],
            'computed_at' => now()->subMinutes(20),
            'calculation_status' => 'ready',
            'calculation_version' => 2,
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v2/student/home-summary');

        $response->assertOk()
            ->assertJsonPath('overview.accuracy', 64)
            ->assertJsonPath('wallet.coins_balance', 9)
            ->assertJsonPath('milestones.0.label', 'Snapshot cache')
            ->assertJsonPath('meta.calculation_status', 'refreshing')
            ->assertJsonPath('meta.calculation_version', 2);

        Queue::assertPushed(RebuildStudentDashboardSnapshot::class, 1);
    }

    public function test_mock_center_returns_paginated_previous_attempts(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildMockCenterTaxonomy();
        $question = $this->createMockCenterQuestion($category, 'Mock center question');
        $mock = $this->createMockCenterMock($exam, 'Mock Center Full Mock', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $exam->id,
        ]);

        foreach ([81, 74, 68] as $index => $score) {
            TaxonomyMockAttempt::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'user_id' => $user->id,
                'status' => 'submitted',
                'score' => $score,
                'accuracy' => $score,
                'correct_count' => 1,
                'wrong_count' => 0,
                'skipped_count' => 0,
                'time_spent_seconds' => 1800 + ($index * 60),
                'started_at' => now()->subDays(5 - $index),
                'submitted_at' => now()->subDays(4 - $index),
                'created_at' => now()->subDays(5 - $index),
                'updated_at' => now()->subDays(4 - $index),
            ]);
        }

        Sanctum::actingAs($user);

        $firstPage = $this->getJson('/api/v2/student/mock-center?history_limit=2')
            ->assertOk()
            ->assertJsonPath('mock_center.previous_attempts_pagination.limit', 2)
            ->assertJsonPath('mock_center.previous_attempts_pagination.has_more', true)
            ->assertJsonCount(2, 'mock_center.previous_attempts');

        $cursor = $firstPage->json('mock_center.previous_attempts_pagination.next_cursor');

        $this->assertNotNull($cursor);

        $this->getJson('/api/v2/student/mock-center?history_limit=2&history_cursor='.urlencode((string) $cursor))
            ->assertOk()
            ->assertJsonCount(1, 'mock_center.previous_attempts')
            ->assertJsonPath('mock_center.previous_attempts_pagination.has_more', false);
    }

    protected function buildMockCenterTaxonomy(): array
    {
        Exam::query()->create([
            'name' => 'Mock Center Exam',
            'slug' => 'mock-center-exam',
            'code' => 'MCEXAM',
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'Mock Center Exam',
            'slug' => 'mock-center-exam',
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Reasoning',
            'slug' => 'reasoning-mock-center',
            'is_active' => true,
        ]);

        $masterTopic = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Analogy',
            'slug' => 'analogy-mock-center',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterTopic->id,
            'name' => 'Direct Analogy',
            'slug' => 'direct-analogy-mock-center',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$exam, $subject, $masterTopic, $category];
    }

    protected function createMockCenterQuestion(
        TaxonomyCategoryTopic $category,
        string $questionText,
        string $correctOption = 'A'
    ): TaxonomyQuestion {
        return TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'MOC-'.(string) Str::uuid(),
            'question_text' => $questionText,
            'language' => 'english',
            'difficulty' => 'medium',
            'source_name' => 'Mock Center Test Source',
            'payload' => [
                'question_text_en' => $questionText,
                'question_text_hi' => '',
                'option_a_en' => 'Option A',
                'option_b_en' => 'Option B',
                'option_c_en' => 'Option C',
                'option_d_en' => 'Option D',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'correct_option' => $correctOption,
                'explanation_en' => 'Explanation',
                'explanation_hi' => '',
            ],
            'is_active' => true,
        ]);
    }

    protected function createMockCenterMock(
        TaxonomyExam $exam,
        string $name,
        array $questions,
        array $summary = []
    ): TaxonomyMock {
        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(8)),
            'mock_type' => 'full',
            'total_questions' => count($questions),
            'duration_minutes' => 105,
            'order_mode' => 'random',
            'comment' => null,
            'builder_payload' => [
                'mock_type' => 'full',
                'subjects' => [[
                    'subject_id' => $summary['primary_subject_id'] ?? null,
                    'question_count' => count($questions),
                    'masters' => [[
                        'master_topic_id' => $summary['primary_master_topic_id'] ?? null,
                        'question_count' => count($questions),
                    ]],
                ]],
            ],
            'summary_payload' => $summary,
            'is_active' => true,
        ]);

        foreach (array_values($questions) as $index => $question) {
            TaxonomyMockQuestion::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'taxonomy_question_id' => $question->id,
                'position' => $index + 1,
                'selection_meta' => [],
            ]);
        }

        return $mock;
    }
}
