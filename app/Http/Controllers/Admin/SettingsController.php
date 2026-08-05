<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AdminSettingsTestMail;
use App\Models\PlanAccessRule;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\TaxonomyUserCategoryProgress;
use App\Services\PlatformSettingsService;
use App\Services\WhatsApp\WhatsAppDiagnosticsService;
use App\Services\WhatsApp\WhatsAppManager;
use App\Services\WhatsAppTemplateCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

class SettingsController extends Controller
{
    public function index(PlatformSettingsService $platformSettings, WhatsAppTemplateCatalog $whatsAppTemplateCatalog): View
    {
        $settingsSections = $platformSettings->all();

        return view('admin.settings.index', [
            'planRules' => PlanAccessRule::all(),
            'settingsSections' => $settingsSections,
            'brandingPreview' => $platformSettings->publicBranding(),
            'whatsappTemplates' => $whatsAppTemplateCatalog->definitions(data_get($settingsSections, 'whatsapp.template_language', 'en_US')),
            'whatsappDiagnostics' => session('whatsappDiagnostics'),
            'viniSubjectTimeRows' => $this->buildViniSubjectTimeRows($settingsSections['vini'] ?? []),
        ]);
    }

    public function updateBranding(Request $request, PlatformSettingsService $platformSettings): RedirectResponse
    {
        $data = $request->validate([
            'website_name' => ['required', 'string', 'max:80'],
            'website_title' => ['required', 'string', 'max:120'],
            'website_tagline' => ['required', 'string', 'max:80'],
            'website_meta_description' => ['required', 'string', 'max:255'],
            'app_name' => ['required', 'string', 'max:80'],
            'app_title' => ['required', 'string', 'max:120'],
            'app_tagline' => ['required', 'string', 'max:255'],
            'website_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096', 'dimensions:width=512,height=512'],
            'app_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096', 'dimensions:width=512,height=512'],
            'favicon' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,ico', 'max:4096', 'dimensions:width=512,height=512'],
        ]);

        $payload = collect($data)->except(['website_logo', 'app_logo', 'favicon'])->all();
        $current = $platformSettings->section('branding');

        $payload['website_logo_path'] = $request->hasFile('website_logo')
            ? $platformSettings->storeImage($request->file('website_logo'), 'website-logo')
            : $current['website_logo_path'];
        $payload['app_logo_path'] = $request->hasFile('app_logo')
            ? $platformSettings->storeImage($request->file('app_logo'), 'app-logo')
            : $current['app_logo_path'];
        $payload['favicon_path'] = $request->hasFile('favicon')
            ? $platformSettings->storeImage($request->file('favicon'), 'favicon')
            : $current['favicon_path'];

        $platformSettings->save('branding', $payload);

        return back()->with('status', 'Website and app branding saved.');
    }

    public function updateAi(Request $request, PlatformSettingsService $platformSettings): RedirectResponse
    {
        $data = $request->validate([
            'active_provider' => ['required', Rule::in(['gemini', 'openai'])],
            'live_ai_cost' => ['required', 'integer', 'min:0', 'max:100'],
            'openai_api_key' => ['nullable', 'string', 'max:400'],
            'openai_model' => ['required', 'string', 'max:120'],
            'openai_endpoint' => ['required', 'url', 'max:255'],
            'openai_timeout' => ['required', 'integer', 'min:5', 'max:120'],
            'openai_temperature' => ['required', 'numeric', 'between:0,2'],
            'openai_max_output_tokens' => ['required', 'integer', 'min:64', 'max:4096'],
            'gemini_api_key' => ['nullable', 'string', 'max:400'],
            'gemini_model' => ['required', 'string', 'max:120'],
            'gemini_endpoint' => ['required', 'url', 'max:255'],
            'gemini_timeout' => ['required', 'integer', 'min:5', 'max:120'],
            'gemini_temperature' => ['required', 'numeric', 'between:0,2'],
            'gemini_max_output_tokens' => ['required', 'integer', 'min:64', 'max:4096'],
            'gemini_search_enabled' => ['nullable', 'boolean'],
            'community_gemini_api_key' => ['nullable', 'string', 'max:400'],
            'community_gemini_model' => ['required', 'string', 'max:120'],
            'community_gemini_endpoint' => ['required', 'url', 'max:255'],
            'community_gemini_timeout' => ['required', 'integer', 'min:3', 'max:120'],
        ]);

        $data['gemini_search_enabled'] = $request->boolean('gemini_search_enabled');

        $platformSettings->save('ai', $data);

        return back()->with('status', 'AI provider settings saved.');
    }

    public function updateAiQuestions(Request $request, PlatformSettingsService $platformSettings): RedirectResponse
    {
        $data = $request->validate([
            'active_provider' => ['required', Rule::in(['gemini', 'openai'])],
            'openai_api_key' => ['nullable', 'string', 'max:400'],
            'openai_model' => ['required', 'string', 'max:120'],
            'openai_endpoint' => ['required', 'url', 'max:255'],
            'openai_timeout' => ['required', 'integer', 'min:5', 'max:180'],
            'openai_temperature' => ['required', 'numeric', 'between:0,2'],
            'openai_max_output_tokens' => ['required', 'integer', 'min:256', 'max:65536'],
            'gemini_api_key' => ['nullable', 'string', 'max:400'],
            'gemini_model' => ['required', 'string', 'max:120'],
            'gemini_endpoint' => ['required', 'url', 'max:255'],
            'gemini_timeout' => ['required', 'integer', 'min:5', 'max:180'],
            'gemini_temperature' => ['required', 'numeric', 'between:0,2'],
            'gemini_max_output_tokens' => ['required', 'integer', 'min:256', 'max:65536'],
            'prompt_version' => ['required', 'string', 'max:40'],
        ]);

        $platformSettings->save('ai_questions', $data);

        return back()->with('status', 'AI Questions provider settings saved.');
    }

    public function updateSmtp(Request $request, PlatformSettingsService $platformSettings): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'host' => ['nullable', 'string', 'max:120'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'encryption' => ['nullable', Rule::in(['tls', 'ssl', ''])],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:190'],
            'from_name' => ['required', 'string', 'max:120'],
            'from_address' => ['required', 'email', 'max:190'],
            'timeout' => ['required', 'integer', 'min:5', 'max:120'],
            'imap_enabled' => ['nullable', 'boolean'],
            'imap_host' => ['nullable', 'string', 'max:120'],
            'imap_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'imap_encryption' => ['nullable', Rule::in(['tls', 'ssl', ''])],
            'imap_username' => ['nullable', 'string', 'max:190'],
            'imap_password' => ['nullable', 'string', 'max:190'],
            'imap_timeout' => ['required', 'integer', 'min:5', 'max:120'],
        ]);

        $data['enabled'] = $request->boolean('enabled');
        $data['encryption'] = $data['encryption'] ?: '';
        $data['imap_enabled'] = $request->boolean('imap_enabled');
        $data['imap_encryption'] = $data['imap_encryption'] ?: '';

        $platformSettings->save('smtp', $data);

        return back()->with('status', 'Mail settings saved.');
    }

    public function sendTestMail(Request $request, PlatformSettingsService $platformSettings): RedirectResponse
    {
        $data = $request->validate([
            'test_email' => ['required', 'email', 'max:190'],
        ]);

        try {
            $platformSettings->applyRuntimeConfig();
            $branding = $platformSettings->publicBranding();
            $brandingSection = $platformSettings->section('branding');

            Mail::to($data['test_email'])->send(new AdminSettingsTestMail(
                $branding,
                'This is a test email sent from the admin settings panel.',
                $brandingSection['website_logo_path'] ?? null,
            ));
        } catch (Throwable $exception) {
            return back()
                ->withInput()
                ->withErrors([
                    'test_email' => $this->resolveSmtpErrorMessage($exception),
                ]);
        }

        return back()->with('status', 'Test mail sent to '.$data['test_email'].'.');
    }

    public function updateWhatsapp(Request $request, PlatformSettingsService $platformSettings): RedirectResponse
    {
        $current = $platformSettings->section('whatsapp');

        $data = $request->validate([
            'active_provider' => ['required', Rule::in(['none', 'meta', 'msg91'])],
            'meta_enabled' => ['nullable', 'boolean'],
            'meta_access_token' => ['nullable', 'string', 'max:255'],
            'meta_phone_number_id' => ['nullable', 'string', 'max:120'],
            'meta_business_account_id' => ['nullable', 'string', 'max:120'],
            'meta_verify_token' => ['nullable', 'string', 'max:190'],
            'meta_graph_version' => ['nullable', 'string', 'max:20'],
            'template_language' => ['nullable', 'string', 'max:12'],
            'meta_template_namespace' => ['nullable', 'string', 'max:190'],
            'msg91_enabled' => ['nullable', 'boolean'],
            'msg91_auth_key' => ['nullable', 'string', 'max:255'],
            'msg91_sender_id' => ['nullable', 'string', 'max:120'],
            'msg91_template_id' => ['nullable', 'string', 'max:120'],
            'msg91_endpoint' => ['nullable', 'url', 'max:255'],
            'msg91_template_ids' => ['nullable', 'array'],
            'msg91_template_ids.*' => ['nullable', 'string', 'max:120'],
        ]);

        $data['meta_enabled'] = $request->boolean('meta_enabled');
        $data['msg91_enabled'] = $request->boolean('msg91_enabled');
        $data['meta_graph_version'] = (string) ($data['meta_graph_version'] ?? $current['meta_graph_version']);
        $data['template_language'] = (string) ($data['template_language'] ?? $current['template_language']);
        $data['meta_template_namespace'] = $data['meta_template_namespace'] ?? $current['meta_template_namespace'];
        $data['msg91_endpoint'] = (string) ($data['msg91_endpoint'] ?? $current['msg91_endpoint']);
        $data['msg91_auth_key'] = filled($data['msg91_auth_key'] ?? null)
            ? $data['msg91_auth_key']
            : $current['msg91_auth_key'];
        $data['msg91_template_ids'] = array_replace(
            array_fill_keys(app(WhatsAppTemplateCatalog::class)->names(), ''),
            (array) ($data['msg91_template_ids'] ?? [])
        );

        $platformSettings->save('whatsapp', $data);

        return back()->with('status', 'WhatsApp integration settings saved.');
    }

    public function sendTestWhatsapp(Request $request, WhatsAppManager $whatsAppManager): RedirectResponse
    {
        $data = $request->validate([
            'test_phone' => ['required', 'string', 'max:25'],
            'template_name' => ['required', Rule::in(app(WhatsAppTemplateCatalog::class)->names())],
            'template_bindings' => ['nullable', 'string', 'max:2000'],
        ]);

        $bindings = $this->parseTemplateBindings($data['template_bindings'] ?? '[]');

        if ($bindings === null) {
            return back()
                ->withInput()
                ->withErrors(['template_bindings' => 'Template bindings must be valid JSON. Example: {"1":"Aman","2":"142","3":"200"}']);
        }

        $log = $whatsAppManager->sendTemplate(
            $data['template_name'],
            $data['test_phone'],
            $bindings,
            [
                'event' => 'admin_test_send',
            ],
        );

        return $log->status === 'sent'
            ? back()->with('status', 'WhatsApp test template sent successfully.')
            : back()->withErrors(['test_phone' => $log->error_message ?: 'WhatsApp test send failed.']);
    }

    public function diagnoseWhatsapp(Request $request, WhatsAppDiagnosticsService $diagnosticsService): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(['msg91'])],
        ]);

        $diagnostics = $diagnosticsService->diagnose($data['provider']);

        return redirect()
            ->route('admin.settings.index')
            ->with('status', 'WhatsApp diagnostics completed.')
            ->with('whatsappDiagnostics', $diagnostics);
    }

    public function updatePayments(Request $request, PlatformSettingsService $platformSettings): RedirectResponse
    {
        $data = $request->validate([
            'cashfree_enabled' => ['nullable', 'boolean'],
            'cashfree_app_id' => ['nullable', 'string', 'max:190'],
            'cashfree_secret_key' => ['nullable', 'string', 'max:255'],
            'cashfree_environment' => ['required', Rule::in(['sandbox', 'live'])],
            'cashfree_return_url' => ['nullable', 'string', 'max:255'],
            'cashfree_mobile_return_url' => ['nullable', 'string', 'max:255'],
            'cashfree_notify_url' => ['nullable', 'url', 'max:255'],
            'cashfree_webhook_secret' => ['nullable', 'string', 'max:255'],
            'upgrade_mode' => ['required', Rule::in(['website_redirect'])],
        ]);

        $data['cashfree_enabled'] = $request->boolean('cashfree_enabled');
        $requestBase = $request->getSchemeAndHttpHost();
        $appBase = rtrim((string) config('app.url'), '/');
        $defaultBase = $requestBase && ! in_array(strtolower($request->getHost()), ['127.0.0.1', 'localhost', '::1'], true)
            ? $requestBase
            : $appBase;

        $data['cashfree_return_url'] = trim((string) ($data['cashfree_return_url'] ?? '')) ?: $defaultBase.'/payments/cashfree/return/{payment_order_id}';
        $data['cashfree_mobile_return_url'] = trim((string) ($data['cashfree_mobile_return_url'] ?? '')) ?: 'vertexexam://cashfree-return';
        $data['cashfree_notify_url'] = trim((string) ($data['cashfree_notify_url'] ?? '')) ?: $defaultBase.'/payments/cashfree/webhook';

        $platformSettings->save('payments', $data);

        return back()->with('status', 'Cashfree website payment settings saved.');
    }

    public function updateOneSignal(Request $request, PlatformSettingsService $platformSettings): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'app_id' => ['nullable', 'string', 'max:190'],
            'rest_api_key' => ['nullable', 'string', 'max:255'],
            'user_auth_key' => ['nullable', 'string', 'max:255'],
            'android_channel_id' => ['nullable', 'string', 'max:190'],
        ]);

        $data['enabled'] = $request->boolean('enabled');

        $platformSettings->save('onesignal', $data);

        return back()->with('status', 'OneSignal settings saved.');
    }

    public function updateVini(Request $request, PlatformSettingsService $platformSettings): RedirectResponse
    {
        $validated = $request->validate([
            'subject_percentile_min_sample' => ['required', 'integer', 'min:1', 'max:5000'],
            'mock_subject_time_overrides' => ['required', 'array'],
            'mock_subject_time_overrides.*.easy' => ['required', 'integer', 'min:1', 'max:600'],
            'mock_subject_time_overrides.*.medium' => ['required', 'integer', 'min:1', 'max:600'],
            'mock_subject_time_overrides.*.hard' => ['required', 'integer', 'min:1', 'max:600'],
        ]);

        $profiles = [];

        foreach ((array) ($validated['mock_subject_time_overrides'] ?? []) as $subjectSlug => $row) {
            $slug = mb_strtolower(trim((string) $subjectSlug), 'UTF-8');
            if ($slug === '') {
                continue;
            }

            $profiles[$slug] = [
                'easy' => max(1, (int) ($row['easy'] ?? 15)),
                'medium' => max(1, (int) ($row['medium'] ?? 20)),
                'hard' => max(1, (int) ($row['hard'] ?? 25)),
            ];
        }

        $platformSettings->save('vini', [
            'subject_percentile_min_sample' => (int) $validated['subject_percentile_min_sample'],
            'mock_subject_time_overrides' => $profiles,
        ]);

        return back()->with('status', 'Vini mock insight timing saved.');
    }

    public function toggleVini(Request $request, PlatformSettingsService $platformSettings): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $platformSettings->save('vini', [
            'enabled' => (bool) $validated['enabled'],
        ]);

        return back()->with(
            'status',
            (bool) $validated['enabled']
                ? 'Ask Vini is now enabled across the student UI.'
                : 'Ask Vini is now disabled across the student UI.'
        );
    }

    public function weaknessSystem(): View
    {
        return view('admin.settings.weakness-system', $this->taxonomyWeaknessViewData());

        $singleMockConfig = config('weakness_detection');
        $globalConfig = config('global_weakness');
        $defaultIdeal = (int) data_get($globalConfig, 'density.ideal_question_fallback', 5);

        $topicsUsingDefaultIdeal = Topic::query()
            ->with('subject.exam')
            ->where('ideal_question_count', $defaultIdeal)
            ->orderBy('subject_id')
            ->orderBy('display_order')
            ->orderBy('name')
            ->limit(40)
            ->get();

        $questionsMissingExpectedTime = Question::query()
            ->where(function ($query) {
                $query->whereNull('metadata')
                    ->orWhereRaw("JSON_EXTRACT(metadata, '$.expected_time') IS NULL");
            })
            ->count();

        $sectionalMocksMissingGeneratedType = MockTest::query()
            ->where('category', 'sectional')
            ->where(function ($query) {
                $query->whereNull('meta')
                    ->orWhereRaw("JSON_EXTRACT(meta, '$.generated_type') IS NULL");
            })
            ->count();

        return view('admin.settings.weakness-system', [
            'singleMockConfig' => $singleMockConfig,
            'globalConfig' => $globalConfig,
            'defaultIdeal' => $defaultIdeal,
            'topicsUsingDefaultIdeal' => $topicsUsingDefaultIdeal,
            'stats' => [
                'topics_total' => Topic::query()->count(),
                'topics_using_default_ideal' => Topic::query()->where('ideal_question_count', $defaultIdeal)->count(),
                'questions_missing_expected_time' => $questionsMissingExpectedTime,
                'sectional_mocks_missing_generated_type' => $sectionalMocksMissingGeneratedType,
                'coverage_rows_without_last_practice' => UserTopicGlobalWeakness::query()->whereNull('last_practice_date')->count(),
                'coverage_rows_with_practice_data' => UserTopicGlobalWeakness::query()->where('total_questions_practiced', '>', 0)->count(),
            ],
            'implementationDecisions' => [
                [
                    'title' => 'Density source',
                    'value' => 'topics.ideal_question_count with default fallback 5 only when stored value is invalid/corrupted.',
                    'review_needed' => 'Manually tune topic ideals from admin topics screen; do not leave everything at 5.',
                ],
                [
                    'title' => 'Mock type resolution',
                    'value' => 'full => full, generated subject => subject, generated topic => topic, PYQ => full. Sectional fallback uses topic_id/subject_id meta when generated_type is absent.',
                    'review_needed' => 'Older/manual sectional mocks should carry generated_type explicitly for cleaner analytics.',
                ],
                [
                    'title' => 'No-data prior fallback',
                    'value' => 'topic data -> formula, else subject average, else overall average, else neutral 50.',
                    'review_needed' => 'Neutral 50 keeps UI stable, but long-term this should be validated against actual user outcomes.',
                ],
                [
                    'title' => 'Phase-1 UI scope',
                    'value' => 'Global weakness is stored backend-side; mentor coverage gap now consumes coverage-gap final_score while result screens continue to show per-mock weakness.',
                    'review_needed' => 'Validate mentor recommendations against real study outcomes before expanding this index into wider adaptive flows.',
                ],
                [
                    'title' => 'Coverage gap practice reset',
                    'value' => 'Coverage gap uses last_practice_date and total_questions_practiced from submitted mocks plus completed practice sessions only. In-progress sessions do not reset the gap.',
                    'review_needed' => 'If you want “started but not finished” practice to count as revision, this rule should be revisited deliberately.',
                ],
                [
                    'title' => 'Coverage gap readiness gate',
                    'value' => 'A topic enters revision only after meaningful exposure: at least max(3 questions, 40% of ideal question count). Lightly touched topics stay in discovery instead of being mislabeled as revision due.',
                    'review_needed' => 'Tune this threshold only after reviewing how many topics are getting stuck as under-covered for real students.',
                ],
                [
                    'title' => 'Coverage pack question allocation',
                    'value' => 'Main and subject coverage packs pull 20 questions from the top 5 coverage-gap topics using deterministic round-robin selection with low-exposure questions first.',
                    'review_needed' => 'Decide later whether revision should stay deterministic or rotate question variants between repeated sessions.',
                ],
                [
                    'title' => 'Never-practiced topic handling',
                    'value' => 'Never-practiced and lightly covered topics are kept separate from coverage gap and surfaced as a distinct mentor discovery lane, so revision and first-touch study do not get mixed.',
                    'review_needed' => 'Validate whether discovery should stay ahead of coverage gap for all users or only when subject coverage is very low.',
                ],
            ],
            'parameterCards' => [
                ['label' => 'Context Weights', 'value' => json_encode(data_get($globalConfig, 'context_weights', []))],
                ['label' => 'Decay', 'value' => json_encode(data_get($globalConfig, 'decay', []))],
                ['label' => 'Velocity', 'value' => json_encode(data_get($globalConfig, 'velocity', []))],
                ['label' => 'Prior', 'value' => json_encode(data_get($globalConfig, 'prior', []))],
                ['label' => 'Coverage Gap', 'value' => json_encode(config('coverage_gap', []))],
                ['label' => 'Single Mock Time Config', 'value' => json_encode(data_get($singleMockConfig, 'TIME_CONFIG', []))],
                ['label' => 'Single Mock UI Thresholds', 'value' => json_encode(data_get($singleMockConfig, 'UI', []))],
            ],
            'advice' => [
                'Review ideal_question_count topic-by-topic. This is the most sensitive manual input in global weighting.',
                'Backfill expected_time per question from real attempt medians later; current difficulty fallback is safe but coarse.',
                'Audit difficulty labels. Wrong difficulty tagging directly distorts both single-mock and global reliability.',
                'Add explicit generated_type on every sectional mock, including admin-created mocks, to remove fallback inference.',
                'Track separate revisit_count and first_view_time later. Current was_revisited flag is binary and loses depth.',
                'Validate velocity thresholds using real historical data. +/-5 is stable for now but should be calibrated from score movement distributions.',
                'Consider per-exam context weights later if PYQ/full realism differs across exams.',
                'Compare global weakness ranks with actual practice outcomes before wiring mentor recommendations.',
                'Consider storing question-level expected_time confidence later, not just raw expected_time.',
                'Add drift monitoring for topics that remain at neutral 50 for too long; it usually signals missing coverage, not true balance.',
                'Use global weakness final_rank for prioritization, but keep raw global_weakness visible in debug/admin views for interpretation.',
                'If a topic has too many zero-data users, revisit whether taxonomy is too granular or question coverage is too sparse.',
                'Coverage gap now excludes both never-practiced and too-lightly-practiced topics by design. This prevents accidental first-touch exposure from being mislabeled as revision.',
                'A separate discovery lane is now live for untouched or lightly covered topics. Keep it separate from coverage gap unless you are ready to redefine what “revision” means in the mentor flow.',
                'Recent-touch grace days are now active in coverage gap so a topic touched 1-2 days ago does not get over-prioritized for revision too early.',
                'The top-5 weak-topic penalty is now softer and only applies to recent overlaps, so truly stale weak topics are less likely to be suppressed.',
                'Round-robin question allocation keeps packs balanced across the top 5 topics, but later you may want per-topic question quotas based on days_since or final_score.',
                'Completed-practice-only recency is conservative and avoids fake resets from abandoned sessions. Keep it unless users frequently leave revision sessions unfinished by design.',
                'The prompt example for coverage gap spreading is mathematically loose: 0.551^1.3 is about 0.46, not 0.48. The engine follows the exact formula, not the rounded example text.',
                'Discovery lane ranking is intentionally conservative: it uses subject coverage gap, weakness anchor, and question-bank availability. Avoid adding fake recency to never-practiced topics.',
            ],
        ]);
    }

    protected function taxonomyWeaknessViewData(): array
    {
        $singleMockConfig = config('weakness_detection');
        $globalConfig = config('global_weakness');
        $defaultIdeal = (int) data_get($globalConfig, 'density.ideal_question_fallback', 5);

        $categoriesWithCoverage = TaxonomyCategoryTopic::query()
            ->with(['masterTopic.subject.exam'])
            ->withCount(['questions as active_questions_count' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('taxonomy_master_topic_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $categoriesNeedingCoverageReview = $categoriesWithCoverage
            ->filter(fn (TaxonomyCategoryTopic $category) => (int) ($category->active_questions_count ?? 0) <= $defaultIdeal)
            ->values();

        $questionsMissingExpectedTime = TaxonomyQuestion::query()
            ->where(function ($query) {
                $query->whereNull('payload')
                    ->orWhereRaw("JSON_EXTRACT(payload, '$.expected_time') IS NULL");
            })
            ->count();

        $sectionalMocksMissingScope = TaxonomyMock::query()
            ->whereIn('mock_type', ['subject', 'topic'])
            ->where(function ($query) {
                $query->whereNull('summary_payload')
                    ->orWhereRaw("JSON_EXTRACT(summary_payload, '$.primary_subject_id') IS NULL");
            })
            ->count();

        return [
            'singleMockConfig' => $singleMockConfig,
            'globalConfig' => $globalConfig,
            'defaultIdeal' => $defaultIdeal,
            'categoriesNeedingCoverageReview' => $categoriesNeedingCoverageReview->take(40)->values(),
            'stats' => [
                'masters_total' => TaxonomyMasterTopic::query()->count(),
                'categories_total' => TaxonomyCategoryTopic::query()->count(),
                'categories_under_target' => $categoriesNeedingCoverageReview->count(),
                'questions_missing_expected_time' => $questionsMissingExpectedTime,
                'sectional_mocks_missing_scope' => $sectionalMocksMissingScope,
                'coverage_rows_without_last_practice' => TaxonomyUserCategoryProgress::query()->whereNull('last_practice_date')->count(),
                'coverage_rows_with_practice_data' => TaxonomyUserCategoryProgress::query()->where('total_questions_practiced', '>', 0)->count(),
            ],
            'implementationDecisions' => [
                [
                    'title' => 'Coverage weighting source',
                    'value' => 'Live V2 mentor logic uses taxonomy question availability plus category progress. Legacy topic ideal counts are no longer part of the active engine.',
                    'review_needed' => 'If you need explicit target counts later, add them to taxonomy categories instead of reviving V1 topic fields.',
                ],
                [
                    'title' => 'Mock type resolution',
                    'value' => 'Taxonomy mocks keep full, subject, topic, and PYQ context directly from mock_type and summary payload. Missing primary subject scope now shows up as admin debt.',
                    'review_needed' => 'Backfill summary scope on older sectional taxonomy mocks so analytics and reporting stay deterministic.',
                ],
                [
                    'title' => 'No-data prior fallback',
                    'value' => 'Category data -> formula, else subject average, else overall average, else neutral 50.',
                    'review_needed' => 'Neutral 50 keeps UI stable, but long-term this should be validated against actual user outcomes.',
                ],
                [
                    'title' => 'Phase-1 UI scope',
                    'value' => 'Global weakness now persists on taxonomy categories, while mentor hero cards and smart practice operate at taxonomy master-topic level.',
                    'review_needed' => 'Validate mentor recommendations against real study outcomes before expanding this index into wider adaptive flows.',
                ],
                [
                    'title' => 'Coverage gap practice reset',
                    'value' => 'Coverage gap uses last_practice_date and total_questions_practiced from submitted mocks plus completed practice sessions only. In-progress sessions do not reset the gap.',
                    'review_needed' => 'If you want started-but-not-finished practice to count as revision, this rule should be revisited deliberately.',
                ],
                [
                    'title' => 'Coverage gap readiness gate',
                    'value' => 'A taxonomy category enters revision only after meaningful exposure: at least max(3 questions, 40% of the effective pack size). Lightly touched categories stay in discovery.',
                    'review_needed' => 'Tune this threshold only after reviewing how many categories are getting stuck as under-covered for real students.',
                ],
                [
                    'title' => 'Coverage pack question allocation',
                    'value' => 'Main and subject coverage packs pull taxonomy questions from the top coverage-gap categories using balanced low-exposure selection.',
                    'review_needed' => 'Decide later whether revision should stay deterministic or rotate question variants between repeated sessions.',
                ],
                [
                    'title' => 'Never-practiced topic handling',
                    'value' => 'Never-practiced and lightly covered taxonomy categories are kept separate from coverage gap and surfaced as a distinct mentor discovery lane.',
                    'review_needed' => 'Validate whether discovery should stay ahead of coverage gap for all users or only when subject coverage is very low.',
                ],
            ],
            'parameterCards' => [
                ['label' => 'Context Weights', 'value' => json_encode(data_get($globalConfig, 'context_weights', []))],
                ['label' => 'Decay', 'value' => json_encode(data_get($globalConfig, 'decay', []))],
                ['label' => 'Velocity', 'value' => json_encode(data_get($globalConfig, 'velocity', []))],
                ['label' => 'Prior', 'value' => json_encode(data_get($globalConfig, 'prior', []))],
                ['label' => 'Coverage Gap', 'value' => json_encode(config('coverage_gap', []))],
                ['label' => 'Single Mock Time Config', 'value' => json_encode(data_get($singleMockConfig, 'TIME_CONFIG', []))],
                ['label' => 'Single Mock UI Thresholds', 'value' => json_encode(data_get($singleMockConfig, 'UI', []))],
            ],
            'advice' => [
                'Review low-stock taxonomy categories regularly. Thin question coverage is now the strongest manual quality risk in the live mentor engine.',
                'Backfill expected_time per question from real attempt medians later; current difficulty fallback is safe but coarse.',
                'Audit difficulty labels. Wrong difficulty tagging directly distorts both single-mock and global reliability.',
                'Ensure every sectional taxonomy mock keeps primary subject and master-topic scope in summary payload.',
                'Track separate revisit_count and first_view_time later. Current was_revisited flag is binary and loses depth.',
                'Validate velocity thresholds using real historical data. +/-5 is stable for now but should be calibrated from score movement distributions.',
                'Consider per-exam context weights later if PYQ/full realism differs across exams.',
                'Compare taxonomy category weakness ranks with actual practice outcomes before widening automation.',
                'Consider storing question-level expected_time confidence later, not just raw expected_time.',
                'Add drift monitoring for categories that remain at neutral 50 for too long; it usually signals sparse evidence, not true balance.',
                'Use global weakness final_rank for prioritization, but keep raw global_weakness visible in debug/admin views for interpretation.',
                'If a master topic has too many zero-data users, revisit whether taxonomy is too granular or question coverage is too sparse.',
                'Coverage gap now excludes both never-practiced and too-lightly-practiced categories by design. This prevents accidental first-touch exposure from being mislabeled as revision.',
                'A separate discovery lane is now live for untouched or lightly covered categories. Keep it separate from coverage gap unless you are ready to redefine what revision means in the mentor flow.',
                'Recent-touch grace days are now active in coverage gap so a category touched 1-2 days ago does not get over-prioritized for revision too early.',
                'The top weak-area penalty is now softer and only applies to recent overlaps, so truly stale weak areas are less likely to be suppressed.',
                'Balanced question allocation keeps packs spread across the top categories, but later you may want per-category quotas based on days_since or final_score.',
                'Completed-practice-only recency is conservative and avoids fake resets from abandoned sessions. Keep it unless users frequently leave revision sessions unfinished by design.',
                'The prompt example for coverage gap spreading is mathematically loose: 0.551^1.3 is about 0.46, not 0.48. The engine follows the exact formula, not the rounded example text.',
                'Discovery lane ranking is intentionally conservative: it uses mentor alignment, low exposure, and question-bank availability. Avoid adding fake recency to never-practiced categories.',
            ],
        ];
    }

    public function updateRule(Request $request, PlanAccessRule $planAccessRule): RedirectResponse
    {
        $data = $request->validate([
            'daily_mock_limit' => ['required', 'integer'],
            'weekly_mock_limit' => ['required', 'integer'],
            'daily_random_practice_limit' => ['required', 'integer'],
            'daily_subject_practice_limit' => ['required', 'integer'],
            'hard_only' => ['nullable', 'boolean'],
            'ai_enabled' => ['nullable', 'boolean'],
        ]);

        $planAccessRule->update($data);

        return back()->with('status', 'Plan rule updated.');
    }

    protected function buildViniSubjectTimeRows(array $viniSettings): array
    {
        $defaults = (array) ($viniSettings['mock_subject_time_defaults'] ?? []);
        $generalDefaults = (array) ($defaults['general'] ?? ['easy' => 15, 'medium' => 20, 'hard' => 25]);
        $mathDefaults = (array) ($defaults['mathematics'] ?? ['easy' => 45, 'medium' => 65, 'hard' => 90]);
        $reasoningDefaults = (array) ($defaults['logical-reasoning'] ?? ['easy' => 45, 'medium' => 65, 'hard' => 90]);
        $overrides = (array) ($viniSettings['mock_subject_time_overrides'] ?? []);

        return TaxonomySubject::query()
            ->where('is_active', true)
            ->orderBy('taxonomy_exam_id')
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(function (TaxonomySubject $subject) use ($overrides, $generalDefaults, $mathDefaults, $reasoningDefaults) {
                $slug = mb_strtolower(trim((string) $subject->slug), 'UTF-8');
                $base = match ($slug) {
                    'mathematics' => $mathDefaults,
                    'reasoning',
                    'logical-reasoning' => $reasoningDefaults,
                    default => $generalDefaults,
                };

                $resolved = array_merge($base, (array) ($overrides[$slug] ?? []));

                return [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'slug' => $slug,
                    'easy' => max(1, (int) ($resolved['easy'] ?? $base['easy'] ?? 15)),
                    'medium' => max(1, (int) ($resolved['medium'] ?? $base['medium'] ?? 20)),
                    'hard' => max(1, (int) ($resolved['hard'] ?? $base['hard'] ?? 25)),
                    'family' => in_array($slug, ['mathematics', 'logical-reasoning', 'reasoning'], true) ? 'Math / Reasoning' : 'General',
                ];
            })
            ->all();
    }

    protected function resolveSmtpErrorMessage(Throwable $exception): string
    {
        $message = trim($exception->getMessage());

        if (preg_match("/Peer certificate CN=`([^`]+)' did not match expected CN=`([^`]+)'/", $message, $matches) === 1) {
            return sprintf(
                'SMTP SSL certificate mismatch: the server presented certificate "%s" but your host is "%s". Use the provider SMTP host that matches the certificate, or switch to TLS on port 587 if your mail provider recommends that setup.',
                $matches[1],
                $matches[2],
            );
        }

        if (str_contains(strtolower($message), 'connection could not be established')) {
            return 'SMTP connection failed. Recheck host, port, encryption, username, and firewall rules, then try the test mail again.';
        }

        return 'SMTP test mail failed: '.$message;
    }

    protected function parseTemplateBindings(string $json): ?array
    {
        $trimmed = trim($json);

        if ($trimmed === '') {
            return [];
        }

        try {
            $decoded = json_decode($trimmed, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : null;
        } catch (Throwable) {
            return null;
        }
    }
}
