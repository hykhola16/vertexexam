function trimTrailingSlash(value = '') {
  return String(value || '').replace(/\/+$/, '');
}

const PROD_API_BASE_URL = 'https://vertexexam.in/student-api';
const DEV_API_BASE_URL = 'http://192.168.1.9:8000/student-api';

const configuredApiBaseUrl = trimTrailingSlash(process.env.EXPO_PUBLIC_API_URL || '');
const requestedApiBaseUrl = trimTrailingSlash(
  configuredApiBaseUrl || (__DEV__ ? DEV_API_BASE_URL : PROD_API_BASE_URL)
);
const API_BASE_URL = __DEV__
  ? requestedApiBaseUrl
  : enforceReleaseApiBaseUrl(requestedApiBaseUrl);
const normalizedApiBaseUrl = API_BASE_URL;
const API_ROOT_URL = normalizedApiBaseUrl.replace(/\/student-api$/i, '');

function enforceReleaseApiBaseUrl(value = '') {
  const candidate = trimTrailingSlash(value || PROD_API_BASE_URL);

  if (!/^https:\/\//i.test(candidate)) {
    return PROD_API_BASE_URL;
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
      return PROD_API_BASE_URL;
    }
  } catch (error) {
    return PROD_API_BASE_URL;
  }

  return candidate;
}

function buildApiUrl(path = '') {
  const normalizedPath = String(path || '').trim();

  if (!normalizedPath) {
    return normalizedApiBaseUrl;
  }

  if (/^https?:\/\//i.test(normalizedPath)) {
    return normalizedPath;
  }

  if (normalizedPath.startsWith('/api/') || normalizedPath.startsWith('/student-api')) {
    return `${API_ROOT_URL}${normalizedPath}`;
  }

  if (normalizedPath.startsWith('/')) {
    return `${normalizedApiBaseUrl}${normalizedPath}`;
  }

  return `${normalizedApiBaseUrl}/${normalizedPath}`;
}

export { API_BASE_URL, API_ROOT_URL, buildApiUrl };
