<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\ViniLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ViniResponseReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_report_own_vini_response_for_admin_review(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $requestId = (string) Str::uuid();

        ViniLog::query()->create([
            'user_id' => $user->id,
            'request_id' => $requestId,
            'message_hash' => hash('sha256', 'question'),
            'classified_intent' => 'knowledge',
            'raw_query_hash' => hash('sha256', 'question'),
            'confidence' => 'medium',
            'answer_basis' => 'retrieved_context',
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/vini/responses/{$requestId}/report", [
            'reason' => 'incorrect',
            'details' => 'The stated answer does not match the source.',
            'assistant_message' => 'Reported Vini response.',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('vini_review_queue', [
            'user_id' => $user->id,
            'request_id' => $requestId,
            'status' => 'pending',
            'generated_answer' => 'Reported Vini response.',
        ]);
        $this->assertTrue(ViniLog::query()->where('request_id', $requestId)->value('needs_review'));
    }

    public function test_response_report_requires_a_valid_reason(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($user);

        $this->postJson('/api/vini/responses/'.Str::uuid().'/report', [
            'reason' => 'spam',
            'assistant_message' => 'Response',
        ])->assertUnprocessable();
    }
}
