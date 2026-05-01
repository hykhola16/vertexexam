import axios from 'axios';

const apiBase = document
    .querySelector('meta[name="student-api-base"]')
    ?.getAttribute('content')
    ?.replace(/\/$/, '') || '/student-api';

let bootstrapRequest = null;
let bootstrapCache = null;

export async function loadBootstrap(options = {}) {
    const { force = false } = options;

    if (!force && bootstrapCache) {
        return bootstrapCache;
    }

    if (!force && bootstrapRequest) {
        return bootstrapRequest;
    }

    bootstrapRequest = axios.get(`${apiBase}/bootstrap`)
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

export async function updateStudentPassword(payload) {
    const { data } = await axios.put(`${apiBase}/password`, payload);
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

export async function submitMock(mockAttemptId) {
    const { data } = await axios.post(`${apiBase}/mock-attempts/${mockAttemptId}/submit`);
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

export async function sendAiMessage(payload) {
    const { data } = await axios.post(`${apiBase}/v1/ai/chat`, payload);
    return data;
}
