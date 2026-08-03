import { performance } from 'node:perf_hooks';

const FORBIDDEN_PRODUCTION_HOSTS = new Set([
    'vertexexam.in',
    'www.vertexexam.in',
    'app.vertexexam.in',
]);

export function resolveBaseUrl() {
    const baseUrl = String(process.env.VERTEXEXAM_BASE_URL || 'http://127.0.0.1:8000').trim();

    if (!baseUrl) {
        throw new Error('VERTEXEXAM_BASE_URL is required.');
    }

    return baseUrl.replace(/\/$/, '');
}

export function assertSafeTarget(baseUrl) {
    const url = new URL(baseUrl);
    const allowProduction = process.env.ALLOW_PRODUCTION_LOAD_TESTS === '1';

    if (FORBIDDEN_PRODUCTION_HOSTS.has(url.hostname) && !allowProduction) {
        throw new Error(
            `Refusing to run against production host ${url.hostname}. Set ALLOW_PRODUCTION_LOAD_TESTS=1 only with explicit approval.`,
        );
    }
}

export function authHeaders() {
    const token = String(process.env.VERTEXEXAM_BEARER_TOKEN || '').trim();

    return token
        ? { Authorization: `Bearer ${token}` }
        : {};
}

export function jsonHeaders(extra = {}) {
    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...extra,
    };
}

export async function timedFetch(url, options = {}) {
    const startedAt = performance.now();
    const response = await fetch(url, options);
    const bodyText = await response.text();
    const durationMs = Math.round((performance.now() - startedAt) * 100) / 100;

    return {
        bodyBytes: Buffer.byteLength(bodyText, 'utf8'),
        bodyText,
        durationMs,
        response,
    };
}

export function printSummary(label, summary) {
    console.log(JSON.stringify({ label, ...summary }, null, 2));
}

export function parseJsonBody(bodyText) {
    if (!bodyText) {
        return null;
    }

    try {
        return JSON.parse(bodyText);
    } catch {
        return null;
    }
}

export function createUuid() {
    return typeof crypto?.randomUUID === 'function'
        ? crypto.randomUUID()
        : `perf-${Date.now()}-${Math.random().toString(16).slice(2, 10)}`;
}
