<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PlatformSettingsService
{
    protected const GROUP = 'platform_settings';
    protected const DEFAULT_SUPPORT_EMAIL = 'support@vertexexam.in';
    protected const LEGACY_FROM_ADDRESS = 'noreply@vertexexam.ai';

    protected const DEFAULTS = [
        'branding' => [
            'website_name' => 'Vertex Exam',
            'website_title' => 'Vertex Exam | AI Guided Exam Prep',
            'website_tagline' => 'AI Guided Prep',
            'website_meta_description' => 'Vertex Exam helps aspirants move from diagnostic to guided practice, mocks, revision, and progress tracking across web and Android.',
            'website_logo_path' => null,
            'app_name' => 'Vertex Exam',
            'app_title' => 'Login or Create Account',
            'app_tagline' => 'Please enter correct details',
            'app_logo_path' => null,
            'favicon_path' => null,
        ],
        'ai' => [
            'active_provider' => 'gemini',
            'live_ai_cost' => 1,
            'openai_api_key' => '',
            'openai_model' => 'gpt-4.1-mini',
            'openai_endpoint' => 'https://api.openai.com/v1/chat/completions',
            'openai_timeout' => 20,
            'openai_temperature' => 0.2,
            'openai_max_output_tokens' => 320,
            'gemini_api_key' => '',
            'gemini_model' => 'gemini-1.5-flash',
            'gemini_endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
            'gemini_timeout' => 15,
            'gemini_temperature' => 0.2,
            'gemini_max_output_tokens' => 320,
            'gemini_search_enabled' => true,
            'community_gemini_api_key' => '',
            'community_gemini_model' => 'gemini-1.5-flash-8b',
            'community_gemini_endpoint' => 'https://generativelanguage.googleapis.com/v1beta',
            'community_gemini_timeout' => 8,
        ],
        'ai_questions' => [
            'active_provider' => 'gemini',
            'openai_api_key' => '',
            'openai_model' => 'gpt-4.1-mini',
            'openai_endpoint' => 'https://api.openai.com/v1/chat/completions',
            'openai_timeout' => 40,
            'openai_temperature' => 0.3,
            'openai_max_output_tokens' => 8192,
            'gemini_api_key' => '',
            'gemini_model' => 'gemini-2.5-flash',
            'gemini_endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
            'gemini_timeout' => 40,
            'gemini_temperature' => 0.2,
            'gemini_max_output_tokens' => 8192,
            'prompt_version' => 'v1',
        ],
        'smtp' => [
            'enabled' => false,
            'host' => '',
            'port' => 587,
            'encryption' => 'tls',
            'username' => '',
            'password' => '',
            'from_name' => 'Vertex Exam',
            'from_address' => self::DEFAULT_SUPPORT_EMAIL,
            'timeout' => 15,
            'imap_enabled' => false,
            'imap_host' => '',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'imap_username' => '',
            'imap_password' => '',
            'imap_timeout' => 15,
        ],
        'whatsapp' => [
            'active_provider' => 'none',
            'meta_enabled' => false,
            'meta_access_token' => '',
            'meta_phone_number_id' => '',
            'meta_business_account_id' => '',
            'meta_verify_token' => '',
            'meta_graph_version' => 'v23.0',
            'template_language' => 'en_US',
            'meta_template_namespace' => '',
            'msg91_enabled' => false,
            'msg91_auth_key' => '',
            'msg91_sender_id' => '',
            'msg91_template_id' => '',
            'msg91_endpoint' => 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
            'msg91_template_ids' => [
                'vertex_otp_register' => '',
                'vertex_result_ready' => '',
                'vertex_trial_ending' => '',
                'vertex_plan_expiry' => '',
                'vertex_payment_success' => '',
                'vertex_admin_notice' => '',
            ],
        ],
        'payments' => [
            'cashfree_enabled' => false,
            'cashfree_app_id' => '',
            'cashfree_secret_key' => '',
            'cashfree_environment' => 'sandbox',
            'cashfree_return_url' => '',
            'cashfree_mobile_return_url' => '',
            'cashfree_notify_url' => '',
            'cashfree_webhook_secret' => '',
            'upgrade_mode' => 'website_redirect',
        ],
        'onesignal' => [
            'enabled' => false,
            'app_id' => '',
            'rest_api_key' => '',
            'user_auth_key' => '',
            'android_channel_id' => '',
        ],
        'home_banners' => [
            'limit' => 4,
        ],
        'vini' => [
            'enabled' => true,
            'gemini_model' => 'gemini-2.5-flash',
            'daily_api_limit' => 5,
            'daily_free_clarifications' => 1,
            'search_threshold' => 0.7,
            'premium_monthly_credits' => 50,
            'review_enabled' => true,
            'subject_percentile_min_sample' => 50,
            'mock_subject_time_defaults' => [
                'general' => ['easy' => 15, 'medium' => 20, 'hard' => 25],
                'mathematics' => ['easy' => 45, 'medium' => 65, 'hard' => 90],
                'logical-reasoning' => ['easy' => 45, 'medium' => 65, 'hard' => 90],
            ],
            'mock_subject_time_overrides' => [],
        ],
        'partner' => [
            'half_yearly_mrp' => 399,
            'yearly_mrp' => 599,
            'half_yearly_standard_price' => 399,
            'yearly_standard_price' => 599,
            'half_yearly_referral_price' => 399,
            'yearly_referral_price' => 599,
            'half_yearly_commission_amount' => 65,
            'yearly_commission_amount' => 150,
            'default_commission_percentage' => 0,
            'default_tds_percentage' => 5,
            'minimum_withdrawal' => 500,
            'current_agreement_version' => 1,
            'agreement_template_html' => '',
        ],
    ];

    protected const SECRET_FIELDS = [
        'ai' => ['openai_api_key', 'gemini_api_key', 'community_gemini_api_key'],
        'ai_questions' => ['openai_api_key', 'gemini_api_key'],
        'smtp' => ['username', 'password', 'imap_username', 'imap_password'],
        'whatsapp' => ['meta_access_token', 'meta_verify_token', 'msg91_auth_key'],
        'payments' => ['cashfree_app_id', 'cashfree_secret_key', 'cashfree_webhook_secret'],
        'onesignal' => ['app_id', 'rest_api_key', 'user_auth_key'],
    ];

    protected ?array $sectionCache = null;

    public function all(): array
    {
        return collect(array_keys(self::DEFAULTS))
            ->mapWithKeys(fn (string $section) => [$section => $this->section($section)])
            ->all();
    }

    public function section(string $section): array
    {
        if (! array_key_exists($section, self::DEFAULTS)) {
            return [];
        }

        $runningUnitTests = app()->runningUnitTests();

        if (! $runningUnitTests && $this->sectionCache !== null && array_key_exists($section, $this->sectionCache)) {
            return $this->sectionCache[$section];
        }

        $resolver = function () use ($section) {
            $value = $this->readValue($section);
            $defaults = $this->defaultsFor($section);
            $resolved = array_merge($defaults, Arr::only($value, array_keys($defaults)));

            return $this->normalizeSection($section, $resolved);
        };

        if ($runningUnitTests) {
            $resolved = $resolver();
        } else {
            try {
                $resolved = Cache::rememberForever($this->cacheKey($section), $resolver);
            } catch (Throwable) {
                $resolved = $resolver();
            }
        }

        if (! $runningUnitTests) {
            $this->sectionCache ??= [];
            $this->sectionCache[$section] = $resolved;
        }

        return $resolved;
    }

    public function save(string $section, array $payload): array
    {
        if (! array_key_exists($section, self::DEFAULTS)) {
            return [];
        }

        $current = $this->section($section);
        $merged = array_merge($current, Arr::only($payload, array_keys(self::DEFAULTS[$section])));

        $record = $this->recordFor($section) ?? new SystemSetting([
            'group' => self::GROUP,
            'key' => $this->recordKey($section),
        ]);

        $record->value = $this->encryptSecrets($section, $merged);
        $record->save();

        $this->sectionCache = null;
        if (! app()->runningUnitTests()) {
            try {
                Cache::forget($this->cacheKey($section));
            } catch (Throwable) {
                // Fall back silently when cache storage is temporarily unavailable.
            }
        }

        return $this->section($section);
    }

    public function storeImage(UploadedFile $file, string $prefix): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');

        return $file->storeAs('platform-settings', $prefix.'-'.time().'.'.$extension, 'public');
    }

    public function publicBranding(): array
    {
        $branding = $this->section('branding');
        $defaultLogoUrl = $this->normalizePublicAssetUrl($this->defaultBrandingAssetUrl('images/brand/logo-192.png'));
        $defaultFaviconUrl = $this->normalizePublicAssetUrl($this->defaultBrandingAssetUrl('favicon-32x32.png'));

        return [
            'website_name' => $branding['website_name'],
            'website_title' => $branding['website_title'],
            'website_tagline' => $branding['website_tagline'],
            'website_meta_description' => $branding['website_meta_description'],
            'website_logo_url' => $this->assetUrl($branding['website_logo_path']) ?: $defaultLogoUrl,
            'app_name' => $branding['app_name'],
            'app_title' => $branding['app_title'],
            'app_tagline' => $branding['app_tagline'],
            'app_logo_url' => $this->assetUrl($branding['app_logo_path']) ?: $defaultLogoUrl,
            'favicon_url' => $this->assetUrl($branding['favicon_path']) ?: $defaultFaviconUrl,
            'brand_initial' => strtoupper(substr(trim((string) $branding['website_name']) ?: 'V', 0, 1)),
        ];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $section = array_shift($segments);

        if (! $section || ! array_key_exists($section, self::DEFAULTS)) {
            return $default;
        }

        $value = $this->section($section);
        if (empty($segments)) {
            return $value ?: $default;
        }

        return data_get($value, implode('.', $segments), $default);
    }

    public function applyRuntimeConfig(): void
    {
        $branding = $this->publicBranding();
        $ai = $this->section('ai');
        $smtp = $this->section('smtp');
        $smtpFromAddress = $this->resolveSmtpFromAddress($smtp);
        $whatsapp = $this->section('whatsapp');
        $payments = $this->section('payments');
        $onesignal = $this->section('onesignal');
        $vini = $this->section('vini');
        $cashfreeConfig = array_merge((array) config('services.cashfree', []), [
            'enabled' => (bool) data_get($payments, 'cashfree_enabled', false),
            'app_id' => (string) data_get($payments, 'cashfree_app_id', ''),
            'secret_key' => (string) data_get($payments, 'cashfree_secret_key', ''),
            'environment' => (string) data_get($payments, 'cashfree_environment', 'sandbox'),
            'return_url' => (string) data_get($payments, 'cashfree_return_url', ''),
            'mobile_return_url' => (string) data_get($payments, 'cashfree_mobile_return_url', config('services.cashfree.mobile_return_url', '')),
            'notify_url' => (string) data_get($payments, 'cashfree_notify_url', ''),
            'webhook_secret' => (string) data_get($payments, 'cashfree_webhook_secret', ''),
            'upgrade_mode' => (string) data_get($payments, 'upgrade_mode', 'website_redirect'),
        ]);
        $whatsappCatalog = app(WhatsAppTemplateCatalog::class)->definitions($whatsapp['template_language'] ?: 'en_US');
        $communityGeminiApiKey = (string) data_get($ai, 'community_gemini_api_key', '');
        $communityGeminiModel = (string) data_get($ai, 'community_gemini_model', 'gemini-1.5-flash-8b');
        $communityGeminiEndpoint = $this->normalizeGeminiBaseUrl((string) data_get($ai, 'community_gemini_endpoint', data_get($ai, 'gemini_endpoint', 'https://generativelanguage.googleapis.com/v1beta')));
        $communityGeminiTimeout = (int) data_get($ai, 'community_gemini_timeout', 8);

        config([
            'app.name' => $branding['website_name'],
            'services.platform.branding' => $branding,
            'services.ai.active_provider' => $ai['active_provider'],
            'services.ai.live_cost' => (int) $ai['live_ai_cost'],
            'services.ai.openai' => [
                'api_key' => $ai['openai_api_key'],
                'model' => $ai['openai_model'],
                'endpoint' => $ai['openai_endpoint'],
                'timeout' => (int) $ai['openai_timeout'],
                'temperature' => (float) $ai['openai_temperature'],
                'max_output_tokens' => (int) $ai['openai_max_output_tokens'],
            ],
            'vini.gemini.enabled' => $ai['active_provider'] === 'gemini' && filled($ai['gemini_api_key']),
            'vini.gemini.api_key' => $ai['gemini_api_key'],
            'vini.gemini.model' => $ai['gemini_model'],
            'vini.gemini.endpoint' => $ai['gemini_endpoint'],
            'vini.gemini.timeout' => (int) $ai['gemini_timeout'],
            'vini.gemini.temperature' => (float) $ai['gemini_temperature'],
            'vini.gemini.max_output_tokens' => (int) $ai['gemini_max_output_tokens'],
            'vini.gemini.current_affairs_search_enabled' => (bool) $ai['gemini_search_enabled'],
            'vini.credits.gemini_cost' => (int) $ai['live_ai_cost'],
            'moderation.gemini.api_key' => $communityGeminiApiKey !== '' ? $communityGeminiApiKey : $ai['gemini_api_key'],
            'moderation.gemini.model' => $communityGeminiModel,
            'moderation.gemini.base_url' => $communityGeminiEndpoint,
            'moderation.gemini.timeout_seconds' => max(3, $communityGeminiTimeout),
            'vini.enabled' => (bool) $vini['enabled'],
            'vini.gemini.model' => $vini['gemini_model'] ?: $ai['gemini_model'],
            'vini.limits.daily_api_limit' => (int) $vini['daily_api_limit'],
            'vini.limits.daily_free_clarifications' => (int) $vini['daily_free_clarifications'],
            'vini.search.threshold' => (float) $vini['search_threshold'],
            'vini.credits.premium_monthly' => (int) $vini['premium_monthly_credits'],
            'vini.review.enabled' => (bool) $vini['review_enabled'],
            'vini.subjects.percentile_min_sample' => (int) data_get($vini, 'subject_percentile_min_sample', 50),
            'vini.subjects.time_defaults' => (array) data_get($vini, 'mock_subject_time_defaults', []),
            'vini.subjects.time_overrides' => (array) data_get($vini, 'mock_subject_time_overrides', []),
            'services.whatsapp' => [
                'active_provider' => $whatsapp['active_provider'],
                'template_language' => $whatsapp['template_language'],
                'meta_template_namespace' => $whatsapp['meta_template_namespace'],
                'marketing_enabled' => false,
                'templates' => $whatsappCatalog,
                'meta' => [
                    'enabled' => (bool) $whatsapp['meta_enabled'],
                    'access_token' => $whatsapp['meta_access_token'],
                    'phone_number_id' => $whatsapp['meta_phone_number_id'],
                    'business_account_id' => $whatsapp['meta_business_account_id'],
                    'verify_token' => $whatsapp['meta_verify_token'],
                    'graph_version' => $whatsapp['meta_graph_version'],
                ],
                'msg91' => [
                    'enabled' => (bool) $whatsapp['msg91_enabled'],
                    'auth_key' => $whatsapp['msg91_auth_key'],
                    'sender_id' => $whatsapp['msg91_sender_id'],
                    'template_id' => $whatsapp['msg91_template_id'],
                    'endpoint' => $whatsapp['msg91_endpoint'],
                    'template_ids' => $whatsapp['msg91_template_ids'],
                ],
            ],
            'services.msg91' => [
                'authkey' => $whatsapp['msg91_auth_key'],
                'number' => $whatsapp['msg91_sender_id'],
                'endpoint' => $whatsapp['msg91_endpoint'],
                'timeout' => 20,
            ],
            'services.cashfree' => $cashfreeConfig,
            'services.onesignal' => [
                'enabled' => (bool) $onesignal['enabled'],
                'app_id' => $onesignal['app_id'],
                'rest_api_key' => $onesignal['rest_api_key'],
                'user_auth_key' => $onesignal['user_auth_key'],
                'android_channel_id' => $onesignal['android_channel_id'],
            ],
            'services.mailbox' => [
                'incoming' => [
                    'enabled' => (bool) $smtp['imap_enabled'],
                    'host' => $smtp['imap_host'],
                    'port' => (int) $smtp['imap_port'],
                    'encryption' => $smtp['imap_encryption'] ?: null,
                    'username' => $smtp['imap_username'] ?: null,
                    'password' => $smtp['imap_password'] ?: null,
                    'timeout' => (int) $smtp['imap_timeout'],
                ],
                'outgoing' => [
                    'enabled' => (bool) $smtp['enabled'],
                    'host' => $smtp['host'],
                    'port' => (int) $smtp['port'],
                    'encryption' => $smtp['encryption'] ?: null,
                    'username' => $smtp['username'] ?: null,
                    'password' => $smtp['password'] ?: null,
                    'timeout' => (int) $smtp['timeout'],
                    'from_name' => $smtp['from_name'] ?: $branding['website_name'],
                    'from_address' => $smtpFromAddress,
                ],
            ],
        ]);

        if (! $smtp['enabled']) {
            return;
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.scheme' => $smtp['encryption'] === 'ssl' ? 'smtps' : null,
            'mail.mailers.smtp.host' => $smtp['host'],
            'mail.mailers.smtp.port' => (int) $smtp['port'],
            'mail.mailers.smtp.encryption' => $smtp['encryption'] ?: null,
            'mail.mailers.smtp.username' => $smtp['username'] ?: null,
            'mail.mailers.smtp.password' => $smtp['password'] ?: null,
            'mail.mailers.smtp.timeout' => (int) $smtp['timeout'],
            'mail.from.address' => $smtpFromAddress,
            'mail.from.name' => $smtp['from_name'] ?: $branding['website_name'],
        ]);
    }

    protected function normalizeGeminiBaseUrl(string $url): string
    {
        $normalized = rtrim(trim($url), '/');

        if (str_ends_with($normalized, '/models')) {
            return substr($normalized, 0, -7);
        }

        return $normalized;
    }

    protected function readValue(string $section): array
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return [];
            }

            $record = $this->recordFor($section);
            if (! $record || ! is_array($record->value)) {
                return [];
            }

            return $this->decryptSecrets($section, $record->value);
        } catch (Throwable) {
            return [];
        }
    }

    protected function recordFor(string $section): ?SystemSetting
    {
        return SystemSetting::query()
            ->where('key', $this->recordKey($section))
            ->first();
    }

    protected function recordKey(string $section): string
    {
        return 'platform_settings.'.$section;
    }

    protected function cacheKey(string $section): string
    {
        return 'platform_settings.section.'.$section;
    }

    protected function encryptSecrets(string $section, array $payload): array
    {
        foreach (self::SECRET_FIELDS[$section] ?? [] as $field) {
            $value = $payload[$field] ?? '';
            $payload[$field] = $value === ''
                ? ''
                : ['encrypted' => true, 'payload' => Crypt::encryptString((string) $value)];
        }

        return $payload;
    }

    protected function decryptSecrets(string $section, array $payload): array
    {
        foreach (self::SECRET_FIELDS[$section] ?? [] as $field) {
            $value = $payload[$field] ?? '';
            if (! is_array($value) || ! ($value['encrypted'] ?? false) || ! isset($value['payload'])) {
                continue;
            }

            try {
                $payload[$field] = Crypt::decryptString((string) $value['payload']);
            } catch (Throwable) {
                $payload[$field] = '';
            }
        }

        return $payload;
    }

    protected function assetUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $url = $this->normalizePublicAssetUrl(asset('storage/'.$path));
        $absolutePath = storage_path('app/public/'.$path);

        if (! is_file($absolutePath)) {
            return $url;
        }

        return $url.'?v='.filemtime($absolutePath);
    }

    protected function normalizePublicAssetUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $shouldUseHttps = false;

        if (app()->bound('request')) {
            $request = request();
            $forwardedProto = strtolower((string) $request->headers->get('x-forwarded-proto', ''));

            $shouldUseHttps = $request->isSecure() || str_contains($forwardedProto, 'https');
        }

        if (! $shouldUseHttps) {
            $appUrl = strtolower((string) config('app.url', ''));
            $shouldUseHttps = str_starts_with($appUrl, 'https://');
        }

        if (! $shouldUseHttps || ! str_starts_with(strtolower($url), 'http://')) {
            return $url;
        }

        return 'https://'.substr($url, 7);
    }

    protected function defaultsFor(string $section): array
    {
        $defaults = self::DEFAULTS[$section];

        if ($section !== 'payments') {
            return $defaults;
        }

        return array_merge($defaults, [
            'cashfree_enabled' => (bool) config('services.cashfree.enabled', false),
            'cashfree_app_id' => (string) config('services.cashfree.app_id', ''),
            'cashfree_secret_key' => (string) config('services.cashfree.secret_key', ''),
            'cashfree_environment' => (string) config('services.cashfree.environment', 'sandbox'),
            'cashfree_return_url' => (string) config('services.cashfree.return_url', ''),
            'cashfree_mobile_return_url' => (string) config('services.cashfree.mobile_return_url', ''),
            'cashfree_notify_url' => (string) config('services.cashfree.notify_url', ''),
            'cashfree_webhook_secret' => (string) config('services.cashfree.webhook_secret', ''),
            'upgrade_mode' => (string) config('services.cashfree.upgrade_mode', 'website_redirect'),
        ]);
    }

    protected function defaultBrandingAssetUrl(string $path): string
    {
        if (app()->bound('request')) {
            $request = request();
            return $request->isSecure()
                ? secure_asset($path)
                : asset($path);
        }

        return secure_asset($path);
    }

    protected function normalizeSection(string $section, array $resolved): array
    {
        if ($section === 'smtp') {
            $resolved['from_address'] = $this->resolveSmtpFromAddress($resolved);

            return $resolved;
        }

        if ($section === 'vini') {
            $resolved['daily_api_limit'] = max(1, (int) ($resolved['daily_api_limit'] ?? 5));
            $resolved['daily_free_clarifications'] = max(0, (int) ($resolved['daily_free_clarifications'] ?? 1));
            $resolved['search_threshold'] = max(0.1, min(1.0, (float) ($resolved['search_threshold'] ?? 0.7)));
            $resolved['premium_monthly_credits'] = max(0, (int) ($resolved['premium_monthly_credits'] ?? 50));
            $resolved['subject_percentile_min_sample'] = max(1, (int) ($resolved['subject_percentile_min_sample'] ?? 50));
            $resolved['mock_subject_time_defaults'] = $this->normalizeMockSubjectTimeProfiles((array) ($resolved['mock_subject_time_defaults'] ?? []), true);
            $resolved['mock_subject_time_overrides'] = $this->normalizeMockSubjectTimeProfiles((array) ($resolved['mock_subject_time_overrides'] ?? []), false);

            return $resolved;
        }

        if ($section !== 'whatsapp') {
            return $resolved;
        }

        $templateIds = array_merge(
            self::DEFAULTS['whatsapp']['msg91_template_ids'],
            (array) ($resolved['msg91_template_ids'] ?? [])
        );

        if (
            ($templateIds['vertex_otp_register'] ?? '') === ''
            && filled($templateIds['vertex_otp_login'] ?? '')
        ) {
            $templateIds['vertex_otp_register'] = $templateIds['vertex_otp_login'];
        }

        unset($templateIds['vertex_otp_login']);

        $resolved['msg91_template_ids'] = $templateIds;

        return $resolved;
    }

    protected function resolveSmtpFromAddress(array $smtp): string
    {
        $configured = trim((string) ($smtp['from_address'] ?? ''));
        $username = trim((string) ($smtp['username'] ?? ''));

        if ($configured !== '' && ! ($configured === self::LEGACY_FROM_ADDRESS && filter_var($username, FILTER_VALIDATE_EMAIL))) {
            return $configured;
        }

        if (filter_var($username, FILTER_VALIDATE_EMAIL)) {
            return $username;
        }

        return self::DEFAULT_SUPPORT_EMAIL;
    }

    protected function normalizeMockSubjectTimeProfiles(array $profiles, bool $allowReservedKeys): array
    {
        $normalized = [];

        foreach ($profiles as $subjectKey => $row) {
            $key = mb_strtolower(trim((string) $subjectKey), 'UTF-8');
            if ($key === '') {
                continue;
            }

            if (! $allowReservedKeys && in_array($key, ['general'], true)) {
                continue;
            }

            $normalized[$key] = [
                'easy' => max(1, (int) data_get($row, 'easy', 15)),
                'medium' => max(1, (int) data_get($row, 'medium', 20)),
                'hard' => max(1, (int) data_get($row, 'hard', 25)),
            ];
        }

        return $normalized;
    }
}
