import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

let viniWebEcho = null;
let viniWebEchoSignature = null;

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

  if (viniWebEcho && viniWebEchoSignature === signature) {
    return viniWebEcho;
  }

  disconnectViniRealtime();
  window.Pusher = Pusher;

  viniWebEcho = new Echo({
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
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${authToken}`,
      },
    },
  });

  viniWebEchoSignature = signature;

  return viniWebEcho;
}

export function disconnectViniRealtime() {
  if (viniWebEcho) {
    viniWebEcho.disconnect();
  }

  viniWebEcho = null;
  viniWebEchoSignature = null;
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
