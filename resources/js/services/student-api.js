import axios from 'axios';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const apiBase = document
    .querySelector('meta[name="student-api-base"]')
    ?.getAttribute('content')
    ?.replace(/\/$/, '') || '/student-api';
const viniApiBase = '/api/vini';

let bootstrapRequest = null;
let bootstrapCache = null;
let viniEcho = null;
let viniEchoSignature = null;
let authConflictInterceptorBound = false;

function bindStudentAuthConflictInterceptor() {
    if (authConflictInterceptorBound) {
        return;
    }

    axios.interceptors.response.use(
        (response) => response,
        (error) => {
            if (typeof window !== 'undefined' && error?.response?.status === 401) {
                const redirectUrl = String(error?.response?.data?.redirect || '/login');
                window.location.assign(redirectUrl);
            }

            return Promise.reject(error);
        }
    );

    authConflictInterceptorBound = true;
}

bindStudentAuthConflictInterceptor();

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

export function generateViniSessionId() {
    if (window.crypto?.randomUUID) {
        return window.crypto.randomUUID();
    }

    return `vini-${Date.now()}-${Math.random().toString(16).slice(2, 10)}`;
}

export async function loadBootstrap(options = {}) {
    const { force = false } = options;

    if (!force && bootstrapCache) {
        return bootstrapCache;
    }

    if (!force && bootstrapRequest) {
        return bootstrapRequest;
    }

    bootstrapRequest = axios.get(`${apiBase}/bootstrap`, {
        headers: {
            'X-Client-Platform': 'web',
        },
    })
        .then(({ data }) => {
            bootstrapCache = data;
            return data;
        })
        .finally(() => {
            bootstrapRequest = null;
        });

    return bootstrapRequest;
}

export function clearBootstrapCache() {
    bootstrapCache = null;
}

export async function loadNotifications() {
    const { data } = await axios.get(`${apiBase}/notifications`);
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
    const { data } = await axios.post(`${apiBase}/practice-sessions`, payload);
    return data;
}

export async function answerPractice(sessionId, payload) {
    const { data } = await axios.post(`${apiBase}/practice-sessions/${sessionId}/answer`, payload);
    return data;
}

export async function completePractice(sessionId) {
    const { data } = await axios.post(`${apiBase}/practice-sessions/${sessionId}/complete`);
    return data;
}

export async function startMock(mockId) {
    const { data } = await axios.post(`${apiBase}/mock-tests/${mockId}/start`);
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

export async function answerMock(mockAttemptId, payload) {
    const { data } = await axios.post(`${apiBase}/mock-attempts/${mockAttemptId}/answer`, payload);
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

export async function loadDoubts(params = {}) {
    const { data } = await axios.get(`${apiBase}/doubts`, { params });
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

export async function loadDoubtThread(doubtId, params = {}) {
    const { data } = await axios.get(`${apiBase}/doubt/${doubtId}`, { params });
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
