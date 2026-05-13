<?php

namespace Tests\Feature;

use App\Events\ViniResponseReady;
use App\Models\TaxonomyExam;
use App\Models\User;
use App\Models\ViniChatJob;
use App\Models\ViniReviewQueue;
use App\Models\WalletTransaction;
use App\Services\Payments\CoinWalletService;
use App\Services\PlatformSettingsService;
use App\Services\StudentExamScopeService;
use App\Services\Vini\ViniClassifierService;
use App\Services\Vini\ViniGeminiService;
use App\Services\Vini\ViniKnowledgeSearchService;
use App\Services\WeaknessRecoveryService;
use App\Services\DailyPlanService;
use App\Services\RevisionEngineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class ViniChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cache.default' => 'array',
            'queue.default' => 'sync',
            'vini.enabled' => true,
            'vini.review.enabled' => true,
            'vini.memory.store' => 'array',
            'vini.gemini.enabled' => true,
            'vini.credits.cost_per_gemini_call' => 1,
            'vini.limits.daily_api_limit' => 5,
            'vini.limits.daily_free_clarifications' => 1,
        ]);
    }

    public function test_sync_app_feature_message_uses_current_vini_endpoint(): void
    {
        $user = $this->createViniReadyUser();

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'Login issue aa raha hai',
            'session_id' => 'session-app-feature',
            'delivery' => 'sync',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('type', 'final')
            ->assertJsonPath('credits_used', 0)
            ->assertJsonPath('meta.answer_basis', 'app_faq')
            ->assertJsonPath('session_id', 'session-app-feature');

        $this->assertStringContainsString('Login issue', (string) $response->json('message'));
        $this->assertSame(2, $this->walletBalance($user->fresh()));
    }

    public function test_sync_grounded_answer_uses_vini_gemini_and_deducts_vini_credits(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 3]);
        $this->mockGeminiResponse([
            'type' => 'final',
            'message' => 'Fresh current affairs answer.',
            'confidence' => 'high',
            'needs_review' => false,
            'sources' => [[
                'title' => 'HSSC Notice',
                'url' => 'https://www.hssc.gov.in/notice',
                'domain' => 'www.hssc.gov.in',
                'published_at' => now()->toDateString(),
            ]],
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'HSSC Group D latest exam date update kya hai?',
            'session_id' => 'session-grounded',
            'delivery' => 'sync',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.grounding_used', true)
            ->assertJsonPath('meta.answer_basis', 'grounded_search')
            ->assertJsonCount(1, 'meta.sources');

        $this->assertStringContainsString('Fresh current affairs answer.', (string) $response->json('message'));
        $this->assertSame(2, $this->walletBalance($user->fresh()));
    }

    public function test_queued_current_vini_response_is_available_via_status_endpoint(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 4]);
        $this->mockGeminiResponse([
            'type' => 'final',
            'message' => 'Ratio and proportion samjha diya.',
            'confidence' => 'medium',
            'needs_review' => false,
            'sources' => [],
        ]);

        Sanctum::actingAs($user);

        $start = $this->postJson('/api/vini/chat', [
            'message' => 'ratio and proportion question ka concept batao',
            'session_id' => 'session-queued',
            'delivery' => 'auto',
        ]);

        $start
            ->assertStatus(202)
            ->assertJsonStructure(['job_id', 'request_id', 'session_id']);

        $jobId = (string) $start->json('job_id');
        $this->assertNotSame('', $jobId);
        $this->assertSame('completed', ViniChatJob::query()->findOrFail($jobId)->status);

        $status = $this->getJson('/api/vini/chat/status/'.$jobId);

        $status
            ->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('data.success', true)
            ->assertJsonPath('data.session_id', 'session-queued');

        $this->assertStringContainsString('Ratio and proportion', (string) $status->json('data.message'));
    }

    public function test_sync_endpoint_returns_last_responses_for_a_session(): void
    {
        $user = $this->createViniReadyUser();

        Sanctum::actingAs($user);

        $this->postJson('/api/vini/chat', [
            'message' => 'Payment failed ho gaya',
            'session_id' => 'session-sync-log',
            'delivery' => 'sync',
        ])->assertOk();

        $sync = $this->getJson('/api/vini/chat/sync?session_id=session-sync-log');

        $sync
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('session_id', 'session-sync-log')
            ->assertJsonCount(1, 'responses');

        $this->assertStringContainsString('Payment failed', (string) data_get($sync->json(), 'responses.0.message'));
    }

    public function test_low_confidence_response_is_added_to_review_queue(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 2]);
        $this->mockKnowledgeSearchResponse([
            'found' => false,
            'context' => '',
            'sources' => [],
            'score' => 0.18,
            'confidence' => 'low',
            'needs_review' => true,
        ]);
        $this->mockGeminiResponse([
            'type' => 'final',
            'message' => 'Mujhe exact official source nahi mila.',
            'confidence' => 'low',
            'needs_review' => true,
            'sources' => [],
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'HSSC Group D cutoff latest batao',
            'session_id' => 'session-review',
            'delivery' => 'sync',
        ]);

        $response->assertOk()->assertJsonPath('meta.needs_review', true);

        $review = ViniReviewQueue::query()->first();
        $this->assertNotNull($review);
        $this->assertSame($user->id, $review->user_id);
        $this->assertSame('session-review', $review->session_id);
        $this->assertSame('pending', $review->status);
    }

    public function test_daily_api_limit_exceeded_blocks_second_gemini_call(): void
    {
        app(PlatformSettingsService::class)->save('vini', [
            'daily_api_limit' => 1,
        ]);

        $user = $this->createViniReadyUser(['vini_credits' => 3]);
        $this->mockKnowledgeSearchResponse([
            'found' => false,
            'context' => '',
            'sources' => [],
            'score' => 0.0,
            'confidence' => 'low',
            'needs_review' => true,
        ]);

        $gemini = Mockery::mock(ViniGeminiService::class);
        $gemini->shouldReceive('ask')
            ->twice()
            ->andReturn(
                [
                    'type' => 'final',
                    'message' => 'Probability me favorable outcomes aur total outcomes ka relation dekha jata hai.',
                    'confidence' => 'medium',
                    'needs_review' => false,
                    'sources' => [],
                ],
                [
                    'type' => 'final',
                    'message' => 'Probability me sabse basic rule hota hai favorable outcomes divided by total outcomes. Agar coin toss me head ki probability poochhi jaye to 1/2 hoti hai. Step 1 total outcomes count karo, step 2 favorable outcomes count karo, step 3 ratio nikaalo. Is detailed answer se retry branch bhi cover hoti hai aur daily limit assertion bhi stable rehti hai.',
                    'confidence' => 'medium',
                    'needs_review' => false,
                    'sources' => [],
                ]
            );
        $this->app->instance(ViniGeminiService::class, $gemini);

        Sanctum::actingAs($user);

        $this->postJson('/api/vini/chat', [
            'message' => 'probability question solve karo',
            'session_id' => 'session-limit-1',
            'delivery' => 'sync',
        ])->assertOk();

        $blocked = $this->postJson('/api/vini/chat', [
            'message' => 'history question batao',
            'session_id' => 'session-limit-2',
            'delivery' => 'sync',
        ]);

        $blocked
            ->assertOk()
            ->assertJsonPath('type', 'error');

        $this->assertStringContainsString('Aap aaj ki limit ke saare sawaal poochh chuke hain', (string) $blocked->json('message'));
    }

    public function test_free_clarification_works_without_deducting_credit(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 0]);
        $this->mockKnowledgeSearchResponse([
            'found' => false,
            'context' => '',
            'sources' => [],
            'score' => 0.0,
            'confidence' => 'low',
            'needs_review' => true,
        ]);
        $this->mockGeminiResponse([
            'type' => 'clarification',
            'message' => 'Thoda aur specific btao.',
            'confidence' => 'medium',
            'needs_review' => false,
            'sources' => [],
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'question samajh nahi aaya',
            'session_id' => 'session-free-clarification',
            'delivery' => 'sync',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('type', 'clarification')
            ->assertJsonPath('credits_used', 0)
            ->assertJsonPath('meta.free_clarification_used', true);

        $this->assertSame(0, $this->walletBalance($user->fresh()));
    }

    public function test_zero_credit_user_only_gets_clarification_and_non_clarification_is_suppressed(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 0]);
        $this->mockKnowledgeSearchResponse([
            'found' => false,
            'context' => '',
            'sources' => [],
            'score' => 0.0,
            'confidence' => 'low',
            'needs_review' => true,
        ]);
        $this->mockGeminiResponse([
            'type' => 'final',
            'message' => 'Full answer jo deliver nahi hona chahiye.',
            'confidence' => 'medium',
            'needs_review' => false,
            'sources' => [],
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'probability question solve karo',
            'session_id' => 'session-clarification-only',
            'delivery' => 'sync',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('type', 'clarification')
            ->assertJsonPath('credits_used', 0);

        $this->assertStringContainsString('Premium plan upgrade karein', (string) $response->json('message'));
        $this->assertSame(0, $this->walletBalance($user->fresh()));
    }

    public function test_off_topic_gemini_miss_refunds_credit_and_sets_classifier_miss(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 2]);
        $this->mockKnowledgeSearchResponse([
            'found' => false,
            'context' => '',
            'sources' => [],
            'score' => 0.0,
            'confidence' => 'low',
            'needs_review' => true,
        ]);
        $this->mockGeminiResponse([
            'type' => 'off_topic',
            'message' => 'Off-topic answer.',
            'confidence' => 'low',
            'needs_review' => false,
            'sources' => [],
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'probability question solve karo',
            'session_id' => 'session-off-topic-refund',
            'delivery' => 'sync',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('type', 'off_topic')
            ->assertJsonPath('credits_used', 0)
            ->assertJsonPath('meta.classifier_miss', true);

        $this->assertSame(2, $this->walletBalance($user->fresh()));
    }

    public function test_hybrid_grounding_keywords_force_grounding_flag_on_classifier(): void
    {
        $queries = [
            'HSSC Group D pattern kya hai?',
            'HSSC Group D syllabus kya hai?',
            'HSSC Group D exam date kya hai?',
            'HSSC Group D notification kab ayegi?',
            'HSSC Group D cut-off kitni ja sakti hai?',
            'HSSC Group D latest update kya hai?',
        ];

        $classifier = app(ViniClassifierService::class);

        foreach ($queries as $query) {
            $classification = $classifier->classify($query, ['recent_topics' => ['HSSC Group D']]);
            $this->assertSame('EXAM_SUBJECT', $classification['intent']);
            $this->assertTrue((bool) $classification['needs_grounding']);
        }
    }

    public function test_websocket_payload_contains_user_id_session_id_and_request_id(): void
    {
        $event = new ViniResponseReady(55, 'session-55', 'request-55', ['success' => true, 'message' => 'Hi']);
        $payload = $event->broadcastWith();

        $this->assertSame('vini_response', $payload['type']);
        $this->assertSame(55, $payload['user_id']);
        $this->assertSame('session-55', $payload['session_id']);
        $this->assertSame('request-55', $payload['request_id']);
    }

    public function test_cache_hit_does_not_deduct_credit_again(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 3]);
        $this->mockKnowledgeSearchResponse([
            'found' => false,
            'context' => '',
            'sources' => [],
            'score' => 0.0,
            'confidence' => 'low',
            'needs_review' => true,
        ]);

        $gemini = Mockery::mock(ViniGeminiService::class);
        $gemini->shouldReceive('ask')
            ->twice()
            ->andReturn(
                [
                    'type' => 'final',
                    'message' => 'Probability concept outcomes ka ratio hota hai.',
                    'confidence' => 'medium',
                    'needs_review' => false,
                    'sources' => [],
                ],
                [
                    'type' => 'final',
                    'message' => 'Probability concept me total possible outcomes aur favorable outcomes ka ratio use hota hai. Example ke liye fair die me even number aane ki probability 3/6 yani 1/2 hoti hai. Formula favorable outcomes divided by total outcomes hota hai, aur isi detailed answer ko cache kiya jana chahiye taaki second request par extra credit deduct na ho.',
                    'confidence' => 'medium',
                    'needs_review' => false,
                    'sources' => [],
                ]
            );
        $this->app->instance(ViniGeminiService::class, $gemini);

        Sanctum::actingAs($user);

        $first = $this->postJson('/api/vini/chat', [
            'message' => 'probability question solve karo',
            'session_id' => 'session-cache-1',
            'delivery' => 'sync',
        ]);
        $afterFirstCredit = $this->walletBalance($user->fresh());

        $second = $this->postJson('/api/vini/chat', [
            'message' => 'probability question solve karo',
            'session_id' => 'session-cache-2',
            'delivery' => 'sync',
        ]);

        $first->assertOk()->assertJsonPath('credits_used', 1);
        $second->assertOk()->assertJsonPath('meta.cache_hit', true);
        $this->assertSame($afterFirstCredit, $this->walletBalance($user->fresh()));
    }

    public function test_weak_search_context_forces_low_confidence_and_review(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 2]);
        $this->mockKnowledgeSearchResponse([
            'found' => false,
            'context' => '',
            'sources' => [],
            'score' => 0.41,
            'confidence' => 'low',
            'needs_review' => true,
        ]);
        $this->mockGeminiResponse([
            'type' => 'final',
            'message' => 'Generic answer.',
            'confidence' => 'high',
            'needs_review' => false,
            'sources' => [],
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'probability question solve karo',
            'session_id' => 'session-weak-context',
            'delivery' => 'sync',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('meta.confidence', 'low')
            ->assertJsonPath('meta.needs_review', true);
    }

    public function test_meri_weakness_btao_routes_to_app_intelligence_without_credit_use(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 2]);
        $this->mockPersonalizedStudyServices([
            'headline' => 'Math recovery',
            'summary' => 'Math ko pehle recover kijiye.',
            'subject' => 'Math',
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'meri weakness btao',
            'session_id' => 'session-personal-weakness',
            'delivery' => 'sync',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('meta.intent', 'EXAM_SUBJECT')
            ->assertJsonPath('meta.answer_basis', 'app_intelligence')
            ->assertJsonPath('credits_used', 0)
            ->assertJsonPath('meta.confidence', 'high');

        $this->assertSame(2, $this->walletBalance($user->fresh()));
        $this->assertStringContainsString('weak area', mb_strtolower((string) $response->json('message')));
    }

    public function test_m_score_kaise_badhau_routes_to_app_intelligence_without_credit_use(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 2]);
        $this->mockPersonalizedStudyServices();

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'm score kaise badhau',
            'session_id' => 'session-personal-score',
            'delivery' => 'sync',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('meta.intent', 'EXAM_SUBJECT')
            ->assertJsonPath('meta.answer_basis', 'app_intelligence')
            ->assertJsonPath('credits_used', 0)
            ->assertJsonPath('meta.confidence', 'high');

        $this->assertSame(2, $this->walletBalance($user->fresh()));
        $this->assertStringContainsString('Score improve', (string) $response->json('message'));
    }

    public function test_daily_plan_bnao_routes_to_app_intelligence_without_credit_use(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 2]);
        $this->mockPersonalizedStudyServices([], [
            'headline' => 'Daily recovery block',
            'summary' => 'Weak topic practice + short revision',
            'estimated_minutes' => 25,
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'daily plan bnao',
            'session_id' => 'session-personal-daily',
            'delivery' => 'sync',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('meta.intent', 'EXAM_SUBJECT')
            ->assertJsonPath('meta.answer_basis', 'app_intelligence')
            ->assertJsonPath('credits_used', 0)
            ->assertJsonPath('meta.confidence', 'high');

        $this->assertSame(2, $this->walletBalance($user->fresh()));
        $this->assertStringContainsString('Aaj ke liye suggested focus', (string) $response->json('message'));
    }

    public function test_revision_kaise_karu_routes_to_app_intelligence_without_credit_use(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 2]);
        $this->mockPersonalizedStudyServices([], [], [
            ['topic' => 'Probability', 'due_at' => 'today'],
            ['topic' => 'Number System', 'due_at' => 'tomorrow'],
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'revision kaise karu',
            'session_id' => 'session-personal-revision',
            'delivery' => 'sync',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('meta.intent', 'EXAM_SUBJECT')
            ->assertJsonPath('meta.answer_basis', 'app_intelligence')
            ->assertJsonPath('credits_used', 0)
            ->assertJsonPath('meta.confidence', 'high');

        $this->assertSame(2, $this->walletBalance($user->fresh()));
        $this->assertStringContainsString('revision priority', mb_strtolower((string) $response->json('message')));
    }

    protected function createViniReadyUser(array $overrides = []): User
    {
        $exam = TaxonomyExam::query()->firstOrCreate(
            ['slug' => 'hssc-group-d'],
            [
                'name' => 'HSSC Group D',
                'description' => 'Test exam',
                'is_active' => true,
            ]
        );

        $desiredCoins = (int) ($overrides['vini_credits'] ?? 2);
        unset($overrides['vini_credits']);

        $user = User::factory()->create(array_merge([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'trial',
            'selected_exam_id' => $exam->id,
            'preferred_language' => 'english',
            'vini_credits' => 0,
        ], $overrides));

        if ($desiredCoins > 0) {
            WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'coin_purchase',
                'coins' => $desiredCoins,
                'direction' => 'credit',
                'reference_type' => null,
                'reference_id' => null,
                'description' => 'Seeded AI coins for Vini test.',
            ]);
            app(CoinWalletService::class)->syncBalanceSnapshot($user);
        }

        return $user;
    }

    protected function mockGeminiResponse(array $payload): void
    {
        $gemini = Mockery::mock(ViniGeminiService::class);
        $gemini->shouldReceive('ask')->andReturn($payload);
        $this->app->instance(ViniGeminiService::class, $gemini);
    }

    protected function mockKnowledgeSearchResponse(array $payload): void
    {
        $search = Mockery::mock(ViniKnowledgeSearchService::class);
        $search->shouldReceive('search')->andReturn($payload);
        $this->app->instance(ViniKnowledgeSearchService::class, $search);
    }

    protected function mockPersonalizedStudyServices(array $weakness = [], array $dailyPlan = [], array $revisionQueue = []): void
    {
        $analytics = Mockery::mock(\App\Services\AnalyticsService::class);
        $analytics->shouldReceive('overview')->andReturn([
            'attempted' => 120,
            'recent_mock_count' => 3,
            'recent_mock_average' => 64,
        ]);
        $analytics->shouldReceive('subjectPerformance')->andReturn([
            ['id' => 1, 'name' => 'Math', 'attempts' => 30, 'accuracy' => 42.5],
            ['id' => 2, 'name' => 'Reasoning', 'attempts' => 22, 'accuracy' => 68.0],
        ]);
        $this->app->instance(\App\Services\AnalyticsService::class, $analytics);

        $scopeService = Mockery::mock(StudentExamScopeService::class);
        $scopeService->shouldReceive('forUser')->andReturn([
            'exam_name' => 'HSSC Group D',
            'recent_topics' => ['Probability'],
        ]);
        $this->app->instance(StudentExamScopeService::class, $scopeService);

        $weaknessService = Mockery::mock(WeaknessRecoveryService::class);
        $weaknessService->shouldReceive('forUser')->andReturn($weakness ?: [
            'headline' => 'Math recovery',
            'summary' => 'Math par recovery practice rakhiye.',
            'subject' => 'Math',
        ]);
        $this->app->instance(WeaknessRecoveryService::class, $weaknessService);

        $planService = Mockery::mock(DailyPlanService::class);
        $planService->shouldReceive('forUser')->andReturn($dailyPlan ?: [
            'headline' => 'Recovery block',
            'summary' => 'Math + short revision',
            'estimated_minutes' => 20,
        ]);
        $this->app->instance(DailyPlanService::class, $planService);

        $revisionService = Mockery::mock(RevisionEngineService::class);
        $revisionService->shouldReceive('queue')->andReturn($revisionQueue ?: [
            ['topic' => 'Probability', 'due_at' => 'today'],
        ]);
        $this->app->instance(RevisionEngineService::class, $revisionService);
    }

    protected function walletBalance(User $user): int
    {
        return app(CoinWalletService::class)->balanceFor($user);
    }
}
