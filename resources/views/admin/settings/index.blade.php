<x-layouts.admin title="Settings" eyebrow="Control Center" heading="Settings" subheading="Manage product branding, AI provider, SMTP, messaging, website-only Cashfree payments, OneSignal, and plan access from one admin workspace.">
    @php
        $branding = $settingsSections['branding'];
        $ai = $settingsSections['ai'];
        $aiQuestions = $settingsSections['ai_questions'];
        $smtp = $settingsSections['smtp'];
        $whatsapp = $settingsSections['whatsapp'];
        $payments = $settingsSections['payments'];
        $onesignal = $settingsSections['onesignal'];
        $vini = $settingsSections['vini'];
        $whatsappDiagnostics = $whatsappDiagnostics ?? null;
        $viniSubjectTimeRows = $viniSubjectTimeRows ?? [];
    @endphp

    <section class="admin-card">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Settings Sections</h3>
                <p class="muted">Open the right subsection quickly. Website and app branding, provider configuration, and production integrations live here now.</p>
            </div>
            <a href="{{ route('admin.settings.weakness-system') }}" class="secondary-cta">Open Weakness Review</a>
        </div>

        <div class="mt-5 flex flex-wrap gap-3 text-sm">
            @foreach ([
                ['id' => 'branding', 'label' => 'Website & App Branding'],
                ['id' => 'ai-provider', 'label' => 'AI API Key & Model'],
                ['id' => 'ai-questions', 'label' => 'AI Questions Model'],
                ['id' => 'vini-insights', 'label' => 'Vini Mock Insights'],
                ['id' => 'smtp', 'label' => 'SMTP Mail'],
                ['id' => 'whatsapp', 'label' => 'WhatsApp Meta / MSG91'],
                ['id' => 'cashfree', 'label' => 'Cashfree'],
                ['id' => 'onesignal', 'label' => 'OneSignal'],
                ['id' => 'plan-rules', 'label' => 'Plan Rules'],
            ] as $link)
                <a href="#{{ $link['id'] }}" class="btn ghost small">{{ $link['label'] }}</a>
            @endforeach
            <a href="{{ route('admin.footer-section.index') }}" class="btn ghost small">Footer Section</a>
        </div>
    </section>

    <section id="branding" class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Website & App Settings</h3>
                <p class="muted">Set website name, title, logo, favicon, and Android app-facing branding. Uploaded logo and favicon source files must be exactly 512x512.</p>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-[1.1fr,0.9fr]" style="margin-top:18px;">
            <form method="POST" action="{{ route('admin.settings.branding.update') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid gap-4 md:grid-cols-2">
                    <label class="admin-filter-field">
                        <span>Website Name</span>
                        <input class="admin-input" type="text" name="website_name" value="{{ old('website_name', $branding['website_name']) }}" required>
                    </label>
                    <label class="admin-filter-field">
                        <span>Website Title</span>
                        <input class="admin-input" type="text" name="website_title" value="{{ old('website_title', $branding['website_title']) }}" required>
                    </label>
                </div>

                <label class="admin-filter-field">
                    <span>Website Tagline</span>
                    <input class="admin-input" type="text" name="website_tagline" value="{{ old('website_tagline', $branding['website_tagline']) }}" required>
                </label>

                <label class="admin-filter-field">
                    <span>Website Meta Description</span>
                    <textarea class="admin-input" name="website_meta_description" rows="3" required>{{ old('website_meta_description', $branding['website_meta_description']) }}</textarea>
                </label>

                <div class="grid gap-4 md:grid-cols-3">
                    <label class="admin-filter-field">
                        <span>Website Logo 512x512</span>
                        <input class="admin-input" type="file" name="website_logo" accept=".png,.jpg,.jpeg,.webp" data-preview-target="website-logo-preview">
                    </label>
                    <label class="admin-filter-field">
                        <span>App Logo 512x512</span>
                        <input class="admin-input" type="file" name="app_logo" accept=".png,.jpg,.jpeg,.webp" data-preview-target="app-logo-preview">
                    </label>
                    <label class="admin-filter-field">
                        <span>Favicon Source 512x512</span>
                        <input class="admin-input" type="file" name="favicon" accept=".png,.jpg,.jpeg,.webp,.ico" data-preview-target="favicon-preview">
                    </label>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <label class="admin-filter-field">
                        <span>Android App Name</span>
                        <input class="admin-input" type="text" name="app_name" value="{{ old('app_name', $branding['app_name']) }}" required>
                    </label>
                    <label class="admin-filter-field">
                        <span>Android App Title</span>
                        <input class="admin-input" type="text" name="app_title" value="{{ old('app_title', $branding['app_title']) }}" required>
                    </label>
                </div>

                <label class="admin-filter-field">
                    <span>Android App Subtitle</span>
                    <textarea class="admin-input" name="app_tagline" rows="3" required>{{ old('app_tagline', $branding['app_tagline']) }}</textarea>
                </label>

                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-300">
                    Android note: this updates the in-app branding used by the current app experience. Native launcher icon and installed app name still require a fresh Android build.
                </div>

                <button class="primary-cta">Save Branding</button>
            </form>

            <div class="space-y-4">
                <div class="admin-card">
                    <p class="text-sm font-semibold text-white">Website Preview</p>
                    <div class="mt-4 rounded-[24px] border border-white/8 bg-slate-950/70 p-5">
                        <div class="flex items-center gap-3">
                            @if ($brandingPreview['website_logo_url'])
                                <img id="website-logo-preview" src="{{ $brandingPreview['website_logo_url'] }}" alt="Website logo preview" class="h-12 w-12 rounded-2xl bg-white object-contain p-1">
                            @else
                                <div id="website-logo-preview" class="brand-orb h-12 w-12 text-base font-bold">{{ $brandingPreview['brand_initial'] }}</div>
                            @endif
                            <div class="min-w-0">
                                <p class="truncate text-base font-semibold text-white">{{ $brandingPreview['website_name'] }}</p>
                                <p class="truncate text-xs uppercase tracking-[0.24em] text-orange-300/75">{{ $brandingPreview['website_tagline'] }}</p>
                            </div>
                        </div>
                        <p class="mt-5 text-2xl font-semibold text-white">{{ $brandingPreview['website_title'] }}</p>
                        <p class="mt-3 text-sm leading-7 text-slate-300">{{ $brandingPreview['website_meta_description'] }}</p>
                        <div class="mt-5 flex items-center gap-3">
                            @if ($brandingPreview['favicon_url'])
                                <img id="favicon-preview" src="{{ $brandingPreview['favicon_url'] }}" alt="Favicon preview" class="h-10 w-10 rounded-xl object-cover">
                            @else
                                <div id="favicon-preview" class="flex h-10 w-10 items-center justify-center rounded-xl border border-white/10 bg-white/5 text-xs font-semibold text-white">ICO</div>
                            @endif
                            <span class="text-xs uppercase tracking-[0.22em] text-slate-400">Browser favicon source</span>
                        </div>
                    </div>
                </div>

                <div class="admin-card">
                    <p class="text-sm font-semibold text-white">Android App Preview</p>
                    <div class="mt-4 rounded-[30px] border border-white/8 bg-slate-950/70 p-5">
                        <div class="mx-auto max-w-[320px] rounded-[30px] border border-white/10 bg-slate-900/80 p-5">
                            <div class="flex items-center gap-3">
                                @if ($brandingPreview['app_logo_url'])
                                    <img id="app-logo-preview" src="{{ $brandingPreview['app_logo_url'] }}" alt="App logo preview" class="h-14 w-14 rounded-[20px] bg-white object-contain p-1">
                                @else
                                    <div id="app-logo-preview" class="brand-orb h-14 w-14 text-base font-bold">{{ $brandingPreview['brand_initial'] }}</div>
                                @endif
                                <div class="min-w-0">
                                    <p class="truncate text-xs uppercase tracking-[0.22em] text-orange-300/75">{{ $brandingPreview['app_name'] }}</p>
                                    <p class="mt-1 text-xl font-semibold text-white">{{ $brandingPreview['app_title'] }}</p>
                                </div>
                            </div>
                            <p class="mt-4 text-sm leading-7 text-slate-300">{{ $brandingPreview['app_tagline'] }}</p>
                            <div class="mt-5 rounded-2xl border border-white/8 bg-white/5 px-4 py-3 text-xs text-slate-300">Login screen branding preview for the Android app.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="ai-provider" class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>AI API Key & Model</h3>
                <p class="muted">Gemini and OpenAI dono configured ho sakte hain, but active provider ek time par sirf ek hi use hoga.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.settings.ai.update') }}" class="space-y-5" style="margin-top:18px;">
            @csrf
            @method('PUT')

            <div class="grid gap-4 md:grid-cols-2">
                <label class="admin-filter-field">
                    <span>Active Provider</span>
                    <select class="admin-input" name="active_provider">
                        <option value="gemini" @selected(old('active_provider', $ai['active_provider']) === 'gemini')>Gemini</option>
                        <option value="openai" @selected(old('active_provider', $ai['active_provider']) === 'openai')>OpenAI</option>
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Live AI Credit Cost</span>
                    <input class="admin-input" type="number" min="0" name="live_ai_cost" value="{{ old('live_ai_cost', $ai['live_ai_cost']) }}">
                </label>
            </div>

            <div class="grid gap-6 xl:grid-cols-2">
                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <p class="text-base font-semibold text-white">OpenAI</p>
                    <div class="mt-4 space-y-4">
                        <label class="admin-filter-field">
                            <span>API Key</span>
                            <input class="admin-input" type="password" name="openai_api_key" value="{{ old('openai_api_key', $ai['openai_api_key']) }}">
                        </label>
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="admin-filter-field">
                                <span>Model</span>
                                <input class="admin-input" type="text" name="openai_model" value="{{ old('openai_model', $ai['openai_model']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Endpoint</span>
                                <input class="admin-input" type="url" name="openai_endpoint" value="{{ old('openai_endpoint', $ai['openai_endpoint']) }}">
                            </label>
                        </div>
                        <div class="grid gap-4 md:grid-cols-3">
                            <label class="admin-filter-field">
                                <span>Timeout</span>
                                <input class="admin-input" type="number" name="openai_timeout" value="{{ old('openai_timeout', $ai['openai_timeout']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Temperature</span>
                                <input class="admin-input" type="number" step="0.1" name="openai_temperature" value="{{ old('openai_temperature', $ai['openai_temperature']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Max Tokens</span>
                                <input class="admin-input" type="number" name="openai_max_output_tokens" value="{{ old('openai_max_output_tokens', $ai['openai_max_output_tokens']) }}">
                            </label>
                        </div>
                    </div>
                </div>

                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <p class="text-base font-semibold text-white">Gemini</p>
                    <div class="mt-4 space-y-4">
                        <label class="admin-filter-field">
                            <span>API Key</span>
                            <input class="admin-input" type="password" name="gemini_api_key" value="{{ old('gemini_api_key', $ai['gemini_api_key']) }}">
                        </label>
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="admin-filter-field">
                                <span>Model</span>
                                <input class="admin-input" type="text" name="gemini_model" value="{{ old('gemini_model', $ai['gemini_model']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Endpoint</span>
                                <input class="admin-input" type="url" name="gemini_endpoint" value="{{ old('gemini_endpoint', $ai['gemini_endpoint']) }}">
                            </label>
                        </div>
                        <div class="grid gap-4 md:grid-cols-3">
                            <label class="admin-filter-field">
                                <span>Timeout</span>
                                <input class="admin-input" type="number" name="gemini_timeout" value="{{ old('gemini_timeout', $ai['gemini_timeout']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Temperature</span>
                                <input class="admin-input" type="number" step="0.1" name="gemini_temperature" value="{{ old('gemini_temperature', $ai['gemini_temperature']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Max Tokens</span>
                                <input class="admin-input" type="number" name="gemini_max_output_tokens" value="{{ old('gemini_max_output_tokens', $ai['gemini_max_output_tokens']) }}">
                            </label>
                        </div>
                        <label class="checkbox-inline">
                            <input type="checkbox" name="gemini_search_enabled" value="1" @checked(old('gemini_search_enabled', $ai['gemini_search_enabled']))>
                            Enable Gemini current-affairs search grounding
                        </label>
                    </div>
                </div>
            </div>

            <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                <p class="text-base font-semibold text-white">Community Gemini Moderation</p>
                <p class="mt-1 text-sm text-slate-300">Community doubts and replies ke liye separate Gemini API key aur model set kar sakte ho. Agar blank chhoda, to main Gemini AI settings fallback hongi.</p>
                <div class="mt-4 space-y-4">
                    <label class="admin-filter-field">
                        <span>Community Gemini API Key</span>
                        <input class="admin-input" type="password" name="community_gemini_api_key" value="{{ old('community_gemini_api_key', $ai['community_gemini_api_key'] ?? '') }}">
                    </label>
                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="admin-filter-field">
                            <span>Community Gemini Model</span>
                            <input class="admin-input" type="text" name="community_gemini_model" value="{{ old('community_gemini_model', $ai['community_gemini_model'] ?? 'gemini-1.5-flash-8b') }}">
                        </label>
                        <label class="admin-filter-field">
                            <span>Community Gemini Endpoint</span>
                            <input class="admin-input" type="url" name="community_gemini_endpoint" value="{{ old('community_gemini_endpoint', $ai['community_gemini_endpoint'] ?? 'https://generativelanguage.googleapis.com/v1beta') }}">
                        </label>
                    </div>
                    <div class="grid gap-4 md:grid-cols-3">
                        <label class="admin-filter-field">
                            <span>Community Gemini Timeout</span>
                            <input class="admin-input" type="number" name="community_gemini_timeout" value="{{ old('community_gemini_timeout', $ai['community_gemini_timeout'] ?? 8) }}">
                        </label>
                    </div>
                </div>
            </div>

            <button class="primary-cta">Save AI Settings</button>
        </form>
    </section>

    <section id="ai-questions" class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>AI Questions Model</h3>
                <p class="muted">Bulk AI question generation ke liye dedicated provider, model, endpoint, API key, aur prompt version yahan se control hoga. Ye settings general live AI / Vini settings se alag rakhi gayi hain.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.settings.ai-questions.update') }}" class="space-y-5" style="margin-top:18px;">
            @csrf
            @method('PUT')

            <div class="grid gap-4 md:grid-cols-3">
                <label class="admin-filter-field">
                    <span>Active Provider</span>
                    <select class="admin-input" name="active_provider">
                        <option value="gemini" @selected(old('active_provider', $aiQuestions['active_provider']) === 'gemini')>Gemini</option>
                        <option value="openai" @selected(old('active_provider', $aiQuestions['active_provider']) === 'openai')>OpenAI</option>
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Prompt Version</span>
                    <input class="admin-input" type="text" name="prompt_version" value="{{ old('prompt_version', $aiQuestions['prompt_version']) }}">
                </label>
                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-300">
                    Note: AI Questions module 4 options hi generate karega. Exam me optional 5th option active hua to current bank-import layer usse handle karegi.
                </div>
            </div>

            <div class="grid gap-6 xl:grid-cols-2">
                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <p class="text-base font-semibold text-white">OpenAI For AI Questions</p>
                    <div class="mt-4 space-y-4">
                        <label class="admin-filter-field">
                            <span>API Key</span>
                            <input class="admin-input" type="password" name="openai_api_key" value="{{ old('openai_api_key', $aiQuestions['openai_api_key']) }}">
                        </label>
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="admin-filter-field">
                                <span>Model</span>
                                <input class="admin-input" type="text" name="openai_model" value="{{ old('openai_model', $aiQuestions['openai_model']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Endpoint</span>
                                <input class="admin-input" type="url" name="openai_endpoint" value="{{ old('openai_endpoint', $aiQuestions['openai_endpoint']) }}">
                            </label>
                        </div>
                        <div class="grid gap-4 md:grid-cols-3">
                            <label class="admin-filter-field">
                                <span>Timeout</span>
                                <input class="admin-input" type="number" name="openai_timeout" value="{{ old('openai_timeout', $aiQuestions['openai_timeout']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Temperature</span>
                                <input class="admin-input" type="number" step="0.1" name="openai_temperature" value="{{ old('openai_temperature', $aiQuestions['openai_temperature']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Max Tokens</span>
                                <input class="admin-input" type="number" name="openai_max_output_tokens" value="{{ old('openai_max_output_tokens', $aiQuestions['openai_max_output_tokens']) }}">
                            </label>
                        </div>
                    </div>
                </div>

                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <p class="text-base font-semibold text-white">Gemini For AI Questions</p>
                    <div class="mt-4 space-y-4">
                        <label class="admin-filter-field">
                            <span>API Key</span>
                            <input class="admin-input" type="password" name="gemini_api_key" value="{{ old('gemini_api_key', $aiQuestions['gemini_api_key']) }}">
                        </label>
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="admin-filter-field">
                                <span>Model</span>
                                <input class="admin-input" type="text" name="gemini_model" value="{{ old('gemini_model', $aiQuestions['gemini_model']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Endpoint</span>
                                <input class="admin-input" type="url" name="gemini_endpoint" value="{{ old('gemini_endpoint', $aiQuestions['gemini_endpoint']) }}">
                            </label>
                        </div>
                        <div class="grid gap-4 md:grid-cols-3">
                            <label class="admin-filter-field">
                                <span>Timeout</span>
                                <input class="admin-input" type="number" name="gemini_timeout" value="{{ old('gemini_timeout', $aiQuestions['gemini_timeout']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Temperature</span>
                                <input class="admin-input" type="number" step="0.1" name="gemini_temperature" value="{{ old('gemini_temperature', $aiQuestions['gemini_temperature']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Max Tokens</span>
                                <input class="admin-input" type="number" name="gemini_max_output_tokens" value="{{ old('gemini_max_output_tokens', $aiQuestions['gemini_max_output_tokens']) }}">
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <button class="primary-cta">Save AI Questions Settings</button>
        </form>
    </section>

    <section id="vini-insights" class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Vini Mock Insights</h3>
                <p class="muted">Configure subject-wise expected timing for smart mock insights. Mathematics and Logical Reasoning can stay heavier, while all other subjects can remain lighter unless you want to override them.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.settings.vini.update') }}" class="space-y-5" style="margin-top:18px;">
            @csrf
            @method('PUT')

            <div class="grid gap-4 md:grid-cols-2">
                <label class="admin-filter-field">
                    <span>Percentile Mode Minimum Sample</span>
                    <input class="admin-input" type="number" min="1" max="5000" name="subject_percentile_min_sample" value="{{ old('subject_percentile_min_sample', $vini['subject_percentile_min_sample'] ?? 50) }}">
                    <small class="mt-2 block text-xs text-slate-400">Below this attempt count, subject standing will show rank like 1st / 2nd instead of top %.</small>
                </label>
            </div>

            <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                <div class="admin-section-copy">
                    <h4>Subject Expected Time Profiles</h4>
                    <p class="muted">Values are in seconds per question and are used for pace timeline plus hard-question timing inside Smart Insights.</p>
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-slate-300">
                                <th class="pb-3 pr-4 font-semibold">Subject</th>
                                <th class="pb-3 pr-4 font-semibold">Family</th>
                                <th class="pb-3 pr-4 font-semibold">Easy</th>
                                <th class="pb-3 pr-4 font-semibold">Medium</th>
                                <th class="pb-3 font-semibold">Hard</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5">
                            @forelse ($viniSubjectTimeRows as $row)
                                <tr>
                                    <td class="py-3 pr-4">
                                        <div class="font-semibold text-white">{{ $row['name'] }}</div>
                                        <div class="text-xs text-slate-400">{{ $row['slug'] }}</div>
                                    </td>
                                    <td class="py-3 pr-4 text-slate-300">{{ $row['family'] }}</td>
                                    <td class="py-3 pr-4">
                                        <input class="admin-input" type="number" min="1" max="600" name="mock_subject_time_overrides[{{ $row['slug'] }}][easy]" value="{{ old("mock_subject_time_overrides.{$row['slug']}.easy", $row['easy']) }}">
                                    </td>
                                    <td class="py-3 pr-4">
                                        <input class="admin-input" type="number" min="1" max="600" name="mock_subject_time_overrides[{{ $row['slug'] }}][medium]" value="{{ old("mock_subject_time_overrides.{$row['slug']}.medium", $row['medium']) }}">
                                    </td>
                                    <td class="py-3">
                                        <input class="admin-input" type="number" min="1" max="600" name="mock_subject_time_overrides[{{ $row['slug'] }}][hard]" value="{{ old("mock_subject_time_overrides.{$row['slug']}.hard", $row['hard']) }}">
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-4 text-slate-400">No active taxonomy subjects found yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <button class="primary-cta">Save Vini Insight Settings</button>
        </form>
    </section>

    <section id="smtp" class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>SMTP Mail Settings</h3>
                <p class="muted">Configure outgoing SMTP and incoming IMAP mail together. Outgoing test mail uses the saved SMTP settings, while IMAP settings prepare inbox sync for the admin mail workspace.</p>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-[1fr,0.55fr]" style="margin-top:18px;">
            <form method="POST" action="{{ route('admin.settings.smtp.update') }}" class="space-y-4">
                @csrf
                @method('PUT')

                <label class="checkbox-inline">
                    <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $smtp['enabled']))>
                    Enable SMTP mailer for production email
                </label>

                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <div class="admin-section-copy">
                        <h4>Outgoing Mail (SMTP)</h4>
                        <p class="muted">For SSL on port 465, the SMTP host must match the server certificate exactly.</p>
                    </div>

                    <div class="mt-4 grid gap-4 md:grid-cols-2">
                        <label class="admin-filter-field">
                            <span>Host</span>
                            <input class="admin-input" type="text" name="host" value="{{ old('host', $smtp['host']) }}">
                        </label>
                        <label class="admin-filter-field">
                            <span>Port</span>
                            <input class="admin-input" type="number" name="port" value="{{ old('port', $smtp['port']) }}">
                        </label>
                    </div>

                    <div class="mt-4 grid gap-4 md:grid-cols-3">
                        <label class="admin-filter-field">
                            <span>Encryption</span>
                            <select class="admin-input" name="encryption">
                                <option value="" @selected(old('encryption', $smtp['encryption']) === '')>None</option>
                                <option value="tls" @selected(old('encryption', $smtp['encryption']) === 'tls')>TLS</option>
                                <option value="ssl" @selected(old('encryption', $smtp['encryption']) === 'ssl')>SSL</option>
                            </select>
                        </label>
                        <label class="admin-filter-field">
                            <span>Username</span>
                            <input class="admin-input" type="text" name="username" value="{{ old('username', $smtp['username']) }}">
                        </label>
                        <label class="admin-filter-field">
                            <span>Password</span>
                            <input class="admin-input" type="password" name="password" value="{{ old('password', $smtp['password']) }}">
                        </label>
                    </div>

                    <div class="mt-4 grid gap-4 md:grid-cols-3">
                        <label class="admin-filter-field">
                            <span>From Name</span>
                            <input class="admin-input" type="text" name="from_name" value="{{ old('from_name', $smtp['from_name']) }}">
                        </label>
                        <label class="admin-filter-field">
                            <span>From Email</span>
                            <input class="admin-input" type="email" name="from_address" value="{{ old('from_address', $smtp['from_address']) }}">
                        </label>
                        <label class="admin-filter-field">
                            <span>Timeout</span>
                            <input class="admin-input" type="number" name="timeout" value="{{ old('timeout', $smtp['timeout']) }}">
                        </label>
                    </div>

                    <div class="mt-4 rounded-2xl border border-amber-400/25 bg-amber-500/10 px-4 py-4 text-sm text-amber-100">
                        Quick rule: if your provider certificate says something like <strong>*.stackmail.com</strong>, do not use a custom SMTP host like <strong>smtp.vertexexam.in</strong> on SSL 465. Use the provider host that matches the certificate, or switch to TLS on port 587 if your provider supports it.
                    </div>

                    <p class="mt-4 text-sm text-slate-300">Most SMTP providers also require the <strong>From Email</strong> to be an authorized sender, and many only allow the same mailbox you authenticate with in <strong>Username</strong>.</p>
                </div>

                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="admin-section-copy">
                            <h4>Incoming Mail (IMAP)</h4>
                            <p class="muted">Use these settings for inbox sync in the admin mail section. Authentication is usually required here too.</p>
                        </div>
                        <label class="checkbox-inline">
                            <input type="checkbox" name="imap_enabled" value="1" @checked(old('imap_enabled', $smtp['imap_enabled']))>
                            Enable IMAP inbox sync settings
                        </label>
                    </div>

                    <div class="mt-4 grid gap-4 md:grid-cols-2">
                        <label class="admin-filter-field">
                            <span>IMAP Host</span>
                            <input class="admin-input" type="text" name="imap_host" value="{{ old('imap_host', $smtp['imap_host']) }}">
                        </label>
                        <label class="admin-filter-field">
                            <span>IMAP Port</span>
                            <input class="admin-input" type="number" name="imap_port" value="{{ old('imap_port', $smtp['imap_port']) }}">
                        </label>
                    </div>

                    <div class="mt-4 grid gap-4 md:grid-cols-3">
                        <label class="admin-filter-field">
                            <span>IMAP Encryption</span>
                            <select class="admin-input" name="imap_encryption">
                                <option value="" @selected(old('imap_encryption', $smtp['imap_encryption']) === '')>None</option>
                                <option value="tls" @selected(old('imap_encryption', $smtp['imap_encryption']) === 'tls')>TLS</option>
                                <option value="ssl" @selected(old('imap_encryption', $smtp['imap_encryption']) === 'ssl')>SSL</option>
                            </select>
                        </label>
                        <label class="admin-filter-field">
                            <span>IMAP Username</span>
                            <input class="admin-input" type="text" name="imap_username" value="{{ old('imap_username', $smtp['imap_username']) }}">
                        </label>
                        <label class="admin-filter-field">
                            <span>IMAP Password</span>
                            <input class="admin-input" type="password" name="imap_password" value="{{ old('imap_password', $smtp['imap_password']) }}">
                        </label>
                    </div>

                    <div class="mt-4 grid gap-4 md:grid-cols-2">
                        <label class="admin-filter-field">
                            <span>IMAP Timeout</span>
                            <input class="admin-input" type="number" name="imap_timeout" value="{{ old('imap_timeout', $smtp['imap_timeout']) }}">
                        </label>
                        <div class="rounded-2xl border border-white/8 bg-slate-950/55 px-4 py-4 text-sm leading-7 text-slate-300">
                            Incoming note: saving IMAP here stores the server details for inbox sync. The current server still needs the PHP IMAP extension enabled before external inbox fetch can go live.
                        </div>
                    </div>
                </div>

                <button class="primary-cta">Save Mail Settings</button>
            </form>

            <div class="admin-card">
                <p class="text-base font-semibold text-white">Send Test Mail</p>
                <p class="mt-2 text-sm text-slate-300">Pehle SMTP save karo, phir test address par sample mail bhejo.</p>

                <form method="POST" action="{{ route('admin.settings.smtp.test-mail') }}" class="mt-5 space-y-4">
                    @csrf
                    <label class="admin-filter-field">
                        <span>Test Email Address</span>
                        <input class="admin-input" type="email" name="test_email" placeholder="you@example.com" required>
                    </label>
                    <button class="secondary-cta">Send Test Mail</button>
                </form>
            </div>
        </div>
    </section>

    <section id="whatsapp" class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>WhatsApp Meta & MSG91 Integration</h3>
                <p class="muted">Store both providers, but choose the active one explicitly before wiring messaging flows.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.settings.whatsapp.update') }}" class="space-y-5" style="margin-top:18px;">
            @csrf
            @method('PUT')
            <input type="hidden" name="template_language" value="{{ old('template_language', $whatsapp['template_language']) }}">
            <input type="hidden" name="meta_template_namespace" value="{{ old('meta_template_namespace', $whatsapp['meta_template_namespace']) }}">

            <label class="admin-filter-field" style="max-width:320px;">
                <span>Active WhatsApp Provider</span>
                <select class="admin-input" name="active_provider">
                    <option value="none" @selected(old('active_provider', $whatsapp['active_provider']) === 'none')>None</option>
                    <option value="meta" @selected(old('active_provider', $whatsapp['active_provider']) === 'meta')>Meta</option>
                    <option value="msg91" @selected(old('active_provider', $whatsapp['active_provider']) === 'msg91')>MSG91</option>
                </select>
            </label>

            <div class="grid gap-6 xl:grid-cols-2">
                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-base font-semibold text-white">WhatsApp Meta</p>
                        <label class="checkbox-inline">
                            <input type="checkbox" name="meta_enabled" value="1" @checked(old('meta_enabled', $whatsapp['meta_enabled']))>
                            Enabled
                        </label>
                    </div>
                    <div class="mt-4 space-y-4">
                        <label class="admin-filter-field">
                            <span>Access Token</span>
                            <input class="admin-input" type="password" name="meta_access_token" value="{{ old('meta_access_token', $whatsapp['meta_access_token']) }}">
                        </label>
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="admin-filter-field">
                                <span>Phone Number ID</span>
                                <input class="admin-input" type="text" name="meta_phone_number_id" value="{{ old('meta_phone_number_id', $whatsapp['meta_phone_number_id']) }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Business Account ID</span>
                                <input class="admin-input" type="text" name="meta_business_account_id" value="{{ old('meta_business_account_id', $whatsapp['meta_business_account_id']) }}">
                            </label>
                        </div>
                        <label class="admin-filter-field">
                            <span>Graph API Version</span>
                            <input class="admin-input" type="text" name="meta_graph_version" value="{{ old('meta_graph_version', $whatsapp['meta_graph_version']) }}" placeholder="v23.0">
                        </label>
                        <label class="admin-filter-field">
                            <span>Verify Token</span>
                            <input class="admin-input" type="password" name="meta_verify_token" value="{{ old('meta_verify_token', $whatsapp['meta_verify_token']) }}">
                        </label>
                    </div>
                </div>

                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-base font-semibold text-white">MSG91</p>
                        <label class="checkbox-inline">
                            <input type="checkbox" name="msg91_enabled" value="1" @checked(old('msg91_enabled', $whatsapp['msg91_enabled']))>
                            Enabled
                        </label>
                    </div>
                    <div class="mt-4 space-y-4">
                        <label class="admin-filter-field">
                            <span>Auth Key</span>
                            <input
                                class="admin-input"
                                type="password"
                                name="msg91_auth_key"
                                value="{{ old('msg91_auth_key', $whatsapp['msg91_auth_key']) }}"
                                autocomplete="new-password"
                                data-persisted-value="{{ old('msg91_auth_key', $whatsapp['msg91_auth_key']) }}"
                            >
                        </label>
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="admin-filter-field">
                                <span>Sender ID</span>
                                <input
                                    class="admin-input"
                                    type="text"
                                    name="msg91_sender_id"
                                    value="{{ old('msg91_sender_id', $whatsapp['msg91_sender_id']) }}"
                                    autocomplete="off"
                                    data-persisted-value="{{ old('msg91_sender_id', $whatsapp['msg91_sender_id']) }}"
                                >
                            </label>
                            <label class="admin-filter-field">
                                <span>Template ID</span>
                                <input class="admin-input" type="text" name="msg91_template_id" value="{{ old('msg91_template_id', $whatsapp['msg91_template_id']) }}">
                            </label>
                        </div>
                        <label class="admin-filter-field">
                            <span>Template Send Endpoint</span>
                            <input class="admin-input" type="url" name="msg91_endpoint" value="{{ old('msg91_endpoint', $whatsapp['msg91_endpoint']) }}">
                        </label>
                    </div>
                </div>
            </div>

            <button class="primary-cta">Save WhatsApp Settings</button>
        </form>

        <div class="grid gap-6 xl:grid-cols-[0.9fr,1.1fr]" style="margin-top:24px;">
                <div id="whatsapp-diagnostics" class="rounded-[24px] border border-white/8 bg-slate-950/55 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-base font-semibold text-white">One-Click WhatsApp Diagnostics</p>
                            <p class="mt-2 text-sm leading-7 text-slate-300">Run DNS, TCP 443, HTTPS GET, cURL, OpenSSL, Laravel Http timeout, and endpoint diagnostics from the same Laravel environment without sending any real WhatsApp message.</p>
                        </div>
                        @isset($whatsappDiagnostics)
                            <span class="rounded-full border px-3 py-1 text-[11px] uppercase tracking-[0.22em] {{ ($whatsappDiagnostics['final_verdict'] ?? 'unknown') === 'ok' ? 'border-emerald-400/30 bg-emerald-500/15 text-emerald-200' : 'border-rose-400/30 bg-rose-500/15 text-rose-200' }}">
                                {{ $whatsappDiagnostics['final_verdict'] ?? 'unknown' }}
                            </span>
                        @endisset
                    </div>

                    <form method="POST" action="{{ route('admin.settings.whatsapp.diagnose') }}" class="mt-5">
                        @csrf
                        <input type="hidden" name="provider" value="msg91">
                        <button class="secondary-cta">Run MSG91 Diagnostics</button>
                    </form>

                    @if ($whatsappDiagnostics)
                        <div class="mt-5 space-y-4">
                            <div class="grid gap-4 md:grid-cols-2">
                                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-200">
                                    <div><span class="text-slate-400">Provider:</span> {{ $whatsappDiagnostics['active_provider'] ?? 'none' }}</div>
                                    <div class="mt-2"><span class="text-slate-400">Endpoint:</span> <span class="break-all">{{ $whatsappDiagnostics['endpoint'] ?? '(empty)' }}</span></div>
                                    <div class="mt-2"><span class="text-slate-400">Sender ID:</span> {{ $whatsappDiagnostics['sender_id'] ?? '(empty)' }}</div>
                                    <div class="mt-2"><span class="text-slate-400">Auth Key:</span> {{ $whatsappDiagnostics['auth_key'] ?? '(empty)' }}</div>
                                </div>
                                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-200">
                                    <div><span class="text-slate-400">Final verdict:</span> {{ $whatsappDiagnostics['final_verdict'] ?? 'unknown' }}</div>
                                    <div><span class="text-slate-400">DNS:</span> {{ ($whatsappDiagnostics['dns']['pass'] ?? false) ? 'PASS' : 'FAIL' }}</div>
                                    <div class="mt-2"><span class="text-slate-400">cURL:</span> {{ ($whatsappDiagnostics['curl']['pass'] ?? false) ? 'PASS' : 'FAIL' }}</div>
                                    <div class="mt-2"><span class="text-slate-400">OpenSSL:</span> {{ ($whatsappDiagnostics['openssl']['pass'] ?? false) ? 'PASS' : 'FAIL' }}</div>
                                    <div class="mt-2"><span class="text-slate-400">Timeouts:</span> connect {{ data_get($whatsappDiagnostics, 'timeouts.connect_timeout_seconds', 'n/a') }}s / total {{ data_get($whatsappDiagnostics, 'timeouts.timeout_seconds', 'n/a') }}s</div>
                                </div>
                            </div>

                            @if (! empty($whatsappDiagnostics['dns']['records']))
                                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-200">
                                    <p class="text-xs uppercase tracking-[0.22em] text-slate-400">Resolved DNS Records</p>
                                    <p class="mt-3 break-all">{{ implode(', ', $whatsappDiagnostics['dns']['records']) }}</p>
                                </div>
                            @endif

                            <div class="space-y-4">
                                @foreach (($whatsappDiagnostics['targets'] ?? []) as $label => $target)
                                    @php
                                        $prettyLabel = match ($label) {
                                            'control_root' => 'control.msg91.com',
                                            'api_root' => 'api.msg91.com',
                                            default => 'configured endpoint',
                                        };
                                    @endphp
                                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-200">
                                        <div class="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p class="font-semibold text-white">{{ $prettyLabel }}</p>
                                                <p class="mt-1 break-all text-xs text-slate-400">{{ $target['url'] ?? '' }}</p>
                                            </div>
                                            <div class="text-right text-xs uppercase tracking-[0.18em] text-slate-400">
                                                <div>TCP 443: {{ ($target['tcp']['pass'] ?? false) ? 'PASS' : 'FAIL' }}</div>
                                                <div class="mt-1">HTTPS GET: {{ ($target['https']['pass'] ?? false) ? 'PASS' : 'FAIL' }}</div>
                                            </div>
                                        </div>

                                        <div class="mt-4 grid gap-4 md:grid-cols-2">
                                            <div class="rounded-xl border border-white/8 bg-slate-950/55 px-4 py-3">
                                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">TCP 443</p>
                                                <p class="mt-2 text-sm text-slate-200">
                                                    {{ data_get($target, 'tcp.error') ?: 'Connected in '.data_get($target, 'tcp.elapsed_ms', 'n/a').'ms' }}
                                                </p>
                                                @if (filled(data_get($target, 'tcp.errno')))
                                                    <p class="mt-2 text-xs text-slate-400">Errno: {{ data_get($target, 'tcp.errno') }}</p>
                                                @endif
                                            </div>
                                            <div class="rounded-xl border border-white/8 bg-slate-950/55 px-4 py-3">
                                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">HTTPS GET</p>
                                                <p class="mt-2 text-sm text-slate-200">
                                                    {{ data_get($target, 'https.error') ?: 'HTTP '.data_get($target, 'https.http_status', 'n/a').' in '.data_get($target, 'https.elapsed_ms', 'n/a').'ms' }}
                                                </p>
                                                @if (filled(data_get($target, 'https.exception_class')))
                                                    <p class="mt-2 text-xs text-slate-400">Exception: {{ data_get($target, 'https.exception_class') }}</p>
                                                @endif
                                                @if (filled(data_get($target, 'https.curl_errno')))
                                                    <p class="mt-2 text-xs text-slate-400">cURL errno: {{ data_get($target, 'https.curl_errno') }}</p>
                                                @endif
                                                @if (filled(data_get($target, 'https.response_body_preview')))
                                                    <p class="mt-2 break-words text-xs text-slate-400">Response: {{ data_get($target, 'https.response_body_preview') }}</p>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <p class="text-base font-semibold text-white">Send WhatsApp Test</p>
                    <p class="mt-2 text-sm leading-7 text-slate-300">Use any locked template with JSON bindings to verify the active provider before wiring production automations.</p>

                    <form method="POST" action="{{ route('admin.settings.whatsapp.test-send') }}" class="mt-5 space-y-4">
                        @csrf
                        <label class="admin-filter-field">
                            <span>Recipient Phone</span>
                            <input class="admin-input" type="text" name="test_phone" value="{{ old('test_phone') }}" placeholder="919876543210" required>
                        </label>
                        <label class="admin-filter-field">
                            <span>Template</span>
                            <select class="admin-input" name="template_name">
                                @foreach (($whatsappTemplates ?? []) as $template)
                                    <option value="{{ $template['name'] }}" @selected(old('template_name') === $template['name'])>{{ $template['name'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="admin-filter-field">
                            <span>Bindings JSON</span>
                            <textarea class="admin-input" name="template_bindings" rows="5" placeholder='{"1":"Aman","2":"142","3":"200"}'>{{ old('template_bindings') }}</textarea>
                        </label>
                        <button class="secondary-cta">Send WhatsApp Test</button>
                    </form>
                </div>

                <div class="rounded-[24px] border border-white/8 bg-slate-950/55 p-5">
                    <p class="text-base font-semibold text-white">Automation Hooks Live</p>
                    <div class="mt-4 space-y-3 text-sm leading-7 text-slate-300">
                        <p><strong class="text-white">Live now:</strong> result-ready messages after mock submission, admin notice sends from student profile, and artisan reminders for trial / premium expiry.</p>
                        <p><strong class="text-white">Provider note:</strong> Meta Cloud API payload is production-ready. MSG91 adapter uses a configurable endpoint and template mapping so it can align with the cURL generated in your MSG91 panel.</p>
                        <p><strong class="text-white">Registration OTP:</strong> the sending method is ready in the service layer as <code>vertex_otp_register</code>. Your current registration UX is still password-based, so OTP verification flow itself can be turned on separately.</p>
                    </div>
                </div>
        </div>
    </section>

    <section id="cashfree" class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Cashfree Integration</h3>
                <p class="muted">Cashfree is configured only for website payment flow. Android upgrade path should redirect users to the website to avoid Play Store payment charges.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.settings.payments.update') }}" class="space-y-5" style="margin-top:18px;">
            @csrf
            @method('PUT')

            <div class="grid gap-4 md:grid-cols-3">
                <label class="checkbox-inline">
                    <input type="checkbox" name="cashfree_enabled" value="1" @checked(old('cashfree_enabled', $payments['cashfree_enabled']))>
                    Enable Cashfree
                </label>
                <label class="admin-filter-field">
                    <span>Environment</span>
                    <select class="admin-input" name="cashfree_environment">
                        <option value="sandbox" @selected(old('cashfree_environment', $payments['cashfree_environment']) === 'sandbox')>Sandbox</option>
                        <option value="live" @selected(old('cashfree_environment', $payments['cashfree_environment']) === 'live')>Live</option>
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Upgrade Mode</span>
                    <select class="admin-input" name="upgrade_mode">
                        <option value="website_redirect" @selected(old('upgrade_mode', $payments['upgrade_mode']) === 'website_redirect')>Website Redirect Only</option>
                    </select>
                </label>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <label class="admin-filter-field">
                    <span>Cashfree App ID</span>
                    <input class="admin-input" type="password" name="cashfree_app_id" value="{{ old('cashfree_app_id', $payments['cashfree_app_id']) }}">
                </label>
                <label class="admin-filter-field">
                    <span>Cashfree Secret Key</span>
                    <input class="admin-input" type="password" name="cashfree_secret_key" value="{{ old('cashfree_secret_key', $payments['cashfree_secret_key']) }}">
                </label>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <label class="admin-filter-field">
                    <span>Return URL</span>
                    <input class="admin-input" type="text" name="cashfree_return_url" value="{{ old('cashfree_return_url', $payments['cashfree_return_url']) }}">
                    <small class="mt-2 block text-xs text-slate-400">Recommended: {{ url('/payments/cashfree/return/{payment_order_id}') }}</small>
                </label>
                <label class="admin-filter-field">
                    <span>Mobile Return URL</span>
                    <input class="admin-input" type="text" name="cashfree_mobile_return_url" value="{{ old('cashfree_mobile_return_url', $payments['cashfree_mobile_return_url']) }}">
                    <small class="mt-2 block text-xs text-slate-400">Recommended: vertexexam://cashfree-return</small>
                </label>
            </div>

            <div class="grid gap-4 md:grid-cols-1">
                <label class="admin-filter-field">
                    <span>Notify / Webhook URL</span>
                    <input class="admin-input" type="url" name="cashfree_notify_url" value="{{ old('cashfree_notify_url', $payments['cashfree_notify_url']) }}">
                    <small class="mt-2 block text-xs text-slate-400">Recommended: {{ route('billing.cashfree.webhook') }}</small>
                </label>
            </div>

            <label class="admin-filter-field">
                <span>Webhook Secret</span>
                <input class="admin-input" type="password" name="cashfree_webhook_secret" value="{{ old('cashfree_webhook_secret', $payments['cashfree_webhook_secret']) }}">
            </label>

            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-300">
                Android purchase note: show premium CTA in app, but route payment to the website checkout flow only.
            </div>

            <button class="primary-cta">Save Cashfree Settings</button>
        </form>
    </section>

    <section id="onesignal" class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>OneSignal Push Notification Integration</h3>
                <p class="muted">Store notification credentials and Android channel information for later app push rollout.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.settings.onesignal.update') }}" class="space-y-4" style="margin-top:18px;">
            @csrf
            @method('PUT')

            <label class="checkbox-inline">
                <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $onesignal['enabled']))>
                Enable OneSignal
            </label>

            <div class="grid gap-4 md:grid-cols-2">
                <label class="admin-filter-field">
                    <span>App ID</span>
                    <input class="admin-input" type="password" name="app_id" value="{{ old('app_id', $onesignal['app_id']) }}">
                </label>
                <label class="admin-filter-field">
                    <span>REST API Key</span>
                    <input class="admin-input" type="password" name="rest_api_key" value="{{ old('rest_api_key', $onesignal['rest_api_key']) }}">
                </label>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <label class="admin-filter-field">
                    <span>User Auth Key</span>
                    <input class="admin-input" type="password" name="user_auth_key" value="{{ old('user_auth_key', $onesignal['user_auth_key']) }}">
                </label>
                <label class="admin-filter-field">
                    <span>Android Channel ID</span>
                    <input class="admin-input" type="text" name="android_channel_id" value="{{ old('android_channel_id', $onesignal['android_channel_id']) }}">
                </label>
            </div>

            <button class="primary-cta">Save OneSignal Settings</button>
        </form>
    </section>

    <section id="plan-rules" class="admin-card" style="margin-top:18px;">
        <div class="admin-section-copy">
            <h3>Plan Rules</h3>
            <p class="muted">Control what each plan can access. These limits decide mock availability, question practice capacity, difficulty restrictions, and whether AI features stay enabled for that plan.</p>
        </div>

        <div class="mt-5 rounded-[24px] border border-white/8 bg-white/5 p-4 text-sm text-slate-300">
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-slate-400">Daily Mock Limit</p>
                    <p class="mt-1">How many mocks a student can start in one day.</p>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-slate-400">Weekly Mock Limit</p>
                    <p class="mt-1">Weekly cap across all mock starts for that plan.</p>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-slate-400">Random Practice Limit</p>
                    <p class="mt-1">Daily question allowance for mixed or random practice.</p>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-slate-400">Subject Practice Limit</p>
                    <p class="mt-1">Daily question allowance for subject-focused practice.</p>
                </div>
            </div>
            <p class="mt-4 text-xs text-slate-400">Tip: set any numeric limit to <strong class="text-slate-200">0</strong> to fully disable that access for the selected plan.</p>
        </div>

        <div class="grid gap-6 lg:grid-cols-2" style="margin-top:18px;">
            @foreach ($planRules as $rule)
                @php
                    $planPurpose = [
                        'trial' => 'Use this block to control the short-term trial experience after OTP activation.',
                        'free' => 'Use this block to control limits for users who have not unlocked any paid plan.',
                        'premium' => 'Use this block to control the full paid experience for premium students.',
                    ][$rule->plan_type] ?? 'Use this block to control access rules for this plan.';
                    $dailyPracticeTotal = (int) $rule->daily_random_practice_limit + (int) $rule->daily_subject_practice_limit;
                @endphp
                <section class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <div class="mb-4 flex items-center justify-between">
                        <div>
                            <p class="text-lg font-semibold text-white">{{ ucfirst($rule->plan_type) }} Rule</p>
                            <p class="mt-1 text-sm text-slate-400">{{ $planPurpose }}</p>
                        </div>
                        <span class="rounded-full bg-white/6 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-200">{{ $rule->plan_type }}</span>
                    </div>
                    <form method="POST" action="{{ route('admin.settings.rules.update', $rule) }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <div class="grid grid-cols-2 gap-3">
                            <label class="admin-filter-field">
                                <span>Daily Mock Limit</span>
                                <input class="admin-input" type="number" name="daily_mock_limit" value="{{ $rule->daily_mock_limit }}">
                                <small class="mt-2 block text-xs text-slate-400">Mocks allowed per day for this plan.</small>
                            </label>
                            <label class="admin-filter-field">
                                <span>Weekly Mock Limit</span>
                                <input class="admin-input" type="number" name="weekly_mock_limit" value="{{ $rule->weekly_mock_limit }}">
                                <small class="mt-2 block text-xs text-slate-400">Total mock attempts allowed in 7 days.</small>
                            </label>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="admin-filter-field">
                                <span>Daily Random Practice Limit</span>
                                <input class="admin-input" type="number" name="daily_random_practice_limit" value="{{ $rule->daily_random_practice_limit }}">
                                <small class="mt-2 block text-xs text-slate-400">Question count allowed in mixed/random practice each day.</small>
                            </label>
                            <label class="admin-filter-field">
                                <span>Daily Subject Practice Limit</span>
                                <input class="admin-input" type="number" name="daily_subject_practice_limit" value="{{ $rule->daily_subject_practice_limit }}">
                                <small class="mt-2 block text-xs text-slate-400">Question count allowed in subject-wise practice each day.</small>
                            </label>
                        </div>
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3 text-sm text-slate-200">
                            <span class="block text-[10px] uppercase tracking-[0.2em] text-slate-400">Total Daily Practice Limit</span>
                            <strong class="mt-1 block text-base text-white">{{ $dailyPracticeTotal }} Q/Day</strong>
                            <small class="mt-1 block text-xs text-slate-400">Random + subject practice combined.</small>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3 text-sm text-slate-200">
                                <input type="checkbox" name="hard_only" value="1" @checked($rule->hard_only)> Hard Only
                                <small class="mt-2 block text-xs text-slate-400">Force practice sessions to serve only hard difficulty questions.</small>
                            </label>
                            <label class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3 text-sm text-slate-200">
                                <input type="checkbox" name="ai_enabled" value="1" @checked($rule->ai_enabled)> AI Enabled
                                <small class="mt-2 block text-xs text-slate-400">Allow AI mentor, AI guidance, and related assistant features for this plan.</small>
                            </label>
                        </div>
                        <button class="primary-cta w-full justify-center">Update Rule</button>
                    </form>
                </section>
            @endforeach
        </div>
    </section>

    <script>
        document.querySelectorAll('[data-preview-target]').forEach((input) => {
            input.addEventListener('change', (event) => {
                const file = event.target.files?.[0];
                const targetId = event.target.getAttribute('data-preview-target');
                const target = document.getElementById(targetId);

                if (!file || !target) {
                    return;
                }

                const objectUrl = URL.createObjectURL(file);

                if (target.tagName === 'IMG') {
                    target.src = objectUrl;
                    return;
                }

                target.innerHTML = '';
                const image = document.createElement('img');
                image.src = objectUrl;
                image.alt = 'Preview';
                image.className = target.className;
                target.replaceWith(image);
                image.id = targetId;
            });
        });

        document.querySelectorAll('[data-persisted-value]').forEach((input) => {
            const persistedValue = input.dataset.persistedValue ?? '';

            if (input.value === '' && persistedValue !== '') {
                input.value = persistedValue;
            }
        });
    </script>
</x-layouts.admin>
