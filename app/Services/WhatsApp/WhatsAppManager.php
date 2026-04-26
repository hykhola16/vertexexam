<?php

namespace App\Services\WhatsApp;

use App\Models\MockAttempt;
use App\Models\User;
use App\Models\WhatsAppLog;
use App\Services\PlatformSettingsService;
use App\Services\WhatsApp\Providers\MetaWhatsAppProvider;
use App\Services\WhatsApp\Providers\Msg91WhatsAppProvider;
use App\Services\WhatsApp\Providers\NullWhatsAppProvider;
use App\Services\WhatsApp\Providers\WhatsAppProvider;
use App\Services\WhatsAppTemplateCatalog;
use Illuminate\Support\Arr;
use Throwable;

class WhatsAppManager
{
    public function __construct(
        protected WhatsAppTemplateCatalog $catalog,
        protected PlatformSettingsService $platformSettings,
        protected PhoneNumberFormatter $phoneNumberFormatter,
        protected MetaWhatsAppProvider $metaProvider,
        protected Msg91WhatsAppProvider $msg91Provider,
        protected NullWhatsAppProvider $nullProvider,
    ) {
    }

    public function sendTemplate(string $templateName, string $phone, array $bindings, array $context = [], ?User $user = null): WhatsAppLog
    {
        $this->platformSettings->applyRuntimeConfig();
        $template = $this->catalog->definitions(config('services.whatsapp.template_language', 'en_US'))[$templateName] ?? null;
        $normalizedPhone = $this->phoneNumberFormatter->normalize($phone);
        $provider = $this->resolveProvider();

        $log = WhatsAppLog::query()->create([
            'user_id' => $user?->id,
            'provider' => $provider->providerKey(),
            'template_name' => $templateName,
            'template_category' => $template['category'] ?? null,
            'recipient_phone' => $phone,
            'normalized_phone' => $normalizedPhone,
            'status' => 'queued',
            'context' => $context,
        ]);

        if (! $template) {
            $log->update([
                'status' => 'failed',
                'error_message' => 'Unknown WhatsApp template: '.$templateName,
            ]);

            return $log->fresh();
        }

        if (! $normalizedPhone) {
            $log->update([
                'status' => 'skipped',
                'error_message' => 'Phone number is missing or invalid.',
            ]);

            return $log->fresh();
        }

        try {
            $result = $provider->sendTemplate($normalizedPhone, $template, $bindings, $context);

            $log->update([
                'status' => 'sent',
                'provider_message_id' => $result['message_id'] ?? null,
                'request_payload' => $result['request'] ?? null,
                'response_payload' => $result['response'] ?? null,
                'sent_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $log->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ]);
        }

        return $log->fresh();
    }

    public function sendRegistrationOtp(string $phone, string $otp, array $context = [], ?User $user = null): WhatsAppLog
    {
        return $this->sendTemplate('vertex_otp_register', $phone, [1 => $otp], $context, $user);
    }

    public function sendResultReady(MockAttempt $attempt): ?WhatsAppLog
    {
        $attempt->loadMissing('user', 'mockTest');

        if (! filled($attempt->user?->phone)) {
            return null;
        }

        return $this->sendTemplate('vertex_result_ready', $this->qualifyUserPhone($attempt->user), [
            1 => $attempt->user->name,
            2 => (string) ($attempt->score ?? 0),
            3 => (string) (($attempt->mockTest?->question_count ?? 0) * ((float) Arr::get($attempt->mockTest?->meta ?? [], 'mark_per_question', 4))),
        ], [
            'mock_attempt_id' => $attempt->id,
            'mock_test_id' => $attempt->mock_test_id,
            'event' => 'result_ready',
        ], $attempt->user);
    }

    public function sendTrialEnding(User $user, int $daysLeft): ?WhatsAppLog
    {
        if (! filled($user->phone)) {
            return null;
        }

        return $this->sendTemplate('vertex_trial_ending', $this->qualifyUserPhone($user), [
            1 => $user->name,
            2 => (string) $daysLeft,
        ], [
            'event' => 'trial_ending',
            'days_left' => $daysLeft,
            'trial_ends_at' => optional($user->trial_ends_at)->toDateString(),
        ], $user);
    }

    public function sendPlanExpiry(User $user): ?WhatsAppLog
    {
        if (! filled($user->phone) || ! $user->premium_ends_at) {
            return null;
        }

        return $this->sendTemplate('vertex_plan_expiry', $this->qualifyUserPhone($user), [
            1 => $user->name,
            2 => $user->premium_ends_at->toDateString(),
        ], [
            'event' => 'plan_expiry',
            'premium_ends_at' => $user->premium_ends_at->toDateString(),
        ], $user);
    }

    public function sendPaymentSuccess(User $user, string $planName, array $context = []): ?WhatsAppLog
    {
        if (! filled($user->phone)) {
            return null;
        }

        return $this->sendTemplate('vertex_payment_success', $this->qualifyUserPhone($user), [
            1 => $user->name,
            2 => $planName,
        ], $context + ['event' => 'payment_success'], $user);
    }

    public function sendAdminNotice(User $user, string $noticeTitle, array $context = []): ?WhatsAppLog
    {
        if (! filled($user->phone)) {
            return null;
        }

        return $this->sendTemplate('vertex_admin_notice', $this->qualifyUserPhone($user), [
            1 => $user->name,
            2 => $noticeTitle,
        ], $context + ['event' => 'admin_notice'], $user);
    }

    protected function qualifyUserPhone(User $user): string
    {
        return $this->phoneNumberFormatter->display($user->phone, $user->phone_country_code)
            ?: (string) $user->phone;
    }

    protected function resolveProvider(): WhatsAppProvider
    {
        return match ((string) config('services.whatsapp.active_provider', 'none')) {
            'meta' => $this->metaProvider,
            'msg91' => $this->msg91Provider,
            default => $this->nullProvider,
        };
    }
}
