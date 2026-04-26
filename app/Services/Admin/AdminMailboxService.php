<?php

namespace App\Services\Admin;

use App\Mail\AdminOutboundMessageMail;
use App\Models\AdminMailMessage;
use App\Models\AdminMailThread;
use App\Models\User;
use App\Services\PlatformSettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class AdminMailboxService
{
    public function __construct(
        protected PlatformSettingsService $platformSettings,
        protected AdminAudienceResolver $audienceResolver,
    ) {
    }

    public function syncStatus(): array
    {
        $smtp = $this->platformSettings->section('smtp');
        $imapConfigured = (bool) ($smtp['imap_enabled'] ?? false) && filled($smtp['imap_host'] ?? null) && filled($smtp['imap_username'] ?? null);
        $imapLoaded = extension_loaded('imap');

        return [
            'imap_extension_loaded' => $imapLoaded,
            'imap_configured' => $imapConfigured,
            'inbox_sync_ready' => $imapLoaded && $imapConfigured,
            'message' => $imapLoaded
                ? ($imapConfigured
                    ? 'IMAP extension and saved inbox settings are both available. External inbox sync is ready for the next integration step.'
                    : 'IMAP extension is available, but inbox host/credentials are not fully saved in admin settings yet.')
                : 'IMAP extension is not installed on this server, so external mailbox inbox sync is currently unavailable. Compose, sent history, and replies still work from this workspace.',
        ];
    }

    public function compose(User $admin, array $payload): array
    {
        $recipients = $this->resolveRecipients($payload);
        $subject = trim((string) $payload['subject']);
        $body = trim((string) $payload['body']);

        $results = [];
        foreach ($recipients as $recipient) {
            $results[] = $this->deliverMessage($admin, $recipient, $subject, $body);
        }

        return $results;
    }

    public function reply(User $admin, AdminMailThread $thread, array $payload): AdminMailMessage
    {
        $subject = trim((string) ($payload['subject'] ?? $thread->subject));
        if (! Str::startsWith(Str::lower($subject), 're:')) {
            $subject = 'Re: '.$subject;
        }

        $recipient = [
            'user' => $thread->recipient,
            'name' => $thread->recipient_name,
            'email' => $thread->recipient_email,
            'thread' => $thread,
        ];

        return $this->deliverMessage($admin, $recipient, $subject, trim((string) $payload['body']));
    }

    public function parseManualEmails(?string $value): array
    {
        return collect(preg_split('/[\s,;]+/', (string) $value) ?: [])
            ->map(fn ($email) => Str::lower(trim((string) $email)))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values()
            ->all();
    }

    protected function resolveRecipients(array $payload): Collection
    {
        $audience = [
            'plan_types' => $payload['audience_plan_types'] ?? [],
            'statuses' => $payload['audience_statuses'] ?? [],
        ];

        $selectedUsers = $this->audienceResolver->resolve($audience, $payload['recipient_user_ids'] ?? []);
        $manualEmails = $this->parseManualEmails($payload['manual_emails'] ?? null);

        $userRecipients = $selectedUsers
            ->filter(fn (User $user) => filled($user->email))
            ->map(fn (User $user) => [
                'user' => $user,
                'name' => $user->name,
                'email' => $user->email,
            ]);

        $manualRecipients = collect($manualEmails)->map(fn (string $email) => [
            'user' => null,
            'name' => null,
            'email' => $email,
        ]);

        return $userRecipients
            ->concat($manualRecipients)
            ->unique(fn (array $recipient) => Str::lower($recipient['email']))
            ->values();
    }

    protected function deliverMessage(User $admin, array $recipient, string $subject, string $body): AdminMailMessage
    {
        $this->platformSettings->applyRuntimeConfig();
        $branding = $this->platformSettings->publicBranding();

        $thread = $recipient['thread'] ?? AdminMailThread::query()->firstOrCreate(
            ['recipient_email' => Str::lower($recipient['email'])],
            [
                'recipient_user_id' => $recipient['user']?->id,
                'created_by_admin_id' => $admin->id,
                'recipient_name' => $recipient['name'],
                'subject' => $subject,
                'status' => 'active',
                'sync_status' => $this->syncStatus()['inbox_sync_ready'] ? 'imap_ready' : 'local_only',
                'last_direction' => 'outgoing',
            ]
        );

        $message = $thread->messages()->create([
            'admin_user_id' => $admin->id,
            'recipient_user_id' => $recipient['user']?->id,
            'direction' => 'outgoing',
            'status' => 'queued',
            'from_name' => config('mail.from.name'),
            'from_email' => config('mail.from.address'),
            'to_name' => $recipient['name'],
            'to_email' => Str::lower($recipient['email']),
            'subject' => $subject,
            'body' => $body,
            'meta' => [
                'sync_status' => $thread->sync_status,
            ],
        ]);

        try {
            Mail::to($recipient['email'])->send(new AdminOutboundMessageMail(
                $branding,
                $subject,
                $body,
                config('mail.from.address'),
                config('mail.from.name'),
            ));

            $message->forceFill([
                'status' => 'sent',
                'sent_at' => now(),
            ])->save();
        } catch (Throwable $exception) {
            $message->forceFill([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ])->save();
        }

        $thread->forceFill([
            'recipient_user_id' => $recipient['user']?->id ?: $thread->recipient_user_id,
            'created_by_admin_id' => $thread->created_by_admin_id ?: $admin->id,
            'recipient_name' => $recipient['name'] ?: $thread->recipient_name,
            'subject' => $subject,
            'last_message_at' => $message->sent_at ?: $message->created_at,
            'last_direction' => 'outgoing',
        ])->save();

        return $message->fresh();
    }
}
