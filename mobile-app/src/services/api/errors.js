const CLASSIFICATION_MESSAGES = {
  OFFLINE: 'Internet connection nahi hai. Aapke pending answers device par safe hain.',
  TIMEOUT: 'Server response slow hai. Dobara try karein.',
  DNS_OR_CONNECTION: 'Internet connection ya server connection issue hai. Dobara try karein.',
  SERVER: 'Temporary server problem hai. Thodi der baad try karein.',
  VALIDATION: 'Please check your details and try again.',
  AUTH: 'Please log in again.',
  CONFLICT: 'Your data is out of date. Please refresh and try again.',
  RATE_LIMIT: 'Bahut zyada requests ho gayi hain. Thodi der baad try karein.',
  UNKNOWN: 'Request failed. Dobara try karein.',
};

const REDACTED_CONTEXT_KEYS = new Set([
  'authorization',
  'auth_token',
  'body',
  'otp',
  'password',
  'payment_token',
  'request_body',
  'response_preview',
  'stack',
  'target_url',
  'token',
  'user_id',
  'verification_token',
]);

export function classifyHttpStatus(status = 0) {
  const numericStatus = Number(status || 0);

  if (numericStatus === 401) {
    return 'AUTH';
  }

  if (numericStatus === 409) {
    return 'CONFLICT';
  }

  if (numericStatus === 422) {
    return 'VALIDATION';
  }

  if (numericStatus === 429) {
    return 'RATE_LIMIT';
  }

  if (numericStatus >= 500) {
    return 'SERVER';
  }

  return 'UNKNOWN';
}

export function buildApiError({
  classification = 'UNKNOWN',
  status = 0,
  payload = {},
  responseText = '',
  fallbackMessage = 'Request failed',
  requestId = '',
  route = '',
  isCanceled = false,
} = {}) {
  const firstValidationMessage = Object.values(payload?.errors || {})
    ?.flat?.()
    ?.find?.((message) => `${message || ''}`.trim().length > 0);
  const resolvedMessage = classification === 'VALIDATION'
    ? `${payload?.message || firstValidationMessage || fallbackMessage}`.trim()
    : `${payload?.message || CLASSIFICATION_MESSAGES[classification] || fallbackMessage}`.trim();
  const error = new Error(resolvedMessage || fallbackMessage);

  error.status = Number(status || 0);
  error.code = classification;
  error.errors = payload?.errors || {};
  error.redirect = `${payload?.redirect || ''}`.trim();
  error.payload = payload;
  error.responseText = `${responseText || ''}`.trim();
  error.requestId = `${requestId || payload?.request_id || ''}`.trim();
  error.route = `${route || ''}`.trim();
  error.isCanceled = Boolean(isCanceled);

  return error;
}

export function sanitizeRuntimeContext(context = {}) {
  if (!context || typeof context !== 'object') {
    return {};
  }

  return Object.entries(context).reduce((carry, [key, value]) => {
    const normalizedKey = `${key || ''}`.trim().toLowerCase();

    if (!normalizedKey || REDACTED_CONTEXT_KEYS.has(normalizedKey)) {
      return carry;
    }

    if (
      normalizedKey.includes('password')
      || normalizedKey.includes('token')
      || normalizedKey.includes('otp')
      || normalizedKey.includes('authorization')
      || normalizedKey.includes('payment')
      || normalizedKey.includes('target_url')
    ) {
      return carry;
    }

    carry[key] = typeof value === 'string' ? value.slice(0, 300) : value;
    return carry;
  }, {});
}

export function buildRuntimeIssuePayload(error, details = {}) {
  const status = Number(error?.status || 0);
  const classification = `${error?.code || 'UNKNOWN'}`.trim() || 'UNKNOWN';
  const category = classification === 'TIMEOUT'
    ? 'api_timeout_error'
    : classification === 'OFFLINE'
      ? 'api_offline_error'
      : classification === 'DNS_OR_CONNECTION'
        ? 'api_connection_error'
        : status >= 500
          ? 'api_server_error'
          : 'api_request_error';

  return {
    severity: status >= 500 ? 'error' : 'warning',
    category,
    action: `${details?.method || 'GET'} ${details?.path || error?.route || ''}`.trim(),
    error_class: classification,
    message: `${error?.message || 'Request failed'}`.trim(),
    context: sanitizeRuntimeContext({
      request_id: error?.requestId || details?.requestId || null,
      route: error?.route || details?.route || null,
      status: status || null,
      app_version: details?.appVersion || null,
      screen: details?.screen || null,
      timeout_ms: details?.timeoutMs || null,
    }),
  };
}
