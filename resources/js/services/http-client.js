import axios from 'axios';

const DEFAULT_TIMEOUT_MS = 15000;
const GET_RETRY_DELAYS_MS = [220, 600];

function getCsrfToken() {
    return document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute('content') || '';
}

function createRequestId(prefix = 'web') {
    if (window.crypto?.randomUUID) {
        return `${prefix}-${window.crypto.randomUUID()}`;
    }

    return `${prefix}-${Date.now()}-${Math.random().toString(16).slice(2, 10)}`;
}

export function createUuid() {
    if (window.crypto?.randomUUID) {
        return window.crypto.randomUUID();
    }

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (character) => {
        const random = Math.floor(Math.random() * 16);
        const value = character === 'x' ? random : ((random & 0x3) | 0x8);

        return value.toString(16);
    });
}

function sleep(ms) {
    return new Promise((resolve) => window.setTimeout(resolve, ms));
}

function normalizeMethod(method = 'get') {
    return String(method || 'get').trim().toUpperCase();
}

function shouldRetryRequest(error, method, attempt, maxAttempts) {
    if (attempt >= maxAttempts) {
        return false;
    }

    if (! ['GET', 'HEAD'].includes(normalizeMethod(method))) {
        return false;
    }

    if (error?.code === 'ERR_CANCELED') {
        return false;
    }

    const status = Number(error?.response?.status || 0);

    return ! status || status === 429 || status >= 500;
}

function createDedupeKey(config = {}) {
    const method = normalizeMethod(config.method);
    const baseURL = String(config.baseURL || '').replace(/\/$/, '');
    const url = String(config.url || '').trim();
    const params = JSON.stringify(config.params || {});

    return `${method}|${baseURL}${url}|${params}`;
}

function mapHttpError(error) {
    const payload = error?.response?.data || {};
    const firstValidationMessage = Object.values(payload?.errors || {})
        ?.flat?.()
        ?.find?.((message) => `${message || ''}`.trim().length > 0);
    const status = Number(error?.response?.status || 0);
    const requestId = String(error?.response?.headers?.['x-request-id'] || error?.config?.headers?.['X-Request-ID'] || '').trim();
    const message = String(
        payload?.message
        || firstValidationMessage
        || (status >= 500
            ? 'Temporary server problem hai. Thodi der baad try karein.'
            : 'Request failed.')
    ).trim();
    const mapped = new Error(message || 'Request failed.');

    mapped.status = status;
    mapped.code = error?.code || '';
    mapped.requestId = requestId;
    mapped.response = {
        status,
        data: payload,
        headers: error?.response?.headers || {},
    };
    mapped.config = error?.config || {};

    return mapped;
}

export const __httpClientInternals = {
    createDedupeKey,
    createRequestId,
    createUuid,
    mapHttpError,
    normalizeMethod,
    shouldRetryRequest,
};

export function createHttpClient({
    baseURL = '',
    timeoutMs = DEFAULT_TIMEOUT_MS,
    onUnauthorized = null,
} = {}) {
    const instance = axios.create({
        baseURL,
        timeout: timeoutMs,
        withCredentials: true,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-Vertex-API-Version': '2',
            'X-Client-Platform': 'web',
        },
    });
    const inflightGetRequests = new Map();

    instance.interceptors.request.use((config) => {
        const nextConfig = {
            ...config,
            headers: {
                ...(config.headers || {}),
            },
        };
        const csrfToken = getCsrfToken();

        if (csrfToken && ! nextConfig.headers['X-CSRF-TOKEN']) {
            nextConfig.headers['X-CSRF-TOKEN'] = csrfToken;
        }

        if (! nextConfig.headers['X-Request-ID']) {
            nextConfig.headers['X-Request-ID'] = createRequestId('student');
        }

        return nextConfig;
    });

    instance.interceptors.response.use(
        (response) => response,
        (error) => {
            if (typeof onUnauthorized === 'function' && error?.response?.status === 401) {
                onUnauthorized(error);
            }

            return Promise.reject(error);
        }
    );

    async function request(config = {}) {
        const method = normalizeMethod(config.method || 'GET');
        const requestConfig = {
            ...config,
            method,
        };
        const dedupeKey = (method === 'GET' || method === 'HEAD') && config.dedupe !== false
            ? createDedupeKey({ ...requestConfig, baseURL: instance.defaults.baseURL })
            : '';

        if (dedupeKey && inflightGetRequests.has(dedupeKey)) {
            return inflightGetRequests.get(dedupeKey);
        }

        const runner = (async () => {
            for (let attempt = 0; attempt <= GET_RETRY_DELAYS_MS.length; attempt += 1) {
                try {
                    return await instance.request(requestConfig);
                } catch (error) {
                    if (! shouldRetryRequest(error, method, attempt, GET_RETRY_DELAYS_MS.length)) {
                        throw mapHttpError(error);
                    }

                    const delayMs = GET_RETRY_DELAYS_MS[attempt] + Math.floor(Math.random() * 120);
                    await sleep(delayMs);
                }
            }

            throw new Error('Request failed.');
        })()
            .finally(() => {
                if (dedupeKey) {
                    inflightGetRequests.delete(dedupeKey);
                }
            });

        if (dedupeKey) {
            inflightGetRequests.set(dedupeKey, runner);
        }

        return runner;
    }

    return {
        request,
        get(url, config = {}) {
            return request({ ...config, method: 'GET', url });
        },
        post(url, data, config = {}) {
            return request({ ...config, method: 'POST', url, data });
        },
        put(url, data, config = {}) {
            return request({ ...config, method: 'PUT', url, data });
        },
        delete(url, config = {}) {
            return request({ ...config, method: 'DELETE', url });
        },
    };
}
