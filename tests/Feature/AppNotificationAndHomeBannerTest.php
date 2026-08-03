<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\MarketingAsset;
use App\Models\User;
use App\Services\HomeBannerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppNotificationAndHomeBannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_notification_api_marks_reads_deletes_and_clears_persistently(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
        ]);

        Sanctum::actingAs($user);

        $first = AppNotification::query()->create([
            'user_id' => $user->id,
            'title' => 'Mock is ready',
            'body' => 'Your result is available.',
            'type' => 'info',
            'action_url' => '/app/mock',
            'is_read' => false,
            'published_at' => now()->subMinute(),
        ]);

        $second = AppNotification::query()->create([
            'user_id' => $user->id,
            'title' => 'Plan reminder',
            'body' => 'Your plan renews soon.',
            'type' => 'warning',
            'action_url' => '/app/profile',
            'is_read' => false,
            'published_at' => now(),
        ]);

        $this->getJson('/api/student/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 2)
            ->assertJsonCount(2, 'notifications');

        $this->postJson("/api/student/notifications/{$first->id}/read")
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 1);

        $this->assertDatabaseHas('app_notifications', [
            'id' => $first->id,
            'is_read' => true,
        ]);

        $this->postJson('/api/student/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 0);

        $this->assertDatabaseHas('app_notifications', [
            'id' => $second->id,
            'is_read' => true,
        ]);

        $this->deleteJson("/api/student/notifications/{$first->id}")
            ->assertOk()
            ->assertJsonPath('status', 'deleted');

        $this->assertDatabaseMissing('app_notifications', [
            'id' => $first->id,
        ]);

        $this->deleteJson('/api/student/notifications')
            ->assertOk()
            ->assertJsonPath('status', 'cleared')
            ->assertJsonPath('meta.unread_count', 0);

        $this->assertDatabaseCount('app_notifications', 0);
    }

    public function test_student_notification_api_supports_cursor_pagination(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
        ]);

        Sanctum::actingAs($user);

        foreach (range(1, 5) as $index) {
            AppNotification::query()->create([
                'user_id' => $user->id,
                'title' => 'Notification '.$index,
                'body' => 'Body '.$index,
                'type' => 'info',
                'action_url' => '/app/mock',
                'is_read' => $index === 5,
                'published_at' => now()->subMinutes(6 - $index),
            ]);
        }

        $firstPage = $this->getJson('/api/student/notifications?limit=2')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 4)
            ->assertJsonPath('meta.limit', 2)
            ->assertJsonPath('meta.has_more', true)
            ->assertJsonCount(2, 'notifications');

        $cursor = $firstPage->json('meta.next_cursor');

        $this->assertNotNull($cursor);

        $this->getJson('/api/student/notifications?limit=2&cursor='.urlencode((string) $cursor))
            ->assertOk()
            ->assertJsonPath('meta.limit', 2)
            ->assertJsonCount(2, 'notifications')
            ->assertJsonPath('notifications.0.title', 'Notification 3');
    }

    public function test_home_banner_service_respects_platform_targeting_without_hardcoded_state_banners(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
        ]);

        MarketingAsset::query()->create([
            'asset_type' => HomeBannerService::ASSET_TYPE,
            'title' => 'App Only Banner',
            'slug' => 'app-only-banner',
            'subtitle' => 'Visible inside the app.',
            'is_active' => true,
            'payload' => [
                'platforms' => ['app'],
                'cta_label' => 'Open App Flow',
                'action_type' => 'practice',
                'action_payload' => ['mode' => 'mixed'],
                'display_order' => 1,
                'priority' => 100,
            ],
        ]);

        MarketingAsset::query()->create([
            'asset_type' => HomeBannerService::ASSET_TYPE,
            'title' => 'Web Only Banner',
            'slug' => 'web-only-banner',
            'subtitle' => 'Visible on the web.',
            'is_active' => true,
            'payload' => [
                'platforms' => ['web'],
                'cta_label' => 'Open Web Flow',
                'action_type' => 'mock_center',
                'action_payload' => [],
                'display_order' => 1,
                'priority' => 100,
            ],
        ]);

        $service = app(HomeBannerService::class);

        $appBanners = $service->resolveForUser($user, [
            'selected_exam_id' => null,
            'subject_count' => 0,
            'unread_notification_count' => 0,
            'readiness_score' => 0,
        ], 'app');

        $webBanners = $service->resolveForUser($user, [
            'selected_exam_id' => null,
            'subject_count' => 0,
            'unread_notification_count' => 0,
            'readiness_score' => 0,
        ], 'web');

        $this->assertSame('App Only Banner', $appBanners[0]['title'] ?? null);
        $this->assertSame('Web Only Banner', $webBanners[0]['title'] ?? null);
    }

    public function test_admin_dashboard_renders_for_admin_users_with_home_banner_navigation_available(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Home Banners');
    }
}
