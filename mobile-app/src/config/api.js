function trimTrailingSlash(value = '') {
  return String(value || '').replace(/\/+$/, '');
}

const PROD_API_ROOT_FALLBACK = 'https://vertexexam.in';
const DEV_API_ROOT_FALLBACK = 'http://192.168.31.128/vertexexamai/public';

function normalizeApiRootUrl(value = '') {
  return trimTrailingSlash(value).replace(/\/student-api$/i, '');
}

const configuredApiRootUrl = normalizeApiRootUrl(process.env.EXPO_PUBLIC_API_URL || '');
const requestedApiRootUrl = normalizeApiRootUrl(
  configuredApiRootUrl || (__DEV__ ? DEV_API_ROOT_FALLBACK : PROD_API_ROOT_FALLBACK)
);
const API_ROOT_URL = __DEV__
  ? requestedApiRootUrl
  : enforceReleaseApiRootUrl(requestedApiRootUrl);
const API_BASE_URL = `${API_ROOT_URL}/student-api`;

function enforceReleaseApiRootUrl(value = '') {
  const candidate = normalizeApiRootUrl(value || PROD_API_ROOT_FALLBACK);

  if (!/^https:\/\//i.test(candidate)) {
    return PROD_API_ROOT_FALLBACK;
  }

  try {
    const host = String(new URL(candidate).hostname || '').toLowerCase();

    if (
      host === 'localhost' ||
      host === '127.0.0.1' ||
      host === '::1' ||
      /^10\./.test(host) ||
      /^192\.168\./.test(host) ||
      /^172\.(1[6-9]|2\d|3[0-1])\./.test(host)
    ) {
      return PROD_API_ROOT_FALLBACK;
    }
  } catch (error) {
    return PROD_API_ROOT_FALLBACK;
  }

  return candidate;
}

function buildApiUrl(path = '') {
  const normalizedPath = String(path || '').trim();

  if (!normalizedPath) {
    return API_BASE_URL;
  }

  if (/^https?:\/\//i.test(normalizedPath)) {
    return normalizedPath;
  }

  if (normalizedPath.startsWith('/api/') || normalizedPath.startsWith('/student-api')) {
    return `${API_ROOT_URL}${normalizedPath}`;
  }

  if (normalizedPath.startsWith('/')) {
    return `${API_BASE_URL}${normalizedPath}`;
  }

  return `${API_BASE_URL}/${normalizedPath}`;
}

export { API_BASE_URL, API_ROOT_URL, buildApiUrl };
