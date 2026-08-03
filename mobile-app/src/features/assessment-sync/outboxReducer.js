const {
  ANSWER_SYNC_STATES,
  buildAnswerResourceKey,
  buildAnswerTargetKey,
  createEmptyAnswerOutbox,
} = require('./constants');

function normalizeIsoDate(value, fallback) {
  const normalized = `${value || ''}`.trim();

  return normalized || fallback;
}

function normalizeOperation(input = {}, fallbackNow = new Date().toISOString()) {
  return {
    operation_id: `${input.operation_id || ''}`.trim(),
    kind: `${input.kind || ''}`.trim(),
    resource_id: Number(input.resource_id || 0),
    answer_id: Number(input.answer_id || 0),
    expected_version: Math.max(0, Number(input.expected_version || 0)),
    payload: input.payload && typeof input.payload === 'object' ? { ...input.payload } : {},
    created_at: normalizeIsoDate(input.created_at, fallbackNow),
    updated_at: normalizeIsoDate(input.updated_at, fallbackNow),
    retry_count: Math.max(0, Number(input.retry_count || 0)),
    last_error_code: `${input.last_error_code || ''}`.trim() || null,
    status: `${input.status || ANSWER_SYNC_STATES.PENDING}`.trim() || ANSWER_SYNC_STATES.PENDING,
  };
}

function compareOperations(left, right) {
  if (left.created_at === right.created_at) {
    return left.updated_at.localeCompare(right.updated_at);
  }

  return left.created_at.localeCompare(right.created_at);
}

function normalizeOutboxSnapshot(snapshot = {}) {
  const fallbackNow = new Date().toISOString();
  const operations = Array.isArray(snapshot.operations)
    ? snapshot.operations
        .map((operation) => normalizeOperation(operation, fallbackNow))
        .filter((operation) => operation.operation_id && operation.kind && operation.resource_id > 0 && operation.answer_id > 0)
        .sort(compareOperations)
    : [];

  return {
    operations,
  };
}

function cloneOutboxSnapshot(snapshot = {}) {
  return normalizeOutboxSnapshot(snapshot);
}

function targetKeyForOperation(operation = {}) {
  return buildAnswerTargetKey(operation.kind, operation.answer_id);
}

function resourceKeyForOperation(operation = {}) {
  return buildAnswerResourceKey(operation.kind, operation.resource_id);
}

function getOperationsForResource(snapshot = {}, kind, resourceId) {
  const normalized = normalizeOutboxSnapshot(snapshot);
  const resourceKey = buildAnswerResourceKey(kind, resourceId);

  return normalized.operations.filter((operation) => resourceKeyForOperation(operation) === resourceKey);
}

function getPendingOperations(snapshot = {}) {
  return normalizeOutboxSnapshot(snapshot).operations;
}

function hasPendingOperations(snapshot = {}, predicate = null) {
  const operations = getPendingOperations(snapshot);

  return predicate
    ? operations.some((operation) => predicate(operation))
    : operations.length > 0;
}

function upsertOperation(snapshot = {}, operationInput = {}) {
  const fallbackNow = `${operationInput.updated_at || operationInput.created_at || new Date().toISOString()}`;
  const normalized = normalizeOutboxSnapshot(snapshot);
  const operation = normalizeOperation(operationInput, fallbackNow);
  const targetKey = targetKeyForOperation(operation);
  const operations = [...normalized.operations];
  const replaceableIndex = operations.findIndex((existing) => (
    targetKeyForOperation(existing) === targetKey
    && existing.status !== ANSWER_SYNC_STATES.SYNCING
  ));

  if (replaceableIndex === -1) {
    operations.push(operation);
  } else {
    const existing = operations[replaceableIndex];

    operations[replaceableIndex] = {
      ...existing,
      ...operation,
      expected_version: existing.expected_version,
      created_at: existing.created_at,
      retry_count: 0,
      last_error_code: null,
      status: ANSWER_SYNC_STATES.PENDING,
    };
  }

  operations.sort(compareOperations);

  return {
    operations,
  };
}

function removeOperation(snapshot = {}, operationId = '') {
  const normalized = normalizeOutboxSnapshot(snapshot);

  return {
    operations: normalized.operations.filter((operation) => operation.operation_id !== operationId),
  };
}

function patchOperation(snapshot = {}, operationId = '', patch = {}) {
  const normalized = normalizeOutboxSnapshot(snapshot);
  const fallbackNow = `${patch.updated_at || new Date().toISOString()}`;

  return {
    operations: normalized.operations.map((operation) => (
      operation.operation_id === operationId
        ? {
            ...operation,
            ...normalizeOperation({ ...operation, ...patch }, fallbackNow),
            created_at: operation.created_at,
          }
        : operation
    )),
  };
}

function replaceOperation(snapshot = {}, previousOperationId = '', operationInput = {}) {
  const removed = removeOperation(snapshot, previousOperationId);

  return upsertOperation(removed, operationInput);
}

module.exports = {
  cloneOutboxSnapshot,
  createEmptyAnswerOutbox,
  getOperationsForResource,
  getPendingOperations,
  hasPendingOperations,
  normalizeOperation,
  normalizeOutboxSnapshot,
  patchOperation,
  removeOperation,
  replaceOperation,
  resourceKeyForOperation,
  targetKeyForOperation,
  upsertOperation,
};
