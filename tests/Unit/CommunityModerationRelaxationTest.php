<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\GeminiModerationService;
use App\Services\ImageModerationService;
use App\Services\LocalRuleModerationService;
use App\Services\ModerationDecisionService;
use App\Services\TextNormalizationService;
use App\Services\UserReputationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Mockery;
use Tests\TestCase;

class CommunityModerationRelaxationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_new_users_are_no_longer_auto_held_when_checks_approve(): void
    {
        $user = User::factory()->create([
            'plan_type' => 'premium',
        ]);

        $service = $this->makeModerationDecisionService(
            localResult: $this->approvedLocalResult(),
            geminiResult: $this->approvedGeminiResult(),
        );

        $result = $service->moderateCreate($user, 'doubt', [
            'title' => 'Need help with fractions',
            'description' => 'Can someone explain how to add unlike fractions clearly?',
            'tags' => ['Mathematics', 'Doubt'],
        ]);

        $this->assertSame('approve', $result['action']);
        $this->assertSame('approved', $result['moderation_status']);
        $this->assertSame('public', $result['visibility_status']);
        $this->assertTrue(data_get($result, 'moderation_meta.guards.new_user'));
    }

    public function test_force_hold_users_still_go_to_review_even_when_checks_approve(): void
    {
        $user = User::factory()->create([
            'plan_type' => 'premium',
        ]);

        app(UserReputationService::class)->profileFor($user)->update([
            'is_force_hold' => true,
            'force_hold_reason' => 'repeat_violation_force_hold',
            'approved_posts_count' => 5,
        ]);

        $service = $this->makeModerationDecisionService(
            localResult: $this->approvedLocalResult(),
            geminiResult: $this->approvedGeminiResult(),
        );

        $result = $service->moderateCreate($user, 'doubt', [
            'title' => 'Need help with fractions',
            'description' => 'Can someone explain how to add unlike fractions clearly?',
            'tags' => ['Mathematics', 'Doubt'],
        ]);

        $this->assertSame('hold', $result['action']);
        $this->assertSame('hold', $result['moderation_status']);
        $this->assertSame('hidden', $result['visibility_status']);
        $this->assertTrue(data_get($result, 'moderation_meta.guards.force_hold'));
    }

    public function test_mild_repetition_no_longer_triggers_hold(): void
    {
        $result = app(LocalRuleModerationService::class)->moderateText(
            'math math math math math math math'
        );

        $this->assertSame('approve', $result['action']);
        $this->assertNotContains('repetition_spam', $result['matched_terms']);
    }

    public function test_external_links_still_trigger_hold(): void
    {
        $result = app(LocalRuleModerationService::class)->moderateText(
            'Please check https://example.com for the full answer.'
        );

        $this->assertContains($result['action'], ['hold', 'block']);
        $this->assertContains('external_link', $result['matched_terms']);
    }

    public function test_gemini_moderation_is_skipped_when_moderation_is_disabled(): void
    {
        config()->set('moderation.enabled', false);
        config()->set('moderation.gemini.api_key', null);

        $result = app(GeminiModerationService::class)->moderate('simple educational doubt', 101, [
            'kind' => 'doubt',
        ]);

        $this->assertSame('approve', $result['action']);
        $this->assertTrue($result['skipped']);
    }

    public function test_image_moderation_is_skipped_when_moderation_is_disabled(): void
    {
        config()->set('moderation.enabled', false);
        config()->set('moderation.vision.api_key', null);
        config()->set('moderation.vision.bearer_token', null);

        $user = User::factory()->create([
            'plan_type' => 'premium',
        ]);

        $result = app(ImageModerationService::class)->inspectUploadedImage(
            UploadedFile::fake()->image('doubt.png'),
            $user,
        );

        $this->assertSame('approve', $result['action']);
        $this->assertTrue($result['skipped']);
    }

    private function makeModerationDecisionService(array $localResult, array $geminiResult): ModerationDecisionService
    {
        $localRules = Mockery::mock(LocalRuleModerationService::class);
        $localRules->shouldReceive('moderateText')
            ->once()
            ->andReturn($localResult);

        $gemini = Mockery::mock(GeminiModerationService::class);
        $gemini->shouldReceive('moderate')
            ->once()
            ->andReturn($geminiResult);

        $image = Mockery::mock(ImageModerationService::class);
        $image->shouldNotReceive('inspectUploadedImage');

        return new ModerationDecisionService(
            app(TextNormalizationService::class),
            $localRules,
            $gemini,
            $image,
            app(UserReputationService::class),
        );
    }

    private function approvedLocalResult(): array
    {
        return [
            'source' => 'local_rules',
            'action' => 'approve',
            'risk_score' => 5,
            'reason' => 'No local rule matched.',
            'matched_terms' => [],
            'categories' => [],
            'normalized' => [],
        ];
    }

    private function approvedGeminiResult(): array
    {
        return [
            'source' => 'gemini',
            'action' => 'approve',
            'label' => 'safe',
            'confidence' => 95,
            'risk_score' => 5,
            'reason' => 'Gemini moderation result.',
            'categories' => [],
            'raw' => [],
        ];
    }
}
