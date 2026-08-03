import { buildApiUrl } from '../../config/api';
import { buildApiError, buildRuntimeIssuePayload, classifyHttpStatus } from './errors';
import { getConnectivitySnapshot, isOfflineSnapshot } from '../network/connectivity';
import { createRequestId, normalizeRouteCategory } from '../network/requestId';

const DEFAULT_TIMEOUT_MS = 15000;
const GET_RETRY_DELAYS_MS = [250, 650];
const IDEMPOTENT_WRITE_RETRY_DELAYS_MS = [300];

function delay(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

function buildHeaders({
  headers = {},
  authToken = '',
  requestId = '',
  apiVersion = '2',
} = {}, isFormData = false) {
  return {
    Accept: 'application/json',
    ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
    ...(authToken ? { Authorization: `Bearer ${authToken}` } : {}),
    'X-Client-Platform': 'app',
    'X-Request-ID': requestId,
    'X-Vertex-API-Version': apiVersion,
    ...headers,
  };
}

function getRetryDelays(method = 'GET', options = {}) {
  const normalizedMethod = `${method || 'GET'}`.trim().toUpperCase();

  if (normalizedMethod === 'GET' || normalizedMethod === 'HEAD') {
    return GET_RETRY_DELAYS_MS;
  }

  if (options.retryOnFailure && options.idempotencyKey) {
    return IDEMPOTENT_WRITE_RETRY_DELAYS_MS;
  }

  return [];
}

function shouldRetryError(error, method, attemptIndex, retryDelays) {
  if (attemptIndex >= retryDelays.length) {
    return false;
  }

  const normalizedMethod = `${method || 'GET'}`.trim().toUpperCase();
  if (normalizedMethod !== 'GET' && normalizedMethod !== 'HEAD' && !error?.idempotencyKey) {
    return false;
  }

  if (error?.isCanceled || error?.code === 'VALIDATION' || error?.code === 'AUTH' || error?.code === 'CONFLICT') {
    return false;
  }

  return ['OFFLINE', 'TIMEOUT', 'DNS_OR_CONNECTION', 'RATE_LIMIT', 'SERVER', 'UNKNOWN'].includes(error?.code);
}

function composeSignal(externalSignal, timeoutMs = DEFAULT_TIMEOUT_MS) {
  const abortController = typeof AbortController !== 'undefined' ? new AbortController() : null;
  const hasExternalSignal = externalSignal && typeof externalSignal.addEventListener === 'function';
  let timedOut = false;

  if (abortController && hasExternalSignal) {
    if (externalSignal.aborted) {
      abortController.abort();
    } else {
      externalSignal.addEventListener('abort', () => abortController.abort(), { once: true });
    }
  }

  const timeoutId = abortController
    ? setTimeout(() => {
      timedOut = true;
      abortController.abort();
    }, Math.max(1000, Number(timeoutMs) || DEFAULT_TIMEOUT_MS))
    : null;

  return {
    signal: abortController?.signal || externalSignal || undefined,
    clear() {
      if (timeoutId) {
        clearTimeout(timeoutId);
      }
    },
    didTimeOut() {
      return timedOut;
    },
  };
}

export function createApiClient({
  fetchImpl = globalThis.fetch?.bind(globalThis),
  buildUrl = buildApiUrl,
  reportRuntimeIssue = null,
  appVersion = '',
  screen = '',
} = {}) {
  if (typeof fetchImpl !== 'function') {
    throw new Error('Fetch API is not available.');
  }

  return {
    async request(path, options = {}) {
      const method = `${options?.method || 'GET'}`.trim().toUpperCase();
      const requestId = `${options?.requestId || createRequestId('app')}`.trim();
      const route = normalizeRouteCategory(path);
      const timeoutMs = Math.max(1000, Number(options?.timeoutMs) || DEFAULT_TIMEOUT_MS);
      const retryDelays = getRetryDelays(method, options);
      const isFormData = typeof FormData !== 'undefined' && options?.body instanceof FormData;
      const authToken = `${options?.authToken || ''}`.trim();
      const idempotencyKey = `${options?.idempotencyKey || ''}`.trim();
      const headers = buildHeaders({
        headers: options?.headers,
        authToken,
        requestId,
        apiVersion: options?.apiVersion || '2',
      }, isFormData);

      for (let attempt = 0; attempt <= retryDelays.length; attempt += 1) {
        const connectivity = await getConnectivitySnapshot();
        if (isOfflineSnapshot(connectivity)) {
          const offlineError = buildApiError({
            classification: 'OFFLINE',
            requestId,
            route,
            fallbackMessage: 'Internet connection nahi hai. Aapke pending answers device par safe hain.',
          });

          if (typeof reportRuntimeIssue === 'function') {
            await Promise.resolve(reportRuntimeIssue(buildRuntimeIssuePayload(offlineError, {
              method,
              path,
              requestId,
              route,
              appVersion,
              screen,
              timeoutMs,
            })));
          }

          throw offlineError;
        }

        const timeoutSignal = composeSignal(options?.signal, timeoutMs);
        const targetUrl = buildUrl(path);

        try {
          const response = await fetchImpl(targetUrl, {
            ...options,
            method,
            headers,
            signal: timeoutSignal.signal,
          });
          timeoutSignal.clear();

          const responseText = await response.text().catch(() => '');
          let data = {};

          if (responseText) {
            try {
              data = JSON.parse(responseText);
            } catch {
              data = {};
            }
          }

          if (!response.ok) {
            const apiError = buildApiError({
              classification: classifyHttpStatus(response.status),
              status: response.status,
              payload: data,
              responseText,
              fallbackMessage: 'Request failed',
              requestId: `${response.headers.get('X-Request-ID') || requestId}`.trim(),
              route,
            });
            apiError.idempotencyKey = idempotencyKey;

            if (shouldRetryError(apiError, method, attempt, retryDelays)) {
              await delay(retryDelays[attempt]);
              continue;
            }

            if (typeof reportRuntimeIssue === 'function' && response.status >= 500) {
              await Promise.resolve(reportRuntimeIssue(buildRuntimeIssuePayload(apiError, {
                method,
                path,
                requestId: apiError.requestId,
                route,
                appVersion,
                screen,
                timeoutMs,
              })));
            }

            throw apiError;
          }

          if (data && typeof data === 'object' && !Array.isArray(data)) {
            data.request_id = `${response.headers.get('X-Request-ID') || requestId}`.trim() || data.request_id || null;
          }

          return data;
        } catch (error) {
          timeoutSignal.clear();

          if (error?.code) {
            throw error;
          }

          const classification = error?.name === 'AbortError'
            ? (timeoutSignal.didTimeOut() ? 'TIMEOUT' : 'UNKNOWN')
            : 'DNS_OR_CONNECTION';
          const apiError = buildApiError({
            classification,
            requestId,
            route,
            isCanceled: error?.name === 'AbortError' && !timeoutSignal.didTimeOut(),
          });
          apiError.idempotencyKey = idempotencyKey;

          if (shouldRetryError(apiError, method, attempt, retryDelays)) {
            await delay(retryDelays[attempt]);
            continue;
          }

          if (typeof reportRuntimeIssue === 'function') {
            await Promise.resolve(reportRuntimeIssue(buildRuntimeIssuePayload(apiError, {
              method,
              path,
              requestId,
              route,
              appVersion,
              screen,
              timeoutMs,
            })));
          }

          throw apiError;
        }
      }

      throw buildApiError({
        classification: 'UNKNOWN',
        requestId,
        route,
      });
    },
  };
}
