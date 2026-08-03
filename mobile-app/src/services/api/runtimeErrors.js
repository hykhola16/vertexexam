function getApiErrorStatus(error) {
  return Number(error?.status || 0);
}

function getApiErrorRedirect(error) {
  return `${error?.redirect || ''}`.trim();
}

function getApiErrorMessage(error, fallback = 'Request failed') {
  return `${error?.message || fallback}`.trim() || fallback;
}

function toHttpError(responseLike, payload = {}, fallback = 'Request failed') {
  const status = Number(responseLike?.status || 0);
  const responseText = `${responseLike?.responseText || ''}`.trim();
  const message = payload?.message
    || Object.values(payload?.errors || {})?.flat?.()[0]
    || (status > 0 ? `HTTP ${status} request failed` : fallback);
  const error = new Error(message);
  error.status = status;
  error.errors = payload?.errors || {};
  error.redirect = `${payload?.redirect || ''}`.trim();
  error.payload = payload;
  error.responseText = responseText;

  return error;
}

function isMockSessionRecoveryError(error) {
  return [401, 409].includes(getApiErrorStatus(error)) || getApiErrorRedirect(error) !== '';
}

module.exports = {
  getApiErrorMessage,
  getApiErrorRedirect,
  getApiErrorStatus,
  isMockSessionRecoveryError,
  toHttpError,
};
