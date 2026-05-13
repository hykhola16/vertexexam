import Echo from 'laravel-echo';
import PusherModule from 'pusher-js';

let viniNativeEcho = null;
let viniNativeEchoSignature = null;

function resolvePusherConstructor() {
  const candidate =
    PusherModule?.Pusher ||
    PusherModule?.default ||
    PusherModule;

  return typeof candidate === 'function' ? candidate : null;
}

function normalizeRealtimeConfig(config = {}) {
  if (!config?.enabled || !config?.key || !config?.host) {
    return null;
  }

  return {
    key: String(config.key),
    host: String(config.host),
    wsPort: Number(config.ws_port || config.wss_port || 6001),
    wssPort: Number(config.wss_port || config.ws_port || 6001),
    cluster: config.cluster ? String(config.cluster) : 'mt1',
    forceTLS: Boolean(config.force_tls),
    authEndpoint: String(config.auth_endpoint || '/broadcasting/auth'),
    broadcaster: String(config.broadcaster || 'pusher'),
    scheme: String(config.scheme || (config.force_tls ? 'https' : 'http')),
  };
}

function buildAuthHeaders(authToken) {
  return {
    Accept: 'application/json',
    Authorization: `Bearer ${authToken}`,
  };
}

function buildPusherOptions(normalized, authToken) {
  const authHeaders = buildAuthHeaders(authToken);

  return {
    cluster: normalized.cluster,
    wsHost: normalized.host,
    wsPort: normalized.wsPort,
    wssPort: normalized.wssPort,
    forceTLS: normalized.forceTLS,
    enabledTransports: ['ws', 'wss'],
    authEndpoint: normalized.authEndpoint,
    auth: {
      headers: authHeaders,
    },
    channelAuthorization: {
      endpoint: normalized.authEndpoint,
      transport: 'ajax',
      headers: authHeaders,
    },
    userAuthentication: {
      endpoint: normalized.authEndpoint,
      transport: 'ajax',
      headers: authHeaders,
    },
  };
}

function createPusherClient(normalized, authToken) {
  const PusherConstructor = resolvePusherConstructor();

  if (!PusherConstructor) {
    return null;
  }

  if (typeof globalThis !== 'undefined' && !globalThis.Pusher) {
    globalThis.Pusher = PusherConstructor;
  }

  return new PusherConstructor(normalized.key, buildPusherOptions(normalized, authToken));
}

function buildEchoConfig(normalized, authToken) {
  const client = createPusherClient(normalized, authToken);

  if (!client) {
    return null;
  }

  const authHeaders = {
    ...buildAuthHeaders(authToken),
  };

  return {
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
      headers: authHeaders,
    },
    channelAuthorization: {
      endpoint: normalized.authEndpoint,
      transport: 'ajax',
      headers: authHeaders,
    },
    userAuthentication: {
      endpoint: normalized.authEndpoint,
      transport: 'ajax',
      headers: authHeaders,
    },
    client,
  };
}

function ensureEcho(realtimeConfig, authToken) {
  const normalized = normalizeRealtimeConfig(realtimeConfig);
  if (!normalized || !authToken) {
    return null;
  }

  const signature = JSON.stringify({
    ...normalized,
    authToken,
  });

  if (viniNativeEcho && viniNativeEchoSignature === signature) {
    return viniNativeEcho;
  }

  disconnectViniRealtime();
  const echoConfig = buildEchoConfig(normalized, authToken);

  if (!echoConfig) {
    return null;
  }

  viniNativeEcho = new Echo(echoConfig);
  viniNativeEchoSignature = signature;

  return viniNativeEcho;
}

export function disconnectViniRealtime() {
  if (viniNativeEcho) {
    viniNativeEcho.disconnect();
  }

  viniNativeEcho = null;
  viniNativeEchoSignature = null;
}

export function subscribeToViniRealtime({ realtimeConfig, userId, sessionId, authToken, onResponse }) {
  const echo = ensureEcho(realtimeConfig, authToken);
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

export function subscribeToStudentSessionUpdates({ realtimeConfig, userId, authToken, onSessionUpdate }) {
  const echo = ensureEcho(realtimeConfig, authToken);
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
