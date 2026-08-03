<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Manage Job Alerts | VertexExam</title>
    @viteReactRefresh
    @vite(['resources/js/pages/jobs-alerts-manage.js'])
</head>
<body>
@php
    $options = $alertOptions ?? [];
    $appLinks = $jobsAppLinks ?? [];
@endphp
<div class="job-alerts-shell">
    <div class="job-alerts-page">
        <header class="job-alerts-topbar">
            <div class="job-alerts-brand">
                <span class="job-alerts-brand__mark">V</span>
                <div>
                    <p class="job-alerts-brand__eyebrow">VertexExam Jobs</p>
                    <h1 class="job-alerts-brand__title">Manage Anonymous Job Alerts</h1>
                    <p class="job-alerts-brand__sub">No login, no saved jobs, no personal account required.</p>
                </div>
            </div>
            <div class="job-alerts-topbar__actions">
                <a href="{{ route('jobs.index') }}" class="job-alerts-linkbtn">Back to Jobs</a>
                <a href="{{ data_get($appLinks, 'play_store_url') }}" target="_blank" rel="noreferrer" class="job-alerts-linkbtn">
                    <img src="{{ asset('images/google-play-badge.svg') }}" alt="Get it on Google Play" style="height:32px;width:auto;">
                </a>
            </div>
        </header>

        <section class="job-alerts-hero job-alerts-card">
            <div>
                <span class="job-alerts-hero__eyebrow">Phase 7 Anonymous Device Alerts</span>
                <h2 class="job-alerts-hero__title">Get verified <span>job alerts</span> on this browser.</h2>
                <p class="job-alerts-hero__copy">Choose the states, organizations, exams, categories, and update types you care about. Alerts stay attached to this browser installation only, so you never need to create an account just to receive recruitment updates.</p>

                <div class="job-alerts-inlinegrid">
                    <div class="job-alerts-inlinecard">
                        <p class="job-alerts-inlinecard__label">Identity Model</p>
                        <p class="job-alerts-inlinecard__value">Anonymous installation UUID</p>
                        <p class="job-alerts-inlinecard__meta">No name, no phone, no email, no login required.</p>
                    </div>
                    <div class="job-alerts-inlinecard">
                        <p class="job-alerts-inlinecard__label">Channels</p>
                        <p class="job-alerts-inlinecard__value">Web push now</p>
                        <p class="job-alerts-inlinecard__meta">Mobile push support is ready on the backend without coupling alerts to student accounts.</p>
                    </div>
                    <div class="job-alerts-inlinecard">
                        <p class="job-alerts-inlinecard__label">Admin Safety</p>
                        <p class="job-alerts-inlinecard__value">Publish does not auto-send</p>
                        <p class="job-alerts-inlinecard__meta">Lifecycle events create admin-reviewable campaigns before delivery starts.</p>
                    </div>
                </div>
            </div>

            <aside class="job-alerts-statuspanel">
                <div class="job-alerts-statuspanel__head">
                    <div>
                        <h2 class="job-alerts-statuspanel__title">This Device Status</h2>
                        <p class="job-alerts-statuspanel__sub">Use one click to enable notifications, then save the exact recruitment signals you want on this device.</p>
                    </div>
                    <span id="alerts-status-badge" class="job-alerts-badge job-alerts-badge--gray">Not linked</span>
                </div>

                <div class="job-alerts-statuslist">
                    <div class="job-alerts-statusrow">
                        <p class="job-alerts-statusrow__label">Browser Support</p>
                        <p class="job-alerts-statusrow__value" id="alerts-support-value">Checking...</p>
                    </div>
                    <div class="job-alerts-statusrow">
                        <p class="job-alerts-statusrow__label">Notification Permission</p>
                        <p class="job-alerts-statusrow__value" id="alerts-permission-value">Checking...</p>
                    </div>
                    <div class="job-alerts-statusrow">
                        <p class="job-alerts-statusrow__label">Device Link</p>
                        <p class="job-alerts-statusrow__value" id="alerts-device-value">Not linked yet</p>
                    </div>
                    <div class="job-alerts-statusrow">
                        <p class="job-alerts-statusrow__label">Delivery State</p>
                        <p class="job-alerts-statusrow__value" id="alerts-delivery-value">Waiting for setup</p>
                    </div>
                </div>

                <div class="job-alerts-statuspanel__actions">
                    <button type="button" class="job-alerts-primarybtn" id="alerts-enable-btn">Enable Browser Alerts</button>
                    <button type="button" class="job-alerts-ghostbtn" id="alerts-pause-btn">Pause Alerts</button>
                    <button type="button" class="job-alerts-ghostbtn" id="alerts-resume-btn">Resume Alerts</button>
                    <button type="button" class="job-alerts-ghostbtn" id="alerts-remove-btn">Remove Device</button>
                </div>
            </aside>
        </section>

        @if (! $jobsAlertsEnabled)
            <div class="job-alerts-disabled">
                Jobs alerts are currently disabled in configuration. You can still review the preference UI, but device subscription collection and delivery are not active until `JOBS_ALERTS_ENABLED=true`.
            </div>
        @endif

        <div class="job-alerts-grid">
            <section class="job-alerts-card">
                <div class="job-alerts-card__head">
                    <div>
                        <h2 class="job-alerts-card__title">Choose Your Alert Preferences</h2>
                        <p class="job-alerts-card__sub">Selections are stored only for this device. You can pause or remove them anytime without signing in.</p>
                    </div>
                    <div class="job-alerts-callout">Tip: You can save preferences before granting push permission. Once you enable browser notifications, this same device profile will be upgraded to a live web-push subscription.</div>
                </div>

                <div class="job-alerts-fieldset">
                    <h3 class="job-alerts-fieldset__title">Global Coverage</h3>
                    <p class="job-alerts-fieldset__sub">Enable this only if you want all future jobs updates from the public portal, regardless of state or organization.</p>
                    <label class="job-alerts-toggle">
                        <input type="checkbox" id="pref-all-jobs">
                        <span>Follow all jobs updates on this device</span>
                    </label>
                </div>

                <div class="job-alerts-fieldset">
                    <h3 class="job-alerts-fieldset__title">Specific Recruitments</h3>
                    <p class="job-alerts-fieldset__sub">Follow named recruitments directly when you only care about exact vacancies or exam cycles.</p>
                    <div class="job-alerts-optiongrid">
                        @forelse (($options['recruitments'] ?? []) as $recruitment)
                            <label class="job-alerts-option">
                                <input type="checkbox" data-pref-group="recruitment_ids" value="{{ $recruitment['id'] }}">
                                <span>
                                    <p class="job-alerts-option__label">{{ $recruitment['title'] }}</p>
                                    <p class="job-alerts-option__meta">{{ $recruitment['organization'] ?: 'Unassigned' }} - {{ str_replace('_', ' ', $recruitment['stage'] ?: 'job_vacancy') }}</p>
                                </span>
                            </label>
                        @empty
                            <div class="job-alerts-callout">No public recruitments are available yet for direct following.</div>
                        @endforelse
                    </div>
                </div>

                @foreach ([
                    'organizations' => 'Organizations',
                    'departments' => 'Departments',
                    'states' => 'States',
                    'districts' => 'Districts',
                    'categories' => 'Categories',
                    'exams' => 'Exams',
                ] as $key => $label)
                    <div class="job-alerts-fieldset">
                        <h3 class="job-alerts-fieldset__title">{{ $label }}</h3>
                        <p class="job-alerts-fieldset__sub">Pick one or many {{ strtolower($label) }} to narrow this device's alerts.</p>
                        <div class="job-alerts-optiongrid">
                            @forelse (($options[$key] ?? []) as $value)
                                <label class="job-alerts-option">
                                    <input type="checkbox" data-pref-group="{{ $key }}" value="{{ $value }}">
                                    <span>
                                        <p class="job-alerts-option__label">{{ $value }}</p>
                                    </span>
                                </label>
                            @empty
                                <div class="job-alerts-callout">No {{ strtolower($label) }} are available in the current public jobs dataset.</div>
                            @endforelse
                        </div>
                    </div>
                @endforeach

                <div class="job-alerts-fieldset">
                    <h3 class="job-alerts-fieldset__title">Update Types</h3>
                    <p class="job-alerts-fieldset__sub">If you leave this blank, the device can receive all event types matched by your other preferences.</p>
                    <div class="job-alerts-optiongrid">
                        @foreach (($options['event_types'] ?? []) as $event)
                            <label class="job-alerts-option">
                                <input type="checkbox" data-pref-group="event_types" value="{{ $event['key'] }}">
                                <span>
                                    <p class="job-alerts-option__label">{{ $event['label'] }}</p>
                                    <p class="job-alerts-option__meta">{{ str_replace('_', ' ', $event['key']) }}</p>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="job-alerts-actionsbar">
                    <div class="job-alerts-message" id="alerts-message" aria-live="polite"></div>
                    <button type="button" class="job-alerts-primarybtn" id="alerts-save-btn">Save Preferences</button>
                </div>
            </section>

            <aside class="job-alerts-sidecard">
                <section class="job-alerts-card">
                    <div class="job-alerts-card__head">
                        <div>
                            <h2 class="job-alerts-card__title">How It Works</h2>
                            <p class="job-alerts-card__sub">Delivery belongs to this browser installation, not a student account.</p>
                        </div>
                    </div>
                    <div class="job-alerts-sidecard__metric">
                        <p class="job-alerts-sidecard__label">Step 1</p>
                        <p class="job-alerts-sidecard__value">Save your preference mix</p>
                        <p class="job-alerts-sidecard__copy">Select organizations, states, or event types and store them against an anonymous device record.</p>
                    </div>
                    <div class="job-alerts-sidecard__metric">
                        <p class="job-alerts-sidecard__label">Step 2</p>
                        <p class="job-alerts-sidecard__value">Enable browser permission</p>
                        <p class="job-alerts-sidecard__copy">If the browser supports push, a secure VAPID-backed subscription is stored for this same device profile.</p>
                    </div>
                    <div class="job-alerts-sidecard__metric">
                        <p class="job-alerts-sidecard__label">Step 3</p>
                        <p class="job-alerts-sidecard__value">Admin confirms campaign send</p>
                        <p class="job-alerts-sidecard__copy">Publishing lifecycle data never auto-notifies. Admins preview and send matching campaigns separately.</p>
                    </div>
                </section>

                <section class="job-alerts-card">
                    <div class="job-alerts-card__head">
                        <div>
                            <h2 class="job-alerts-card__title">Privacy Notes</h2>
                            <p class="job-alerts-card__sub">The backend stores only what is required to route alerts.</p>
                        </div>
                    </div>
                    <div class="job-alerts-callout">
                        No email, phone number, password, or personal dashboard is used here. Device management is protected with an anonymous device secret and masked subscription metadata.
                    </div>
                </section>
            </aside>
        </div>
    </div>
</div>

<script>
    (() => {
        const config = {
            enabled: @json((bool) $jobsAlertsEnabled),
            webPushEnabled: @json((bool) $jobsWebPushEnabled),
            publicKey: @json((string) $jobsAlertsPublicKey),
            serviceWorkerPath: @json((string) $jobsAlertsServiceWorker),
            prefill: @json($jobsAlertPrefill ?? []),
        };

        const state = {
            installationUuid: null,
            device: null,
            preferencesLoaded: false,
        };

        const storageKeys = {
            installationUuid: 'vertex_jobs_alerts_installation_uuid',
            publicId: 'vertex_jobs_alerts_public_id',
            deviceSecret: 'vertex_jobs_alerts_device_secret',
        };

        const els = {
            badge: document.getElementById('alerts-status-badge'),
            support: document.getElementById('alerts-support-value'),
            permission: document.getElementById('alerts-permission-value'),
            device: document.getElementById('alerts-device-value'),
            delivery: document.getElementById('alerts-delivery-value'),
            message: document.getElementById('alerts-message'),
            enable: document.getElementById('alerts-enable-btn'),
            pause: document.getElementById('alerts-pause-btn'),
            resume: document.getElementById('alerts-resume-btn'),
            remove: document.getElementById('alerts-remove-btn'),
            save: document.getElementById('alerts-save-btn'),
            allJobs: document.getElementById('pref-all-jobs'),
        };

        const supportsPush = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

        const getCsrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        const setMessage = (text, tone = 'info') => {
            els.message.textContent = text || '';
            els.message.dataset.tone = tone;
        };

        const toTitle = (value) => {
            if (!value) return 'Unknown';
            return String(value).replaceAll('_', ' ').replace(/\b\w/g, (char) => char.toUpperCase());
        };

        const getInstallationUuid = () => {
            let uuid = window.localStorage.getItem(storageKeys.installationUuid);
            if (!uuid) {
                uuid = window.crypto?.randomUUID?.() || 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
                    const random = Math.random() * 16 | 0;
                    const value = char === 'x' ? random : (random & 0x3 | 0x8);
                    return value.toString(16);
                });
                window.localStorage.setItem(storageKeys.installationUuid, uuid);
            }
            return uuid;
        };

        const getStoredDeviceIdentity = () => ({
            public_id: window.localStorage.getItem(storageKeys.publicId) || '',
            device_secret: window.localStorage.getItem(storageKeys.deviceSecret) || '',
        });

        const persistIdentity = (device) => {
            if (device?.public_id) {
                window.localStorage.setItem(storageKeys.publicId, device.public_id);
            }
            if (device?.device_secret) {
                window.localStorage.setItem(storageKeys.deviceSecret, device.device_secret);
            }
        };

        const clearIdentity = () => {
            window.localStorage.removeItem(storageKeys.publicId);
            window.localStorage.removeItem(storageKeys.deviceSecret);
            state.device = null;
        };

        const collectEnvironment = () => ({
            browser_name: navigator.userAgentData?.brands?.map((item) => item.brand).join(', ').slice(0, 120) || navigator.appName,
            browser_version: navigator.userAgentData?.brands?.map((item) => item.version).join(', ').slice(0, 60) || navigator.appVersion.slice(0, 60),
            os_name: navigator.platform || 'Unknown',
            os_version: '',
            locale: navigator.language || 'en-IN',
            timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || 'Asia/Kolkata',
            metadata: {
                user_agent: navigator.userAgent,
                source: 'jobs_alerts_manage',
            },
        });

        const urlBase64ToUint8Array = (base64String) => {
            const padding = '='.repeat((4 - base64String.length % 4) % 4);
            const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
            const rawData = window.atob(base64);
            return Uint8Array.from([...rawData].map((char) => char.charCodeAt(0)));
        };

        const apiRequest = async (url, options = {}) => {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    ...options.headers,
                },
                ...options,
            });

            const payload = await response.json().catch(() => ({}));
            if (!response.ok || payload.success === false) {
                throw new Error(payload.message || 'Request failed.');
            }

            return payload;
        };

        const applyPrefsToForm = (prefs = {}) => {
            els.allJobs.checked = !!prefs.all_jobs;
            document.querySelectorAll('[data-pref-group]').forEach((input) => {
                const group = input.dataset.prefGroup;
                const values = Array.isArray(prefs[group]) ? prefs[group].map((item) => String(item)) : [];
                input.checked = values.includes(String(input.value));
            });
        };

        const applyPrefill = () => {
            if (state.preferencesLoaded) {
                return;
            }

            const prefill = config.prefill || {};
            if (prefill.recruitment_id) {
                const input = document.querySelector(`[data-pref-group="recruitment_ids"][value="${prefill.recruitment_id}"]`);
                if (input) input.checked = true;
            }

            [
                ['organizations', prefill.organization],
                ['departments', prefill.department],
                ['states', prefill.state],
                ['categories', prefill.category],
                ['exams', prefill.exam],
                ['event_types', prefill.event_type],
            ].forEach(([group, value]) => {
                if (!value) return;
                const input = [...document.querySelectorAll(`[data-pref-group="${group}"]`)].find((item) => item.value === value);
                if (input) input.checked = true;
            });
        };

        const serializePreferences = () => {
            const groups = ['recruitment_ids', 'organizations', 'departments', 'states', 'districts', 'categories', 'exams', 'event_types'];
            const payload = {
                public_id: state.device?.public_id || getStoredDeviceIdentity().public_id,
                device_secret: state.device?.device_secret || getStoredDeviceIdentity().device_secret,
                all_jobs: !!els.allJobs.checked,
            };

            groups.forEach((group) => {
                payload[group] = [...document.querySelectorAll(`[data-pref-group="${group}"]:checked`)].map((input) => {
                    if (group === 'recruitment_ids') {
                        return Number(input.value);
                    }
                    return input.value;
                });
            });

            return payload;
        };

        const renderStatus = () => {
            const permission = ('Notification' in window ? Notification.permission : 'unsupported');
            const linked = !!state.device?.public_id;
            const active = !!state.device?.is_active;
            const paused = !!state.device?.is_paused;
            const supported = supportsPush();

            els.support.textContent = supported ? 'Supported on this browser' : 'Push not supported here';
            els.permission.textContent = toTitle(permission);
            els.device.textContent = linked ? `${state.device.public_id} - ${state.device.masked_endpoint || state.device.masked_push_token || 'Anonymous device linked'}` : 'Not linked yet';
            els.delivery.textContent = !linked
                ? 'Waiting for setup'
                : paused
                    ? 'Paused on this device'
                    : active
                        ? 'Ready to receive matching campaigns'
                        : 'Inactive until browser alerts are granted';

            const badgeTone = !supported ? 'orange' : !linked ? 'gray' : paused ? 'orange' : active ? 'green' : permission === 'denied' ? 'red' : 'blue';
            const badgeText = !supported ? 'Unsupported' : !linked ? 'Not linked' : paused ? 'Paused' : active ? 'Active' : toTitle(permission);
            els.badge.className = `job-alerts-badge job-alerts-badge--${badgeTone}`;
            els.badge.textContent = badgeText;

            els.pause.disabled = !linked || paused;
            els.resume.disabled = !linked || !paused;
            els.remove.disabled = !linked;
            els.save.disabled = !config.enabled;
            els.enable.disabled = !config.enabled || !config.webPushEnabled;
        };

        const registerAnonymousDevice = async (permissionStatus = 'default') => {
            const identity = getStoredDeviceIdentity();
            const payload = {
                public_id: identity.public_id || null,
                device_secret: identity.device_secret || null,
                installation_uuid: state.installationUuid,
                channel: 'web_push',
                platform: 'web',
                permission_status: permissionStatus,
                ...collectEnvironment(),
            };

            const response = await apiRequest(@json(route('jobs.alerts.devices.register')), {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            state.device = response.data.device;
            persistIdentity(response.data.device);
            return response;
        };

        const loadPreferences = async () => {
            const identity = getStoredDeviceIdentity();
            if (!identity.public_id || !identity.device_secret) {
                applyPrefill();
                renderStatus();
                return;
            }

            const url = new URL(@json(route('jobs.alerts.preferences.show')), window.location.origin);
            url.searchParams.set('public_id', identity.public_id);
            url.searchParams.set('device_secret', identity.device_secret);

            const response = await apiRequest(url.toString(), { method: 'GET' });
            state.device = { ...response.data.device, device_secret: identity.device_secret };
            state.preferencesLoaded = true;
            applyPrefsToForm(response.data.preferences || {});
            renderStatus();
        };

        const ensureDeviceIdentity = async () => {
            if (state.device?.public_id || getStoredDeviceIdentity().public_id) {
                return;
            }

            await registerAnonymousDevice(('Notification' in window ? Notification.permission : 'unsupported'));
        };

        const savePreferences = async () => {
            await ensureDeviceIdentity();
            const payload = serializePreferences();

            const response = await apiRequest(@json(route('jobs.alerts.preferences.update')), {
                method: 'PUT',
                body: JSON.stringify(payload),
            });

            state.device = { ...response.data.device, device_secret: payload.device_secret };
            state.preferencesLoaded = true;
            setMessage('Jobs alert preferences saved for this device.', 'success');
            renderStatus();
        };

        const subscribeBrowser = async () => {
            if (!config.publicKey) {
                throw new Error('Web push public key is missing.');
            }

            const registration = await navigator.serviceWorker.register(config.serviceWorkerPath);
            let subscription = await registration.pushManager.getSubscription();

            if (!subscription) {
                subscription = await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(config.publicKey),
                });
            }

            const identity = getStoredDeviceIdentity();
            const response = await apiRequest(@json(route('jobs.alerts.web.subscribe')), {
                method: 'POST',
                body: JSON.stringify({
                    public_id: identity.public_id || null,
                    device_secret: identity.device_secret || null,
                    installation_uuid: state.installationUuid,
                    permission_status: Notification.permission,
                    subscription: subscription.toJSON(),
                    ...collectEnvironment(),
                }),
            });

            state.device = response.data.device;
            persistIdentity(response.data.device);
            renderStatus();
            return response;
        };

        const enableBrowserAlerts = async () => {
            if (!supportsPush()) {
                await registerAnonymousDevice('unsupported');
                setMessage('This browser does not support push notifications. Preferences can still be stored for later support.', 'error');
                renderStatus();
                return;
            }

            const permission = await Notification.requestPermission();
            if (permission !== 'granted') {
                await registerAnonymousDevice(permission);
                setMessage(permission === 'denied'
                    ? 'Browser notification permission was denied. You can still save preferences and enable permission later.'
                    : 'Notification permission was not granted yet.', permission === 'denied' ? 'error' : 'info');
                renderStatus();
                return;
            }

            await subscribeBrowser();
            setMessage('Browser alerts are active on this device.', 'success');
            await savePreferences();
        };

        const mutateDeviceState = async (url, method, successMessage) => {
            const identity = getStoredDeviceIdentity();
            const response = await apiRequest(url, {
                method,
                body: JSON.stringify(identity),
            });

            if (method === 'DELETE') {
                clearIdentity();
                state.preferencesLoaded = false;
            } else {
                state.device = {
                    ...(response.data?.device || state.device || {}),
                    device_secret: identity.device_secret,
                };
            }

            setMessage(successMessage, 'success');
            renderStatus();
        };

        els.enable.addEventListener('click', async () => {
            try {
                setMessage('Preparing browser permission request...');
                await enableBrowserAlerts();
            } catch (error) {
                setMessage(error.message || 'Unable to enable browser alerts.', 'error');
            }
        });

        els.save.addEventListener('click', async () => {
            try {
                setMessage('Saving device preferences...');
                await savePreferences();
            } catch (error) {
                setMessage(error.message || 'Unable to save preferences.', 'error');
            }
        });

        els.pause.addEventListener('click', async () => {
            try {
                await mutateDeviceState(@json(route('jobs.alerts.pause')), 'POST', 'Job alerts paused on this device.');
            } catch (error) {
                setMessage(error.message || 'Unable to pause alerts.', 'error');
            }
        });

        els.resume.addEventListener('click', async () => {
            try {
                await mutateDeviceState(@json(route('jobs.alerts.resume')), 'POST', 'Job alerts resumed on this device.');
            } catch (error) {
                setMessage(error.message || 'Unable to resume alerts.', 'error');
            }
        });

        els.remove.addEventListener('click', async () => {
            if (!window.confirm('Remove this browser from jobs alerts?')) {
                return;
            }

            try {
                const registration = await navigator.serviceWorker.getRegistration(config.serviceWorkerPath).catch(() => null);
                const subscription = await registration?.pushManager?.getSubscription?.();
                await subscription?.unsubscribe?.().catch(() => {});

                await mutateDeviceState(@json(route('jobs.alerts.device.destroy')), 'DELETE', 'This device has been removed from jobs alerts.');
                document.querySelectorAll('[data-pref-group], #pref-all-jobs').forEach((input) => {
                    input.checked = false;
                });
                applyPrefill();
            } catch (error) {
                setMessage(error.message || 'Unable to remove this device.', 'error');
            }
        });

        state.installationUuid = getInstallationUuid();
        renderStatus();
        applyPrefill();
        loadPreferences().catch((error) => {
            setMessage(error.message || 'Unable to load device preferences.', 'error');
        });
    })();
</script>
</body>
</html>
