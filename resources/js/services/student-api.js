import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { createHttpClient, createUuid } from './http-client';

const apiBase = document
    .querySelector('meta[name="student-api-base"]')
    ?.getAttribute('content')
    ?.replace(/\/$/, '') || '/student-api';
const viniApiBase = '/api/vini';
const BOOTSTRAP_CACHE_STORAGE_KEY = 'vertexexam.student.bootstrap-shell.v2';
const BOOTSTRAP_CACHE_TTL_MS = 5 * 60 * 1000;
const BOOTSTRAP_SENSITIVE_KEY_PATTERN = /(?:^|_)(email|phone|otp|password|secret|authorization|payment|cashfree|token|session_uuid)(?:$|_)/i;

let bootstrapRequest = null;
let bootstrapCache = null;
let viniEcho = null;
let viniEchoSignature = null;
const axios = createHttpClient({
    onUnauthorized(error) {
        if (typeof window !== 'undefined' && error?.response?.status === 401) {
            const redirectUrl = String(error?.response?.data?.redirect || '/login');
            window.location.assign(redirectUrl);
        }
    },
});

function isPrivateOrLocalHost(host = '') {
    const normalized = String(host || '').trim().toLowerCase();

    if (!normalized) {
        return false;
    }

    return normalized === 'localhost'
        || normalized === '127.0.0.1'
        || normalized === '0.0.0.0'
        || normalized.startsWith('10.')
        || normalized.startsWith('192.168.')
        || /^172\.(1[6-9]|2\d|3[0-1])\./.test(normalized);
}

function normalizeViniRealtimeConfig(config = {}) {
    if (!config?.enabled || !config?.key || !config?.host) {
        return null;
    }

    const broadcaster = String(config.broadcaster || 'pusher');
    const cluster = config.cluster
        ? String(config.cluster)
        : broadcaster === 'pusher'
            ? 'mt1'
            : undefined;

    const browserHost = typeof window !== 'undefined' ? String(window.location.hostname || '').trim() : '';
    const browserProtocol = typeof window !== 'undefined' ? String(window.location.protocol || '').trim().replace(':', '') : '';
    const browserPort = typeof window !== 'undefined'
        ? Number(window.location.port || (window.location.protocol === 'https:' ? 443 : 80))
        : null;
    const configuredHost = String(config.host || '').trim();
    const configuredScheme = String(config.scheme || (Boolean(config.force_tls) ? 'https' : 'http')).trim().toLowerCase() || 'https';
    const configuredWsPort = Number(config.ws_port || config.wss_port || 6001);
    const configuredWssPort = Number(config.wss_port || config.ws_port || 6001);
    const isPrivateRealtimeTarget = isPrivateOrLocalHost(configuredHost);

    if (
        isPrivateRealtimeTarget
        && browserPort !== null
        && configuredWsPort !== browserPort
        && configuredWssPort !== browserPort
    ) {
        return null;
    }

    const shouldPreferBrowserHost = browserHost
        && configuredHost
        && browserHost !== configuredHost
        && isPrivateRealtimeTarget;
    const resolvedHost = shouldPreferBrowserHost ? browserHost : configuredHost;
    const resolvedScheme = browserProtocol === 'https'
        ? 'https'
        : configuredScheme;
    const resolvedForceTls = resolvedScheme === 'https';
    const defaultPort = resolvedScheme === 'https' ? 443 : 80;
    const resolvedWsPort = shouldPreferBrowserHost && resolvedScheme === 'https'
        ? defaultPort
        : configuredWsPort;
    const resolvedWssPort = shouldPreferBrowserHost && resolvedScheme === 'https'
        ? defaultPort
        : configuredWssPort;

    return {
        key: String(config.key),
        host: resolvedHost,
        wsPort: resolvedWsPort,
        wssPort: resolvedWssPort,
        cluster,
        forceTLS: resolvedForceTls,
        authEndpoint: String(config.auth_endpoint || '/broadcasting/auth'),
        broadcaster,
        scheme: resolvedScheme,
    };
}

function ensureViniEcho(config) {
    const normalized = normalizeViniRealtimeConfig(config);
    if (!normalized) {
        return null;
    }

    const signature = JSON.stringify(normalized);

    if (viniEcho && viniEchoSignature === signature) {
        return viniEcho;
    }

    if (viniEcho) {
        viniEcho.disconnect();
    }

    window.Pusher = Pusher;

    viniEcho = new Echo({
        broadcaster: normalized.broadcaster,
        key: normalized.key,
        cluster: normalized.cluster,
        wsHost: normalized.host,
        wsPort: normalized.wsPort,
        wssPort: normalized.wssPort,
        forceTLS: normalized.forceTLS,
        enabledTransports: ['ws', 'wss'],
        authEndpoint: normalized.authEndpoint,
        auth: {
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute('content') || '',
            },
        },
    });

    viniEchoSignature = signature;

    return viniEcho;
}

function sleep(ms) {
    return new Promise((resolve) => window.setTimeout(resolve, ms));
}

function canUseSessionStorage() {
    try {
        return typeof window !== 'undefined' && Boolean(window.sessionStorage);
    } catch {
        return false;
    }
}

function sanitizeBootstrapCacheValue(value, key = '') {
    if (BOOTSTRAP_SENSITIVE_KEY_PATTERN.test(String(key || '').trim())) {
        return undefined;
    }

    if (Array.isArray(value)) {
        return value
            .map((item) => sanitizeBootstrapCacheValue(item))
            .filter((item) => item !== undefined);
    }

    if (value && typeof value === 'object') {
        return Object.entries(value).reduce((result, [childKey, childValue]) => {
            const sanitizedValue = sanitizeBootstrapCacheValue(childValue, childKey);

            if (sanitizedValue !== undefined) {
                result[childKey] = sanitizedValue;
            }

            return result;
        }, {});
    }

    return value;
}

function buildBootstrapShellSnapshot(payload = {}) {
    return sanitizeBootstrapCacheValue({
        auth: payload.auth || {},
        campaigns: payload.campaigns || [],
        catalog: payload.catalog || {},
        feature_flags: payload.feature_flags || {},
        milestones: payload.milestones || [],
        mock_attempt_history: Array.isArray(payload.mock_attempt_history)
            ? payload.mock_attempt_history.slice(0, 8)
            : [],
        notifications: [],
        notifications_meta: {
            unread_count: Number(payload.notifications_meta?.unread_count || 0),
        },
        ongoing_session: payload.ongoing_session || null,
        overview: payload.overview || {},
        plan_rule: payload.plan_rule || {},
        platform: {
            branding: payload.platform?.branding || null,
            vini: payload.platform?.vini || null,
        },
        pricing: payload.pricing || [],
        readiness: payload.readiness || {},
        recommendation: payload.recommendation || {},
        referral: payload.referral || {},
        revision_queue: payload.revision_queue || {},
        subjects: payload.subjects || [],
        ui: payload.ui || {},
        upgrade: payload.upgrade || {},
        user: payload.user || {},
        wallet: payload.wallet || {},
    });
}

function readBootstrapCacheSnapshot() {
    if (!canUseSessionStorage()) {
        return null;
    }

    try {
        const rawValue = window.sessionStorage.getItem(BOOTSTRAP_CACHE_STORAGE_KEY);

        if (!rawValue) {
            return null;
        }

        const parsedValue = JSON.parse(rawValue);
        if (!parsedValue?.data || typeof parsedValue.data !== 'object') {
            return null;
        }

        const storedAt = Number(parsedValue.storedAt || 0);
        const expiresAt = Number(parsedValue.expiresAt || 0);
        const now = Date.now();

        return {
            data: parsedValue.data,
            storedAt,
            expiresAt,
            isExpired: expiresAt > 0 ? expiresAt <= now : (storedAt + BOOTSTRAP_CACHE_TTL_MS) <= now,
        };
    } catch {
        return null;
    }
}

function persistBootstrapCacheSnapshot(payload = {}) {
    if (!canUseSessionStorage()) {
        return;
    }

    try {
        const storedAt = Date.now();
        const snapshot = {
            storedAt,
            expiresAt: storedAt + BOOTSTRAP_CACHE_TTL_MS,
            data: buildBootstrapShellSnapshot(payload),
        };

        window.sessionStorage.setItem(BOOTSTRAP_CACHE_STORAGE_KEY, JSON.stringify(snapshot));
    } catch {
        // Ignore storage quota and browser privacy mode errors.
    }
}

export function generateViniSessionId() {
    if (window.crypto?.randomUUID) {
        return window.crypto.randomUUID();
    }

    return `vini-${Date.now()}-${Math.random().toString(16).slice(2, 10)}`;
}

function normalizeShellUser(shell = {}, catalog = {}) {
    const selectedExam = shell?.selected_exam;

    return {
        ...shell,
        selected_exam_id: shell?.selected_exam_id || catalog?.exam_id || selectedExam?.id || null,
        selected_exam: typeof selectedExam === 'object' && selectedExam !== null
            ? (selectedExam.name || '')
            : (selectedExam || ''),
    };
}

function mergeBootstrapBundle(shell = {}, home = {}, catalog = {}, mockCenter = {}, pricing = {}) {
    const normalizedUser = normalizeShellUser(shell.user || {}, catalog);
    const revisionItems = Array.isArray(home?.revision_summary?.items) ? home.revision_summary.items : [];
    const mockCenterUi = mockCenter?.mock_center || {};
    const activeAttempt = home?.active_mock_attempt || mockCenter?.active_attempt || null;

    return {
        user: normalizedUser,
        auth: shell.auth || {},
        plan_rule: home.plan_rule || shell.plan_rule || {},
        catalog: {
            ...(shell.catalog || {}),
            ...(catalog || {}),
        },
        today_target: home.today_target || {},
        overview: home.overview || {},
        readiness: home.readiness || {},
        coach: home.coach || {},
        recommendation: home.recommendation || {},
        subjects: Array.isArray(home.subjects) ? home.subjects : [],
        trends: home.trends || {},
        revision_queue: revisionItems,
        revision_summary: home.revision_summary || {},
        ongoing_session: home.ongoing_session || null,
        latest_mock_attempt: activeAttempt,
        mock_attempt_history: Array.isArray(home.mock_attempt_history)
            ? home.mock_attempt_history
            : (Array.isArray(mockCenterUi.previous_attempts) ? mockCenterUi.previous_attempts : []),
        notifications: [],
        notifications_meta: shell.notifications_meta || { unread_count: 0 },
        campaigns: Array.isArray(home.campaigns) ? home.campaigns : [],
        pricing: Array.isArray(pricing?.plans) ? pricing.plans : [],
        wallet: home.wallet || {},
        upgrade: shell.upgrade || {},
        referral: home.referral || {},
        milestones: Array.isArray(home.milestones) ? home.milestones : [],
        feature_flags: shell.feature_flags || {},
        platform: {
            ...(shell.platform || {}),
            ...(home.platform || {}),
        },
        ui: {
            ...(home.ui || {}),
            mock_center: mockCenterUi,
        },
    };
}

function buildBootstrapSectionLoaders(signal) {
    const headers = {
        'X-Client-Platform': 'web',
    };

    return {
        shell: () => axios.get(`${apiBase}/v2/bootstrap-shell`, { headers, signal }).then(({ data }) => data || {}),
        home: () => axios.get(`${apiBase}/v2/home-summary`, { headers, signal }).then(({ data }) => data || {}),
        catalog: () => axios.get(`${apiBase}/v2/catalog`, { headers, signal }).then(({ data }) => data || {}),
        mockCenter: () => axios.get(`${apiBase}/v2/mock-center`, { headers, signal }).then(({ data }) => data || {}),
        pricing: () => axios.get(`${apiBase}/v2/pricing`, { headers, signal }).then(({ data }) => data || {}),
    };
}

async function loadBootstrapBundleV2({ signal, onPartial } = {}) {
    const loaders = buildBootstrapSectionLoaders(signal);
    const sections = {
        shell: await loaders.shell(),
        home: {},
        catalog: {},
        mockCenter: {},
        pricing: {},
    };
    let merged = mergeBootstrapBundle(
        sections.shell,
        sections.home,
        sections.catalog,
        sections.mockCenter,
        sections.pricing,
    );

    onPartial?.(merged, { section: 'shell', failedSections: [] });
    persistBootstrapCacheSnapshot(merged);

    const failedSections = [];
    const sectionEntries = [
        ['home', loaders.home],
        ['catalog', loaders.catalog],
        ['mockCenter', loaders.mockCenter],
        ['pricing', loaders.pricing],
    ];

    await Promise.all(sectionEntries.map(async ([sectionName, loadSection]) => {
        try {
            sections[sectionName] = await loadSection();
            merged = mergeBootstrapBundle(
                sections.shell,
                sections.home,
                sections.catalog,
                sections.mockCenter,
                sections.pricing,
            );
            onPartial?.(merged, {
                section: sectionName,
                failedSections: [...failedSections],
            });
            persistBootstrapCacheSnapshot(merged);
        } catch {
            failedSections.push(sectionName);
        }
    }));

    return merged;
}

export async function loadBootstrap(options = {}) {
    const {
        force = false,
        signal,
        allowStaleOnError = false,
        onPartial,
    } = options;

    if (!force && bootstrapCache) {
        return bootstrapCache;
    }

    const cachedSnapshot = !force
        ? getCachedBootstrapSnapshot({ includeExpired: false })
        : null;

    if (!force && cachedSnapshot?.data) {
        bootstrapCache = cachedSnapshot.data;
        return bootstrapCache;
    }

    if (!force && bootstrapRequest) {
        return bootstrapRequest;
    }

    bootstrapRequest = loadBootstrapBundleV2({
        signal,
        onPartial: (data, metadata) => {
            bootstrapCache = data;
            onPartial?.(data, metadata);
        },
    })
        .then((data) => {
            bootstrapCache = data;
            persistBootstrapCacheSnapshot(data);
            return data;
        })
        .catch((error) => {
            if (!signal?.aborted && allowStaleOnError) {
                const staleSnapshot = getCachedBootstrapSnapshot({ includeExpired: true });

                if (staleSnapshot?.data) {
                    bootstrapCache = staleSnapshot.data;
                    return staleSnapshot.data;
                }
            }

            throw error;
        })
        .finally(() => {
            bootstrapRequest = null;
        });

    return bootstrapRequest;
}

export function getCachedBootstrapSnapshot({ includeExpired = true } = {}) {
    if (bootstrapCache) {
        return {
            data: bootstrapCache,
            storedAt: Date.now(),
            expiresAt: Date.now() + BOOTSTRAP_CACHE_TTL_MS,
            isExpired: false,
        };
    }

    const snapshot = readBootstrapCacheSnapshot();

    if (!snapshot || (snapshot.isExpired && !includeExpired)) {
        return null;
    }

    return snapshot;
}

export function clearBootstrapCache() {
    bootstrapCache = null;

    if (!canUseSessionStorage()) {
        return;
    }

    try {
        window.sessionStorage.removeItem(BOOTSTRAP_CACHE_STORAGE_KEY);
    } catch {
        // Ignore storage cleanup failures.
    }
}

export async function loadNotifications(options = {}) {
    const { signal, cursor, limit } = options;
    const params = {};

    if (cursor) {
        params.cursor = cursor;
    }

    if (limit) {
        params.limit = limit;
    }

    const { data } = await axios.get(`${apiBase}/notifications`, {
        params,
        signal,
    });
    return data;
}

export async function markAllNotificationsRead() {
    const { data } = await axios.post(`${apiBase}/notifications/read-all`);
    return data;
}

export async function markNotificationRead(notificationId) {
    const { data } = await axios.post(`${apiBase}/notifications/${notificationId}/read`);
    return data;
}

export async function deleteNotification(notificationId) {
    const { data } = await axios.delete(`${apiBase}/notifications/${notificationId}`);
    return data;
}

export async function clearNotifications() {
    const { data } = await axios.delete(`${apiBase}/notifications`);
    return data;
}

export async function updateProfile(payload, options = {}) {
    const { onUploadProgress } = options;

    if (payload instanceof FormData) {
        if (! payload.has('_method')) {
            payload.append('_method', 'PUT');
        }

        const { data } = await axios.post(`${apiBase}/profile`, payload, {
            onUploadProgress,
        });
        return data;
    }

    const { data } = await axios.put(`${apiBase}/profile`, payload);
    return data;
}

export async function verifyProfileUpdate(payload) {
    const { data } = await axios.post(`${apiBase}/profile/verify`, payload);
    return data;
}

export async function resendProfileUpdateOtp(payload) {
    const { data } = await axios.post(`${apiBase}/profile/resend`, payload);
    return data;
}

export async function updateStudentPassword(payload) {
    const { data } = await axios.put(`${apiBase}/password`, payload);
    return data;
}

export async function requestAccountDeletion(payload) {
    const { data } = await axios.delete(`${apiBase}/profile`, {
        data: payload,
    });
    return data;
}

export async function withdrawAccountDeletionRequest() {
    const { data } = await axios.post(`${apiBase}/profile/delete-request/withdraw`);
    return data;
}

export async function logoutStudent() {
    const { data } = await axios.post('/logout');
    return data;
}

export async function startPractice(payload) {
    const sourcePayload = payload && typeof payload === 'object' ? payload : {};

    if (!sourcePayload.client_request_id) {
        sourcePayload.client_request_id = createUuid();
    }

    const resolvedPayload = {
        ...sourcePayload,
        client_request_id: String(sourcePayload.client_request_id).trim(),
    };
    const { data } = await axios.post(`${apiBase}/practice-sessions`, resolvedPayload);
    return data;
}

export async function loadPracticeSession(sessionId) {
    const { data } = await axios.get(`${apiBase}/practice-sessions/${sessionId}`);
    return data;
}

export async function answerPractice(sessionId, payload) {
    const { data } = await axios.post(`${apiBase}/v2/practice-sessions/${sessionId}/answer`, payload);
    return data;
}

export async function completePractice(sessionId) {
    const { data } = await axios.post(`${apiBase}/practice-sessions/${sessionId}/complete`);
    return data;
}

export async function startMock(mockId, payload = {}) {
    const sourcePayload = payload && typeof payload === 'object' ? payload : {};

    if (!sourcePayload.client_request_id) {
        sourcePayload.client_request_id = createUuid();
    }

    const resolvedPayload = {
        ...sourcePayload,
        client_request_id: String(sourcePayload.client_request_id).trim(),
    };
    const { data } = await axios.post(`${apiBase}/mock-tests/${mockId}/start`, resolvedPayload);
    return data;
}

export async function generateAiMock(payload = {}) {
    const { data } = await axios.post(`${apiBase}/ai-mocks/generate`, payload);
    return data;
}

export async function loadMockAttempt(mockAttemptId) {
    const { data } = await axios.get(`${apiBase}/mock-attempts/${mockAttemptId}`);
    return data;
}

export async function loadMockCenter(options = {}) {
    const { signal, historyCursor, historyLimit } = options;
    const params = {};

    if (historyCursor) {
        params.history_cursor = historyCursor;
    }

    if (historyLimit) {
        params.history_limit = historyLimit;
    }

    const { data } = await axios.get(`${apiBase}/v2/mock-center`, {
        params,
        signal,
    });
    return data;
}

export async function answerMock(mockAttemptId, payload) {
    const { data } = await axios.post(`${apiBase}/v2/mock-attempts/${mockAttemptId}/answer`, payload);
    return data;
}

export async function pauseMock(mockAttemptId) {
    const { data } = await axios.post(`${apiBase}/mock-attempts/${mockAttemptId}/pause`);
    return data;
}

export async function resumeMock(mockAttemptId) {
    const { data } = await axios.post(`${apiBase}/mock-attempts/${mockAttemptId}/resume`);
    return data;
}

export async function registerMockViolation(mockAttemptId) {
    const { data } = await axios.post(`${apiBase}/mock-attempts/${mockAttemptId}/violation`);
    return data;
}

export async function submitMock(mockAttemptId, payload = {}) {
    const { data } = await axios.post(`${apiBase}/mock-attempts/${mockAttemptId}/submit`, payload);
    return data;
}

export async function reportMockQuestion(mockAttemptId, payload) {
    const { data } = await axios.post(`${apiBase}/mock-attempts/${mockAttemptId}/report-question`, payload);
    return data;
}

export async function loadDoubts(params = {}, options = {}) {
    const signal = options.signal ?? params.signal ?? null;
    const requestParams = { ...params };

    delete requestParams.signal;

    const { data } = await axios.get(`${apiBase}/doubts`, {
        params: requestParams,
        signal,
    });
    return data;
}

export async function createDoubt(payload) {
    const { data } = await axios.post(`${apiBase}/doubt`, payload, {
        headers: { 'Content-Type': 'multipart/form-data' },
    });
    return data;
}

export async function updateDoubt(doubtId, payload) {
    if (payload instanceof FormData) {
        if (!payload.has('_method')) {
            payload.append('_method', 'PUT');
        }

        const { data } = await axios.post(`${apiBase}/doubt/${doubtId}`, payload, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        return data;
    }

    const { data } = await axios.put(`${apiBase}/doubt/${doubtId}`, payload);
    return data;
}

export async function deleteDoubt(doubtId) {
    const { data } = await axios.delete(`${apiBase}/doubt/${doubtId}`);
    return data;
}

export async function loadDoubtThread(doubtId, params = {}, options = {}) {
    const signal = options.signal ?? params.signal ?? null;
    const requestParams = { ...params };

    delete requestParams.signal;

    const { data } = await axios.get(`${apiBase}/doubt/${doubtId}`, {
        params: requestParams,
        signal,
    });
    return data;
}

export async function createReply(payload) {
    const { data } = await axios.post(`${apiBase}/reply`, payload, {
        headers: { 'Content-Type': 'multipart/form-data' },
    });
    return data;
}

export async function updateReply(replyId, payload) {
    if (payload instanceof FormData) {
        if (!payload.has('_method')) {
            payload.append('_method', 'PUT');
        }

        const { data } = await axios.post(`${apiBase}/reply/${replyId}`, payload, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        return data;
    }

    const { data } = await axios.put(`${apiBase}/reply/${replyId}`, payload);
    return data;
}

export async function deleteReply(replyId) {
    const { data } = await axios.delete(`${apiBase}/reply/${replyId}`);
    return data;
}

export async function toggleCommunityUpvote(payload) {
    const { data } = await axios.post(`${apiBase}/upvote`, payload);
    return data;
}

export async function toggleCommunityDownvote(payload) {
    const { data } = await axios.post(`${apiBase}/downvote`, payload);
    return data;
}

export async function toggleSolved(doubtId) {
    const { data } = await axios.post(`${apiBase}/mark-solved`, { doubt_id: doubtId });
    return data;
}

export async function reportCommunityContent(payload) {
    const { data } = await axios.post(`${apiBase}/report`, payload);
    return data;
}

export async function loadViniSync(sessionId) {
    const { data } = await axios.get(`${viniApiBase}/chat/sync`, {
        params: { session_id: sessionId },
    });

    return Array.isArray(data?.responses) ? data.responses : [];
}

export async function loadViniChatStatus(jobId) {
    const { data } = await axios.get(`${viniApiBase}/chat/status/${jobId}`);
    return data;
}

export function subscribeToViniResponses({ realtimeConfig, userId, sessionId, onResponse }) {
    const echo = ensureViniEcho(realtimeConfig);
    const normalizedUserId = String(userId || '').trim();
    const normalizedSessionId = String(sessionId || '').trim();

    if (!echo || !normalizedUserId || !normalizedSessionId || typeof onResponse !== 'function') {
        return () => {};
    }

    const channelName = `vini.chat.${normalizedUserId}.${normalizedSessionId}`;
    const handler = (payload = {}) => {
        const data = payload?.data || {};

        onResponse({
            ...data,
            request_id: payload?.request_id || data?.request_id || null,
            session_id: payload?.session_id || data?.session_id || normalizedSessionId,
        });
    };

    echo.private(channelName).listen('.vini_response', handler);

    return () => {
        echo.leaveChannel(`private-${channelName}`);
    };
}

export function subscribeToUserNotifications({ realtimeConfig, userId, onNotification }) {
    const echo = ensureViniEcho(realtimeConfig);
    const normalizedUserId = String(userId || '').trim();

    if (!echo || !normalizedUserId || typeof onNotification !== 'function') {
        return () => {};
    }

    const channelName = `App.Models.User.${normalizedUserId}`;
    const channel = echo.private(channelName);
    const handler = (payload = {}) => {
        const notification = payload?.notification || null;
        if (notification) {
            onNotification(notification);
        }
    };

    channel.listen('.notification.created', handler);

    return () => {
        channel.stopListening('.notification.created');
    };
}

export function subscribeToStudentSessionUpdates({ realtimeConfig, userId, onSessionUpdate }) {
    const echo = ensureViniEcho(realtimeConfig);
    const normalizedUserId = String(userId || '').trim();

    if (!echo || !normalizedUserId || typeof onSessionUpdate !== 'function') {
        return () => {};
    }

    const channelName = `App.Models.User.${normalizedUserId}`;
    const channel = echo.private(channelName);
    const handler = (payload = {}) => {
        onSessionUpdate(payload);
    };

    channel.listen('.student.session.updated', handler);

    return () => {
        channel.stopListening('.student.session.updated');
    };
}

export async function sendAiMessage(payload, options = {}) {
    const {
        pollIntervalMs = 1000,
        timeoutMs = 30000,
        waitForRealtimeResponse = null,
    } = options;

    const requestPayload = {
        message: payload?.message || '',
        session_id: payload?.session_id,
        delivery: payload?.delivery || 'auto',
    };

    const { data, status } = await axios.post(`${viniApiBase}/chat`, requestPayload);

    if (status !== 202 && !data?.job_id) {
        return data;
    }

    if (typeof waitForRealtimeResponse === 'function') {
        try {
            return await waitForRealtimeResponse({
                requestId: data.request_id,
                sessionId: data.session_id,
                timeoutMs,
            });
        } catch {
            // Fall back to polling if the realtime channel is unavailable or slow.
        }
    }

    const startedAt = Date.now();

    while ((Date.now() - startedAt) < timeoutMs) {
        await sleep(pollIntervalMs);
        const job = await loadViniChatStatus(data.job_id);

        if (job?.status === 'completed') {
            return job.data || {};
        }

        if (job?.status === 'failed') {
            throw new Error(job?.error || 'Vini is unavailable right now. Please try again.');
        }
    }

    throw new Error('Vini response is taking longer than expected. Please try again.');
}
