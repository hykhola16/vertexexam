<?php

namespace Tests\Feature\Admin;

use App\Models\MobileAppErrorReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AndroidErrorReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_android_error_inbox_and_sidebar_link_is_visible(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        MobileAppErrorReport::query()->create([
            'platform' => 'android',
            'severity' => 'fatal',
            'category' => 'js_fatal_error',
            'fingerprint' => hash('sha256', 'android|js_fatal_error|TypeError|broken|practice'),
            'screen' => 'practice',
            'action' => 'global_error_handler',
            'app_version' => '1.0.2',
            'app_build' => '3',
            'message' => 'Broken release screen state',
            'error_class' => 'TypeError',
            'occurrence_count' => 3,
            'first_seen_at' => now()->subMinutes(10),
            'last_seen_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Android Errors');

        $this->actingAs($admin)
            ->get(route('admin.android-errors.index'))
            ->assertOk()
            ->assertSee('Android Error Inbox')
            ->assertSee('Broken release screen state')
            ->assertSee('practice');
    }

    public function test_admin_can_mark_android_error_report_as_reviewed(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $report = MobileAppErrorReport::query()->create([
            'platform' => 'android',
            'severity' => 'error',
            'category' => 'vini_chat_error',
            'fingerprint' => hash('sha256', 'android|vini_chat_error|Error|timeout|practice'),
            'screen' => 'practice',
            'action' => 'send_vini_message',
            'message' => 'Vini response timed out',
            'occurrence_count' => 1,
            'first_seen_at' => now()->subMinute(),
            'last_seen_at' => now(),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.android-errors.review', $report));

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Android error report marked as reviewed.');

        $this->assertNotNull($report->fresh()->reviewed_at);
    }
}
