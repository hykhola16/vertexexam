<x-layouts.admin
    title="Monitoring Settings"
    eyebrow="Monitoring"
    heading="Monitoring Settings"
    subheading="Tune thresholds, cooldown, and alert delivery for the production monitoring scheduler."
>
    <section class="admin-card">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Alert Delivery</h3>
                <p class="muted">These settings control where alerts go and how quickly repeat emails are suppressed.</p>
            </div>
            <a href="{{ route('admin.system-health.index') }}" class="secondary-cta">Back to System Health</a>
        </div>

        <form method="POST" action="{{ route('admin.system-health.settings.update') }}" class="space-y-5" style="margin-top:18px;">
            @csrf
            @method('PUT')

            <div class="grid gap-4 md:grid-cols-2">
                <label class="admin-filter-field">
                    <span>Admin Alert Email</span>
                    <input class="admin-input" type="email" name="admin_email" value="{{ old('admin_email', $settings->admin_email) }}" required>
                </label>
                <label class="checkbox-inline">
                    <input type="checkbox" name="enable_email_alerts" value="1" @checked(old('enable_email_alerts', $settings->enable_email_alerts))>
                    Enable email alerts
                </label>
            </div>

            <div class="grid gap-4 md:grid-cols-4">
                <label class="admin-filter-field">
                    <span>CPU Threshold</span>
                    <input class="admin-input" type="number" min="1" max="100" name="cpu_threshold" value="{{ old('cpu_threshold', $settings->cpu_threshold) }}" required>
                </label>
                <label class="admin-filter-field">
                    <span>RAM Threshold</span>
                    <input class="admin-input" type="number" min="1" max="100" name="ram_threshold" value="{{ old('ram_threshold', $settings->ram_threshold) }}" required>
                </label>
                <label class="admin-filter-field">
                    <span>Disk Threshold</span>
                    <input class="admin-input" type="number" min="1" max="100" name="disk_threshold" value="{{ old('disk_threshold', $settings->disk_threshold) }}" required>
                </label>
                <label class="admin-filter-field">
                    <span>Cooldown Minutes</span>
                    <input class="admin-input" type="number" min="1" max="1440" name="alert_cooldown_minutes" value="{{ old('alert_cooldown_minutes', $settings->alert_cooldown_minutes) }}" required>
                </label>
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                <label class="admin-filter-field">
                    <span>Laravel Error Threshold</span>
                    <input class="admin-input" type="number" min="1" name="error_threshold" value="{{ old('error_threshold', $settings->error_threshold) }}" required>
                </label>
                <label class="admin-filter-field">
                    <span>Payment Failure Threshold</span>
                    <input class="admin-input" type="number" min="1" name="payment_failure_threshold" value="{{ old('payment_failure_threshold', $settings->payment_failure_threshold) }}" required>
                </label>
                <label class="admin-filter-field">
                    <span>AI Failure Threshold</span>
                    <input class="admin-input" type="number" min="1" name="ai_failure_threshold" value="{{ old('ai_failure_threshold', $settings->ai_failure_threshold) }}" required>
                </label>
            </div>

            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm leading-7 text-slate-300">
                The scheduler checks health every minute. Cooldown stops duplicate emails for the same alert key within the configured window, but dashboard records still update in real time.
            </div>

            <button class="primary-cta">Save Monitoring Settings</button>
        </form>
    </section>
</x-layouts.admin>
