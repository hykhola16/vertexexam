<?php

namespace App\Services\Admin;

use App\Events\AppNotificationCreated;
use App\Mail\AdminOutboundMessageMail;
use App\Models\AdminNotificationCampaign;
use App\Models\AdminNotificationDelivery;
use App\Models\AppNotification;
use App\Models\User;
use App\Services\PlatformSettingsService;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AdminNotificationService
{
    public function __construct(
        protected AdminAudienceResolver $audienceResolver,
        protected PlatformSettingsService $platformSettings,
        protected WhatsAppManager $whatsAppManager,
        protected OneSignalNotificationService $oneSignal,
    ) {
    }

    public function send(User $admin, array $payload): AdminNotificationCampaign
    {
        $channels = collect($payload['channels'] ?? [])->filter()->unique()->values();
        $recipients = $this->resolveRecipients($payload);

        $campaign = AdminNotificationCampaign::query()->create([
            'admin_user_id' => $admin->id,
            'title' => trim((string) $payload['title']),
            'body' => trim((string) $payload['body']),
            'type' => $payload['type'] ?? 'info',
            'action_url' => $payload['action_url'] ?: null,
            'channels' => $channels->all(),
            'audience' => [
                'plan_types' => array_values($payload['audience_plan_types'] ?? []),
                'statuses' => array_values($payload['audience_statuses'] ?? []),
                'recipient_user_ids' => array_values($payload['recipient_user_ids'] ?? []),
            ],
            'recipient_count' => $recipients->count(),
            'status' => 'processing',
            'meta' => [
                'onesignal_requires_external_id' => true,
            ],
        ]);

        foreach ($recipients as $recipient) {
            foreach ($channels as $channel) {
                $this->deliver($campaign, $recipient, (string) $channel);
            }
        }

        $campaign->forceFill([
            'status' => 'sent',
            'sent_at' => now(),
        ])->save();

        return $campaign->fresh('deliveries');
    }

    public function recentCampaigns(): Collection
    {
        return AdminNotificationCampaign::query()
            ->with(['admin:id,name', 'deliveries'])
            ->latest()
            ->take(12)
            ->get();
    }

    protected function resolveRecipients(array $payload): Collection
    {
        return $this->audienceResolver->resolve([
            'plan_types' => $payload['audience_plan_types'] ?? [],
            'statuses' => $payload['audience_statuses'] ?? [],
        ], $payload['recipient_user_ids'] ?? []);
    }

    protected function deliver(AdminNotificationCampaign $campaign, User $user, string $channel): AdminNotificationDelivery
    {
        $delivery = $campaign->deliveries()->create([
            'user_id' => $user->id,
            'channel' => $channel,
            'status' => 'queued',
        ]);

        return match ($channel) {
            'in_app' => $this->deliverInApp($campaign, $user, $delivery),
            'mail' => $this->deliverMail($campaign, $user, $delivery),
            'whatsapp' => $this->deliverWhatsApp($campaign, $user, $delivery),
            'onesignal' => $this->deliverOneSignal($campaign, $user, $delivery),
            default => $this->markSkipped($delivery, 'Unknown delivery channel.'),
        };
    }

    protected function deliverInApp(AdminNotificationCampaign $campaign, User $user, AdminNotificationDelivery $delivery): AdminNotificationDelivery
    {
        $notification = AppNotification::query()->create([
            'user_id' => $user->id,
            'exam_id' => $user->selected_exam_id,
            'segment' => $user->plan_type,
            'title' => $campaign->title,
            'body' => $campaign->body,
            'type' => $campaign->type,
            'action_url' => $campaign->action_url,
            'published_at' => now(),
        ]);

        dispatch(function () use ($notification): void {
            try {
                event(new AppNotificationCreated($notification));
            } catch (Throwable $exception) {
                report($exception);
            }
        })->afterResponse();

        $delivery->forceFill([
            'status' => 'sent',
            'delivered_at' => now(),
        ])->save();

        return $delivery;
    }

    protected function deliverMail(AdminNotificationCampaign $campaign, User $user, AdminNotificationDelivery $delivery): AdminNotificationDelivery
    {
        $this->platformSettings->applyRuntimeConfig();

        try {
            Mail::to($user->email)->send(new AdminOutboundMessageMail(
                $this->platformSettings->publicBranding(),
                $campaign->title,
                $campaign->body,
            ));

            $delivery->forceFill([
                'status' => 'sent',
                'delivered_at' => now(),
            ])->save();
        } catch (Throwable $exception) {
            $delivery->forceFill([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ])->save();
        }

        return $delivery;
    }

    protected function deliverWhatsApp(AdminNotificationCampaign $campaign, User $user, AdminNotificationDelivery $delivery): AdminNotificationDelivery
    {
        $log = $this->whatsAppManager->sendAdminNotice($user, $campaign->title, [
            'campaign_id' => $campaign->id,
            'body' => $campaign->body,
            'action_url' => $campaign->action_url,
        ]);

        if (! $log) {
            return $this->markSkipped($delivery, 'User does not have a WhatsApp number.');
        }

        $delivery->forceFill([
            'status' => $log->status,
            'external_message_id' => $log->provider_message_id,
            'delivered_at' => $log->status === 'sent' ? ($log->sent_at ?: now()) : null,
            'error_message' => $log->error_message,
            'meta' => [
                'whatsapp_log_id' => $log->id,
            ],
        ])->save();

        return $delivery;
    }

    protected function deliverOneSignal(AdminNotificationCampaign $campaign, User $user, AdminNotificationDelivery $delivery): AdminNotificationDelivery
    {
        $result = $this->oneSignal->send($user, $campaign->title, $campaign->body, $campaign->action_url);

        $delivery->forceFill([
            'status' => $result['status'],
            'external_message_id' => $result['message_id'] ?? null,
            'delivered_at' => $result['status'] === 'sent' ? now() : null,
            'error_message' => $result['error_message'] ?? null,
            'meta' => $result['response'] ?? null,
        ])->save();

        return $delivery;
    }

    protected function markSkipped(AdminNotificationDelivery $delivery, string $reason): AdminNotificationDelivery
    {
        $delivery->forceFill([
            'status' => 'skipped',
            'error_message' => $reason,
        ])->save();

        return $delivery;
    }
}
