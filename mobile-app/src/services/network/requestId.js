export function createRequestId(prefix = 'vertex') {
  return `${prefix}-${Date.now()}-${Math.random().toString(16).slice(2, 10)}`;
}

export function createUuid() {
  if (globalThis.crypto?.randomUUID) {
    return globalThis.crypto.randomUUID();
  }

  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (character) => {
    const random = Math.floor(Math.random() * 16);
    const value = character === 'x' ? random : ((random & 0x3) | 0x8);

    return value.toString(16);
  });
}

export function normalizeRouteCategory(path = '') {
  const raw = String(path || '').trim();

  if (!raw) {
    return 'unknown';
  }

  const withoutOrigin = raw.replace(/^https?:\/\/[^/]+/i, '');
  const withoutQuery = withoutOrigin.split('?')[0] || '/';

  return withoutQuery
    .replace(/\/\d+(?=\/|$)/g, '/:id')
    .replace(/[A-F0-9-]{16,}(?=\/|$)/gi, ':token');
}
