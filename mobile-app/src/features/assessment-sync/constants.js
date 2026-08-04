const ANSWER_SYNC_KINDS = {
  MOCK_ANSWER: 'mock_answer',
  PRACTICE_ANSWER: 'practice_answer',
};

const ANSWER_SYNC_STATES = {
  PENDING: 'pending',
  SYNCING: 'syncing',
  FAILED: 'failed',
};

const ANSWER_SYNC_ERROR_CODES = {
  OFFLINE: 'OFFLINE',
  TIMEOUT: 'TIMEOUT',
  DNS_OR_CONNECTION: 'DNS_OR_CONNECTION',
  AUTH: 'AUTH',
  VALIDATION: 'VALIDATION',
  CONFLICT: 'CONFLICT',
  SUBMITTED: 'SUBMITTED',
  DEVICE_PERSIST_FAILED: 'DEVICE_PERSIST_FAILED',
  UNKNOWN: 'UNKNOWN',
};

function buildAnswerOutboxStorageKey(userId) {
  return `vertexexam.answer_outbox.v1.${String(userId || '').trim()}`;
}

function buildAnswerResourceKey(kind, resourceId) {
  return `${String(kind || '').trim()}:${String(resourceId || '').trim()}`;
}

function buildAnswerTargetKey(kind, answerId) {
  return `${String(kind || '').trim()}:${String(answerId || '').trim()}`;
}

function createEmptyAnswerOutbox() {
  return {
    operations: [],
  };
}

module.exports = {
  ANSWER_SYNC_ERROR_CODES,
  ANSWER_SYNC_KINDS,
  ANSWER_SYNC_STATES,
  buildAnswerOutboxStorageKey,
  buildAnswerResourceKey,
  buildAnswerTargetKey,
  createEmptyAnswerOutbox,
};
