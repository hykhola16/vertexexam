<?php

namespace Tests\Feature\Admin;

use App\Mail\AdminOutboundMessageMail;
use App\Models\AdminNotificationCampaign;
use App\Models\AdminNotificationDelivery;
use App\Models\AppNotification;
use App\Models\User;
use App\Models\WhatsAppLog;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class AdminNotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_notification_center(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.notifications.index'));

        $response->assertOk();
        $response->assertSeeText('Notification center');
        $response->assertSeeText('Delivery Channels');
        $response->assertSeeText('Recent Campaigns');
    }

    public function test_admin_can_send_notifications_to_filtered_students(): void
    {
        Mail::fake();
        Http::fake([
            'https://api.onesignal.com/notifications' => Http::response(['id' => 'onesignal-123'], 200),
        ]);

        config([
            'services.onesignal.enabled' => true,
            'services.onesignal.app_id' => 'app-123',
            'services.onesignal.rest_api_key' => 'rest-123',
            'services.onesignal.android_channel_id' => 'android-channel',
        ]);

        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $premiumStudent = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'phone' => '8053340645',
            'phone_country_code' => '+91',
            'email' => 'premium@example.com',
        ]);

        User::factory()->create([
            'role' => 'student',
            'status' => 'blocked',
            'plan_type' => 'free',
            'email' => 'blocked@example.com',
        ]);

        $whatsAppManager = Mockery::mock(WhatsAppManager::class);
        $whatsAppManager->shouldReceive('sendAdminNotice')
            ->once()
            ->andReturn(WhatsAppLog::make([
                'id' => 1,
                'status' => 'sent',
                'provider_message_id' => 'wa-123',
                'sent_at' => now(),
                'error_message' => null,
            ]));
        $this->instance(WhatsAppManager::class, $whatsAppManager);

        $response = $this->actingAs($admin)->post(route('admin.notifications.store'), [
            'title' => 'Premium Reminder',
            'body' => 'A fresh mock and mentor pack is ready for you.',
            'type' => 'info',
            'action_url' => '/app/mock',
            'channels' => ['in_app', 'mail', 'whatsapp', 'onesignal'],
            'audience_plan_types' => ['premium'],
            'audience_statuses' => ['active'],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Notification campaign sent. Delivered 3, failed 0, skipped 1.');

        $campaign = AdminNotificationCampaign::query()->first();
        $this->assertNotNull($campaign);
        $this->assertSame(1, $campaign->recipient_count);

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $premiumStudent->id,
            'title' => 'Premium Reminder',
        ]);

        $this->assertSame(4, AdminNotificationDelivery::query()->count());
        $this->assertSame(3, AdminNotificationDelivery::query()->where('status', 'sent')->count());
        $this->assertSame(1, AdminNotificationDelivery::query()->where('status', 'skipped')->count());

        Mail::assertSent(AdminOutboundMessageMail::class, function (AdminOutboundMessageMail $mail) use ($premiumStudent) {
            return $mail->hasTo($premiumStudent->email) && $mail->subjectLine === 'Premium Reminder';
        });
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
