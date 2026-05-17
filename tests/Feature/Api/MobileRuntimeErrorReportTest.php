<?php

namespace Tests\Feature\Api;

use App\Models\MobileAppErrorReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileRuntimeErrorReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_runtime_error_report_is_stored_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/mobile/runtime-errors', [
            'platform' => 'android',
            'severity' => 'fatal',
            'category' => 'vini_chat_error',
            'screen' => 'practice',
            'action' => 'send_vini_message',
            'app_version' => '1.0.2',
            'app_build' => '3',
            'release_channel' => 'production',
            'error_class' => 'TypeError',
            'message' => 'Cannot read property keyboardHeight of undefined',
            'stack_trace' => 'TypeError: Cannot read property keyboardHeight of undefined',
            'context' => [
                'session_id' => 'vini-session-1',
            ],
            'device' => [
                'os' => 'android',
                'os_version' => '14',
            ],
        ]);

        $response->assertAccepted()->assertJson([
            'status' => 'ok',
            'occurrence_count' => 1,
        ]);

        $this->assertDatabaseHas('mobile_app_error_reports', [
            'user_id' => $user->id,
            'platform' => 'android',
            'severity' => 'fatal',
            'category' => 'vini_chat_error',
            'screen' => 'practice',
            'action' => 'send_vini_message',
            'app_version' => '1.0.2',
            'app_build' => '3',
            'release_channel' => 'production',
            'error_class' => 'TypeError',
            'occurrence_count' => 1,
        ]);
    }

    public function test_matching_mobile_runtime_reports_are_grouped_and_increment_occurrence_count(): void
    {
        $payload = [
            'platform' => 'android',
            'severity' => 'error',
            'category' => 'api_server_error',
            'screen' => 'mock',
            'action' => 'POST /api/vini/chat',
            'app_version' => '1.0.2',
            'app_build' => '3',
            'message' => 'Server error 500 for /api/vini/chat',
        ];

        $this->postJson('/api/mobile/runtime-errors', $payload)->assertAccepted();
        $this->postJson('/api/mobile/runtime-errors', $payload)->assertAccepted();

        $this->assertSame(1, MobileAppErrorReport::query()->count());

        $report = MobileAppErrorReport::query()->firstOrFail();
        $this->assertSame(2, $report->occurrence_count);
        $this->assertSame('api_server_error', $report->category);
        $this->assertSame('mock', $report->screen);
    }
}
