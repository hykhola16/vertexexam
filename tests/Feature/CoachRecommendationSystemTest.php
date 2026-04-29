<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\PlanAccessRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CoachRecommendationSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_bootstrap_returns_canonical_coach_and_keeps_legacy_fields_in_sync(): void
    {
        $exam = Exam::query()->create([
            'name' => 'Group D',
            'slug' => 'group-d',
            'code' => 'GD',
            'status' => 'active',
        ]);

        PlanAccessRule::query()->create([
            'plan_type' => 'trial',
            'daily_mock_limit' => 1,
            'weekly_mock_limit' => 3,
            'daily_random_practice_limit' => 20,
            'daily_subject_practice_limit' => 25,
            'hard_only' => false,
            'ai_enabled' => true,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'trial',
            'selected_exam_id' => $exam->id,
            'trial_started_at' => now()->subDay(),
            'trial_ends_at' => now()->addHours(12),
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/student/bootstrap');

        $response
            ->assertOk()
            ->assertJsonPath('coach.enabled', true)
            ->assertJsonPath('coach.version', '2.0.0')
            ->assertJsonPath('coach.reason_code', 'trial_ending_urgency')
            ->assertJsonPath('coach.weekly_review_preview.headline', 'Weekly review preview')
            ->assertJsonPath('recommendation.title', $response->json('coach.headline'))
            ->assertJsonPath('recommendation.reason', $response->json('coach.summary'))
            ->assertJsonPath('today_target.headline', $response->json('coach.headline'))
            ->assertJsonPath('today_target.reason', $response->json('coach.summary'));
    }

    public function test_bootstrap_keeps_coach_present_but_disabled_when_ai_rule_is_off(): void
    {
        PlanAccessRule::query()->create([
            'plan_type' => 'trial',
            'daily_mock_limit' => 1,
            'weekly_mock_limit' => 3,
            'daily_random_practice_limit' => 20,
            'daily_subject_practice_limit' => 25,
            'hard_only' => false,
            'ai_enabled' => false,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'trial',
            'trial_started_at' => now()->subDay(),
            'trial_ends_at' => now()->addDay(),
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/student/bootstrap');

        $response
            ->assertOk()
            ->assertJsonPath('coach.enabled', false)
            ->assertJsonPath('coach.reason_code', 'coach_disabled')
            ->assertJsonPath('coach.version', '2.0.0')
            ->assertJsonPath('coach.weekly_review_preview.headline', 'Weekly review preview');

        $this->assertNotEmpty($response->json('recommendation.title'));
        $this->assertNotEmpty($response->json('recommendation.reason'));
    }
}
