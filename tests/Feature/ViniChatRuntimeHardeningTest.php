<?php

namespace Tests\Feature;

use App\Models\TaxonomyExam;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\DailyPlanService;
use App\Services\Payments\CoinWalletService;
use App\Services\PlatformSettingsService;
use App\Services\RevisionEngineService;
use App\Services\StudentExamScopeService;
use App\Services\Vini\ViniGeminiService;
use App\Services\WeaknessRecoveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class ViniChatRuntimeHardeningTest extends TestCase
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

    public function test_grounding_failure_falls_back_to_low_confidence_general_answer(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 3]);
        $gemini = Mockery::mock(ViniGeminiService::class);
        $gemini->shouldReceive('ask')
            ->once()
            ->withArgs(fn (string $prompt, array $options) => ($options['grounding'] ?? false) === true)
            ->andThrow(new \RuntimeException('Google grounding tool unavailable'));
        $gemini->shouldReceive('ask')
            ->once()
            ->withArgs(fn (string $prompt, array $options) => ($options['grounding'] ?? false) === false)
            ->andReturn([
                'type' => 'final',
                'message' => 'Haryana ke current Chief Minister ke baare me meri general knowledge ke hisaab se jawab ye hai, lekin latest official source ko dobara verify karna chahiye kyunki live search source is request par unavailable tha.',
                'confidence' => 'medium',
                'needs_review' => false,
                'sources' => [],
                'debug' => [],
            ]);
        $this->app->instance(ViniGeminiService::class, $gemini);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'Haryana ka current CM kaun hai',
            'session_id' => 'grounding-fallback',
            'delivery' => 'sync',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('type', 'final')
            ->assertJsonPath('meta.answer_basis', 'gemini_general')
            ->assertJsonPath('meta.confidence', 'low')
            ->assertJsonPath('meta.needs_review', true)
            ->assertJsonPath('meta.grounding_error_code', 'grounding_request_failed');

        $this->assertStringNotContainsString('answer generate nahi kar paayi', (string) $response->json('message'));
    }

    public function test_answer_quality_retry_uses_one_credit_and_returns_complete_answer(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 2]);
        $gemini = Mockery::mock(ViniGeminiService::class);
        $gemini->shouldReceive('ask')
            ->once()
            ->andReturn([
                'type' => 'final',
                'message' => 'Ratio comparison hota hai',
                'confidence' => 'medium',
                'needs_review' => false,
                'sources' => [],
                'debug' => [],
            ]);
        $gemini->shouldReceive('ask')
            ->once()
            ->andReturn([
                'type' => 'final',
                'message' => 'Ratio do quantities ke beech tulna hoti hai. Basic formula a:b ya a/b ke form me likha jata hai. Agar 10 boys aur 15 girls hain, to ratio 10:15 yani 2:3 hota hai. Exam me pehle quantities ko same unit me convert karo, phir common factor se simplify karo.',
                'confidence' => 'high',
                'needs_review' => false,
                'sources' => [],
                'debug' => [],
            ]);
        $this->app->instance(ViniGeminiService::class, $gemini);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'ratio kya hota hai',
            'session_id' => 'quality-retry',
            'delivery' => 'sync',
        ]);

        $response->assertOk()->assertJsonPath('credits_used', 1);
        $this->assertStringContainsString('Ratio do quantities', (string) $response->json('message'));
    }

    public function test_rule_based_ambiguity_clarifications_use_zero_credit(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 2]);
        Sanctum::actingAs($user);

        $panipat = $this->postJson('/api/vini/chat', [
            'message' => 'Panipat ki ladai kab hui',
            'session_id' => 'amb-1',
            'delivery' => 'sync',
        ]);
        $interest = $this->postJson('/api/vini/chat', [
            'message' => 'interest formula batao',
            'session_id' => 'amb-2',
            'delivery' => 'sync',
        ]);
        $current = $this->postJson('/api/vini/chat', [
            'message' => 'current kya hota hai',
            'session_id' => 'amb-3',
            'delivery' => 'sync',
        ]);

        $panipat->assertOk()->assertJsonPath('type', 'clarification')->assertJsonPath('credits_used', 0);
        $interest->assertOk()->assertJsonPath('type', 'clarification')->assertJsonPath('credits_used', 0);
        $current->assertOk()->assertJsonPath('type', 'clarification')->assertJsonPath('credits_used', 0);
    }

    public function test_memory_follow_up_resolves_previous_subject_context(): void
    {
        $user = $this->createViniReadyUser(['vini_credits' => 2]);
        $this->mockPersonalizedStudyServices();

        Sanctum::actingAs($user);

        $this->postJson('/api/vini/chat', [
            'message' => 'mera weak subject maths hai',
            'session_id' => 'memory-1',
            'delivery' => 'sync',
        ])->assertOk();

        $followUp = $this->postJson('/api/vini/chat', [
            'message' => 'usko improve kaise karu',
            'session_id' => 'memory-1',
            'delivery' => 'sync',
        ]);

        $followUp->assertOk();
        $this->assertStringContainsString('Math', (string) $followUp->json('message'));
    }

    public function test_plan_and_credit_queries_use_real_user_state(): void
    {
        $user = $this->createViniReadyUser([
            'vini_credits' => 4,
            'premium_ends_at' => now()->addDays(12),
            'plan_type' => 'premium',
        ]);

        Sanctum::actingAs($user);

        $plan = $this->postJson('/api/vini/chat', [
            'message' => 'mera plan active hai kya',
            'session_id' => 'state-1',
            'delivery' => 'sync',
        ]);
        $credits = $this->postJson('/api/vini/chat', [
            'message' => 'mere vini credits kitne hain',
            'session_id' => 'state-2',
            'delivery' => 'sync',
        ]);

        $plan->assertOk();
        $credits->assertOk();
        $this->assertStringContainsString('active', mb_strtolower((string) $plan->json('message')));
        $this->assertStringContainsString('4', (string) $credits->json('message'));
    }

    public function test_rule_based_and_app_responses_do_not_contain_mojibake_signature(): void
    {
        $user = $this->createViniReadyUser();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'login otp nahi aa raha',
            'session_id' => 'signature-1',
            'delivery' => 'sync',
        ]);

        $response->assertOk();
        $message = (string) $response->json('message');
        $this->assertStringNotContainsString('â', $message);
        $this->assertStringNotContainsString('ðŸ', $message);
        $this->assertStringContainsString('Vini', $message);
    }

    public function test_ai_identity_queries_use_rule_responses_without_gemini_or_credit_deduction(): void
    {
        config([
            'vini.limits.requests_per_minute' => 20,
            'vini_identity.platform_name' => 'Vertex Exam',
            'vini_identity.company_name' => 'Vertex Groups',
            'vini_identity.founder_name' => 'Harish Khola',
        ]);

        $user = $this->createViniReadyUser(['vini_credits' => 2]);
        $gemini = Mockery::mock(ViniGeminiService::class);
        $gemini->shouldReceive('ask')->never();
        $this->app->instance(ViniGeminiService::class, $gemini);

        Sanctum::actingAs($user);

        $cases = [
            'tum kon ho' => 'Vini',
            'tera naam kya hai' => 'Vini',
            'tum kya kya kar sakti ho' => 'mock',
            'kya tu mock generate kar sakti h' => 'mock',
            'Vertex Exam kya hai' => 'exam preparation platform',
            'vertex exam ka owner kon hai' => 'Harish Khola',
        ];

        foreach ($cases as $query => $expectedSnippet) {
            $response = $this->postJson('/api/vini/chat', [
                'message' => $query,
                'session_id' => 'identity-'.md5($query),
                'delivery' => 'sync',
            ]);

            $response
                ->assertOk()
                ->assertJsonPath('credits_used', 0)
                ->assertJsonPath('meta.answer_basis', 'rule')
                ->assertJsonPath('meta.confidence', 'high');

            $this->assertStringContainsString($expectedSnippet, (string) $response->json('message'));
        }

        $this->assertSame(2, $this->walletBalance($user->fresh()));
    }

    public function test_ai_identity_owner_response_uses_public_unavailable_message_when_config_missing(): void
    {
        config([
            'vini_identity.platform_name' => 'Vertex Exam',
            'vini_identity.company_name' => '',
            'vini_identity.founder_name' => '',
        ]);

        $user = $this->createViniReadyUser();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/vini/chat', [
            'message' => 'vertex exam ka owner kon hai',
            'session_id' => 'identity-unavailable',
            'delivery' => 'sync',
        ]);

        $response->assertOk();
        $this->assertStringContainsString('Ye information abhi publicly available nahi hai.', (string) $response->json('message'));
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
                'description' => 'Seeded AI coins for Vini runtime hardening test.',
            ]);
            app(CoinWalletService::class)->syncBalanceSnapshot($user);
        }

        return $user;
    }

    protected function mockPersonalizedStudyServices(): void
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
        $weaknessService->shouldReceive('forUser')->andReturn([
            'headline' => 'Math recovery',
            'summary' => 'Math par recovery practice rakhiye.',
            'subject' => 'Math',
        ]);
        $this->app->instance(WeaknessRecoveryService::class, $weaknessService);

        $planService = Mockery::mock(DailyPlanService::class);
        $planService->shouldReceive('forUser')->andReturn([
            'headline' => 'Recovery block',
            'summary' => 'Math + short revision',
            'estimated_minutes' => 20,
        ]);
        $this->app->instance(DailyPlanService::class, $planService);

        $revisionService = Mockery::mock(RevisionEngineService::class);
        $revisionService->shouldReceive('queue')->andReturn([
            ['topic' => 'Probability', 'due_at' => 'today'],
        ]);
        $this->app->instance(RevisionEngineService::class, $revisionService);
    }

    protected function walletBalance(User $user): int
    {
        return app(CoinWalletService::class)->balanceFor($user);
    }
}
