import test from 'node:test';
import assert from 'node:assert/strict';
import axios from 'axios';

import { __httpClientInternals, createHttpClient } from './http-client.js';

const originalAxiosCreate = axios.create;
const originalDocument = global.document;
const originalWindow = global.window;

function restoreGlobals() {
    axios.create = originalAxiosCreate;
    global.document = originalDocument;
    global.window = originalWindow;
}

test.afterEach(() => {
    restoreGlobals();
});

test('mapHttpError prefers API payload and preserves request identifiers', () => {
    const error = __httpClientInternals.mapHttpError({
        code: 'ERR_BAD_REQUEST',
        response: {
            status: 422,
            data: {
                message: 'Selected exam is required.',
                errors: {
                    selected_exam_id: ['Please choose an exam.'],
                },
            },
            headers: {
                'x-request-id': 'req-422',
            },
        },
        config: {
            headers: {
                'X-Request-ID': 'fallback-id',
            },
        },
    });

    assert.equal(error.message, 'Selected exam is required.');
    assert.equal(error.status, 422);
    assert.equal(error.requestId, 'req-422');
    assert.equal(error.code, 'ERR_BAD_REQUEST');
});

test('shouldRetryRequest only retries safe idempotent failures', () => {
    assert.equal(__httpClientInternals.shouldRetryRequest({ response: { status: 503 } }, 'GET', 0, 2), true);
    assert.equal(__httpClientInternals.shouldRetryRequest({ response: { status: 429 } }, 'HEAD', 1, 2), true);
    assert.equal(__httpClientInternals.shouldRetryRequest({ response: { status: 503 } }, 'POST', 0, 2), false);
    assert.equal(__httpClientInternals.shouldRetryRequest({ code: 'ERR_CANCELED' }, 'GET', 0, 2), false);
    assert.equal(__httpClientInternals.shouldRetryRequest({ response: { status: 500 } }, 'GET', 2, 2), false);
});

test('createHttpClient dedupes inflight GET requests and retries transient failures once resolved', async () => {
    let requestCount = 0;
    let pendingResolver = null;
    let activePromise = null;
    const requestInterceptors = [];
    const responseInterceptors = [];

    global.document = {
        querySelector() {
            return {
                getAttribute() {
                    return 'csrf-token-1';
                },
            };
        },
    };
    global.window = {
        crypto: {
            randomUUID() {
                return 'uuid-1';
            },
        },
        setTimeout(callback) {
            callback();
            return 0;
        },
    };

    axios.create = () => ({
        defaults: {
            baseURL: 'https://api.vertexexam.test',
        },
        interceptors: {
            request: {
                use(handler) {
                    requestInterceptors.push(handler);
                },
            },
            response: {
                use(onSuccess, onError) {
                    responseInterceptors.push({ onSuccess, onError });
                },
            },
        },
        async request(config) {
            requestCount += 1;
            let nextConfig = { ...config };

            for (const handler of requestInterceptors) {
                nextConfig = await handler(nextConfig);
            }

            if (requestCount === 1) {
                return new Promise((resolve) => {
                    pendingResolver = () => resolve({
                        status: 200,
                        data: { ok: true },
                        config: nextConfig,
                    });
                });
            }

            return {
                status: 200,
                data: { ok: true },
                config: nextConfig,
            };
        },
    });

    const client = createHttpClient({ baseURL: 'https://api.vertexexam.test' });
    activePromise = client.get('/v2/student/bootstrap-shell', {
        params: { tab: 'home' },
    });
    const duplicatePromise = client.get('/v2/student/bootstrap-shell', {
        params: { tab: 'home' },
    });
    await Promise.resolve();
    pendingResolver();

    const [response, duplicateResponse] = await Promise.all([activePromise, duplicatePromise]);

    assert.equal(requestCount, 1);
    assert.equal(duplicateResponse.data.ok, true);
    assert.equal(response.config.headers['X-CSRF-TOKEN'], 'csrf-token-1');
    assert.equal(response.config.headers['X-Request-ID'], 'student-uuid-1');
});

test('createHttpClient maps terminal failures after GET retries are exhausted', async () => {
    const requestInterceptors = [];

    global.document = {
        querySelector() {
            return null;
        },
    };
    global.window = {
        crypto: {
            randomUUID() {
                return 'uuid-2';
            },
        },
        setTimeout(callback) {
            callback();
            return 0;
        },
    };

    axios.create = () => ({
        defaults: {
            baseURL: 'https://api.vertexexam.test',
        },
        interceptors: {
            request: {
                use(handler) {
                    requestInterceptors.push(handler);
                },
            },
            response: {
                use() {
                },
            },
        },
        async request(config) {
            let nextConfig = { ...config };

            for (const handler of requestInterceptors) {
                nextConfig = await handler(nextConfig);
            }

            const error = new Error('Server unavailable');
            error.code = 'ERR_BAD_RESPONSE';
            error.config = nextConfig;
            error.response = {
                status: 503,
                data: {
                    message: 'Temporary outage.',
                },
                headers: {
                    'x-request-id': 'req-503',
                },
            };

            throw error;
        },
    });

    const client = createHttpClient({ baseURL: 'https://api.vertexexam.test' });

    await assert.rejects(
        () => client.get('/v2/student/bootstrap-shell'),
        (error) => {
            assert.equal(error.message, 'Temporary outage.');
            assert.equal(error.status, 503);
            assert.equal(error.requestId, 'req-503');

            return true;
        },
    );
});
