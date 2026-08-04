const test = require('node:test');
const assert = require('node:assert/strict');

const {
  ANSWER_SYNC_ERROR_CODES,
  ANSWER_SYNC_KINDS,
  ANSWER_SYNC_STATES,
  buildAnswerOutboxStorageKey,
} = require('../src/features/assessment-sync/constants');
const { flushAnswerOutbox } = require('../src/features/assessment-sync/answerSyncEngine');
const { createOutboxStorage } = require('../src/features/assessment-sync/outboxStorage');
const {
  getOperationsForResource,
  upsertOperation,
} = require('../src/features/assessment-sync/outboxReducer');

function createMemoryStorage() {
  const data = new Map();

  return {
    data,
    async getItem(key) {
      return data.has(key) ? data.get(key) : null;
    },
    async setItem(key, value) {
      data.set(key, value);
    },
    async removeItem(key) {
      data.delete(key);
    },
  };
}

function createOperation(overrides = {}) {
  return {
    operation_id: overrides.operation_id || 'operation-1',
    kind: overrides.kind || ANSWER_SYNC_KINDS.PRACTICE_ANSWER,
    resource_id: overrides.resource_id || 101,
    answer_id: overrides.answer_id || 1001,
    expected_version: overrides.expected_version ?? 0,
    payload: overrides.payload || {
      selected_option_id: 4,
      bookmark: false,
      time_spent_seconds: 35,
    },
    created_at: overrides.created_at || '2026-08-03T10:00:00.000Z',
    updated_at: overrides.updated_at || '2026-08-03T10:00:00.000Z',
    retry_count: overrides.retry_count ?? 0,
    last_error_code: overrides.last_error_code ?? null,
    status: overrides.status || ANSWER_SYNC_STATES.PENDING,
  };
}

test('outbox storage persists per-user records and resets syncing state after reload', async () => {
  const asyncStorage = createMemoryStorage();
  const storage = createOutboxStorage(asyncStorage);

  await storage.saveUserOutbox('22', {
    operations: [
      createOperation({
        operation_id: 'syncing-op',
        status: ANSWER_SYNC_STATES.SYNCING,
      }),
    ],
  });
  await storage.saveUserOutbox('23', {
    operations: [
      createOperation({
        operation_id: 'other-user-op',
        resource_id: 202,
        answer_id: 2002,
      }),
    ],
  });

  const loadedCurrentUser = await storage.loadUserOutbox('22');
  const loadedOtherUser = await storage.loadUserOutbox('23');

  assert.equal(buildAnswerOutboxStorageKey('22'), 'vertexexam.answer_outbox.v1.22');
  assert.equal(loadedCurrentUser.operations.length, 1);
  assert.equal(loadedCurrentUser.operations[0].status, ANSWER_SYNC_STATES.PENDING);
  assert.equal(loadedOtherUser.operations[0].operation_id, 'other-user-op');

  await storage.clearUserOutbox('22');
  const clearedUser = await storage.loadUserOutbox('22');
  const untouchedUser = await storage.loadUserOutbox('23');

  assert.equal(clearedUser.operations.length, 0);
  assert.equal(untouchedUser.operations.length, 1);
});

test('outbox storage save failure is surfaced instead of being silently swallowed', async () => {
  const storage = createOutboxStorage({
    async getItem() {
      return null;
    },
    async setItem() {
      throw new Error('disk full');
    },
    async removeItem() {
      return null;
    },
  });

  await assert.rejects(
    () => storage.saveUserOutbox('22', {
      operations: [createOperation()],
    }),
    /disk full/
  );
});

test('repeated unsynced changes coalesce to one latest desired operation', async () => {
  const firstSnapshot = upsertOperation({}, createOperation({
    operation_id: 'first-op',
    expected_version: 7,
    payload: {
      selected_option_id: 2,
      bookmark: false,
      time_spent_seconds: 15,
    },
    created_at: '2026-08-03T10:00:00.000Z',
    updated_at: '2026-08-03T10:00:00.000Z',
  }));

  const secondSnapshot = upsertOperation(firstSnapshot, createOperation({
    operation_id: 'second-op',
    expected_version: 99,
    payload: {
      selected_option_id: 3,
      bookmark: true,
      time_spent_seconds: 41,
    },
    created_at: '2026-08-03T10:01:00.000Z',
    updated_at: '2026-08-03T10:01:00.000Z',
  }));

  assert.equal(secondSnapshot.operations.length, 1);
  assert.equal(secondSnapshot.operations[0].operation_id, 'second-op');
  assert.equal(secondSnapshot.operations[0].expected_version, 7);
  assert.deepEqual(secondSnapshot.operations[0].payload, {
    selected_option_id: 3,
    bookmark: true,
    time_spent_seconds: 41,
  });
});

test('offline pending operations stay queued and later flush in order', async () => {
  const snapshot = {
    operations: [
      createOperation({
        operation_id: 'practice-op',
        created_at: '2026-08-03T10:00:00.000Z',
        updated_at: '2026-08-03T10:00:00.000Z',
      }),
      createOperation({
        operation_id: 'mock-op',
        kind: ANSWER_SYNC_KINDS.MOCK_ANSWER,
        resource_id: 303,
        answer_id: 3003,
        payload: {
          selected_option_id: 1,
          mark_for_review: false,
          bookmark: false,
          time_spent_seconds: 22,
          final_answer_changed: false,
          was_revisited: false,
        },
        created_at: '2026-08-03T10:01:00.000Z',
        updated_at: '2026-08-03T10:01:00.000Z',
      }),
    ],
  };

  const offlineResult = await flushAnswerOutbox(snapshot, {
    isOnline: async () => false,
    sendOperation: async () => {
      throw new Error('sendOperation should not run while offline');
    },
    createOperationId: () => 'retry-op',
  });

  assert.equal(offlineResult.stopReason.code, ANSWER_SYNC_ERROR_CODES.OFFLINE);
  assert.equal(getOperationsForResource(offlineResult.snapshot, ANSWER_SYNC_KINDS.PRACTICE_ANSWER, 101).length, 1);

  const sentIds = [];
  const onlineResult = await flushAnswerOutbox(offlineResult.snapshot, {
    isOnline: async () => true,
    createOperationId: () => 'retry-op',
    async sendOperation(operation) {
      sentIds.push(operation.operation_id);

      if (operation.kind === ANSWER_SYNC_KINDS.MOCK_ANSWER) {
        return {
          attempt: {
            id: operation.resource_id,
            status: 'in_progress',
            elapsed_seconds: 22,
            time_remaining_seconds: 100,
          },
          answer: {
            id: operation.answer_id,
            selected_option_id: operation.payload.selected_option_id,
            is_marked_for_review: false,
            is_bookmarked: Boolean(operation.payload.bookmark),
            time_spent_seconds: operation.payload.time_spent_seconds,
            final_answer_changed: Boolean(operation.payload.final_answer_changed),
            was_revisited: Boolean(operation.payload.was_revisited),
            version: 1,
          },
        };
      }

      return {
        session: {
          id: operation.resource_id,
          status: 'active',
          answered_count: 1,
          correct_count: 1,
          wrong_count: 0,
          skipped_count: 0,
          time_spent_seconds: operation.payload.time_spent_seconds,
        },
        question: {
          id: operation.answer_id,
          selected_option_id: operation.payload.selected_option_id,
          is_correct: true,
          is_skipped: false,
          is_bookmarked: Boolean(operation.payload.bookmark),
          time_spent_seconds: operation.payload.time_spent_seconds,
          version: 1,
        },
      };
    },
  });

  assert.deepEqual(sentIds, ['practice-op', 'mock-op']);
  assert.equal(onlineResult.snapshot.operations.length, 0);
});

test('version conflict applies authoritative delta and retries once with current version', async () => {
  const appliedPayloads = [];
  const sentOperations = [];

  const result = await flushAnswerOutbox({
    operations: [
      createOperation({
        operation_id: 'conflict-op',
        kind: ANSWER_SYNC_KINDS.MOCK_ANSWER,
        resource_id: 501,
        answer_id: 5001,
        expected_version: 0,
        payload: {
          selected_option_id: 4,
          mark_for_review: false,
          bookmark: false,
          time_spent_seconds: 48,
          final_answer_changed: true,
          was_revisited: true,
        },
      }),
    ],
  }, {
    isOnline: async () => true,
    createOperationId: () => 'retry-conflict-op',
    onApplyAuthoritative(operation, payload) {
      appliedPayloads.push({ operationId: operation.operation_id, payload });
    },
    async sendOperation(operation) {
      sentOperations.push({
        operation_id: operation.operation_id,
        expected_version: operation.expected_version,
        selected_option_id: operation.payload.selected_option_id,
      });

      if (operation.operation_id === 'conflict-op') {
        const error = new Error('Conflict');
        error.status = 409;
        error.code = 'ANSWER_VERSION_CONFLICT';
        error.payload = {
          current_version: 1,
          attempt: {
            id: 501,
            status: 'in_progress',
            elapsed_seconds: 44,
            time_remaining_seconds: 92,
          },
          answer: {
            id: 5001,
            selected_option_id: 2,
            is_marked_for_review: false,
            is_bookmarked: false,
            time_spent_seconds: 31,
            final_answer_changed: false,
            was_revisited: false,
            version: 1,
          },
        };
        throw error;
      }

      return {
        attempt: {
          id: 501,
          status: 'in_progress',
          elapsed_seconds: 48,
          time_remaining_seconds: 88,
        },
        answer: {
          id: 5001,
          selected_option_id: 4,
          is_marked_for_review: false,
          is_bookmarked: false,
          time_spent_seconds: 48,
          final_answer_changed: true,
          was_revisited: true,
          version: 2,
        },
      };
    },
  });

  assert.deepEqual(sentOperations, [
    {
      operation_id: 'conflict-op',
      expected_version: 0,
      selected_option_id: 4,
    },
    {
      operation_id: 'retry-conflict-op',
      expected_version: 1,
      selected_option_id: 4,
    },
  ]);
  assert.equal(appliedPayloads.length, 2);
  assert.equal(result.snapshot.operations.length, 0);
});

test('auth failure stops the queue and leaves later operations untouched', async () => {
  const result = await flushAnswerOutbox({
    operations: [
      createOperation({
        operation_id: 'auth-op',
      }),
      createOperation({
        operation_id: 'later-op',
        resource_id: 102,
        answer_id: 1002,
        created_at: '2026-08-03T10:01:00.000Z',
        updated_at: '2026-08-03T10:01:00.000Z',
      }),
    ],
  }, {
    isOnline: async () => true,
    createOperationId: () => 'retry-op',
    async sendOperation() {
      const error = new Error('Unauthorized');
      error.status = 401;
      error.code = ANSWER_SYNC_ERROR_CODES.AUTH;
      throw error;
    },
  });

  assert.equal(result.stopReason.code, ANSWER_SYNC_ERROR_CODES.AUTH);
  assert.equal(result.snapshot.operations.length, 2);
  assert.equal(result.snapshot.operations[0].status, ANSWER_SYNC_STATES.FAILED);
  assert.equal(result.snapshot.operations[0].last_error_code, ANSWER_SYNC_ERROR_CODES.AUTH);
  assert.equal(result.snapshot.operations[1].status, ANSWER_SYNC_STATES.PENDING);
});

test('submitted or completed server conflicts become failed actionable records', async () => {
  const result = await flushAnswerOutbox({
    operations: [
      createOperation({
        operation_id: 'submitted-op',
        kind: ANSWER_SYNC_KINDS.MOCK_ANSWER,
      }),
    ],
  }, {
    isOnline: async () => true,
    createOperationId: () => 'retry-op',
    async sendOperation() {
      const error = new Error('Attempt submitted');
      error.status = 409;
      error.code = 'ATTEMPT_ALREADY_SUBMITTED';
      throw error;
    },
  });

  assert.equal(result.stopReason.code, 'ATTEMPT_ALREADY_SUBMITTED');
  assert.equal(result.snapshot.operations[0].status, ANSWER_SYNC_STATES.FAILED);
  assert.equal(result.snapshot.operations[0].last_error_code, 'ATTEMPT_ALREADY_SUBMITTED');
});
