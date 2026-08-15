<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommunityTermsAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_must_accept_current_terms_before_posting(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'plan_type' => 'premium',
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/doubt', [
            'title' => 'A valid community question',
            'description' => 'Please explain this concept in detail.',
        ])->assertStatus(428);

        $this->postJson('/api/community/terms/accept', [
            'accepted' => true,
            'version' => config('community.terms_version'),
        ])
            ->assertOk()
            ->assertJsonPath('accepted', true);

        $this->assertSame(config('community.terms_version'), $user->fresh()->community_terms_version);

        $this->postJson('/api/doubt', [
            'title' => 'A valid community question',
            'description' => 'Please explain this concept in detail.',
        ])->assertCreated();
    }

    public function test_old_terms_version_requires_fresh_acceptance(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'community_terms_version' => 'old-version',
            'community_terms_accepted_at' => now(),
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/doubts')
            ->assertOk()
            ->assertJsonPath('community_terms.accepted', false)
            ->assertJsonPath('community_terms.version', config('community.terms_version'));
    }
}
