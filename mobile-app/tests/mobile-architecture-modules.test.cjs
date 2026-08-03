const test = require('node:test');
const assert = require('node:assert/strict');

const {
  applyMockAnswerDelta,
  applyOptimisticMockAnswer,
  mergeMockAttemptSnapshot,
  shouldKeepAwakeForMockAttempt,
} = require('../src/features/mock/sessionHelpers');
const {
  applyOptimisticPracticeAnswer,
  applyPracticeAnswerDelta,
  mergePracticeSessionSnapshot,
} = require('../src/features/practice/sessionHelpers');
const {
  getApiErrorMessage,
  getApiErrorStatus,
  isMockSessionRecoveryError,
  toHttpError,
} = require('../src/services/api/runtimeErrors');
const {
  createSecureTokenStorage,
  getMobileViniStorageKeys,
  loadJsonItem,
  saveJsonItem,
  storageGetMany,
  storageRemoveMany,
  storageSetMany,
} = require('../src/storage/appStorage');

test('mock optimistic helper updates only the targeted answer and recalculates time', () => {
  const attempt = {
    answers: [
      { id: 1, selected_option_id: null, is_marked_for_review: false, is_bookmarked: false, time_spent_seconds: 10, option_switch_count: 0, final_answer_changed: false, was_revisited: false },
      { id: 2, selected_option_id: null, is_marked_for_review: false, is_bookmarked: false, time_spent_seconds: 7, option_switch_count: 0, final_answer_changed: false, was_revisited: false },
    ],
  };

  const next = applyOptimisticMockAnswer(attempt, 1, {
    selected_option_id: 44,
    mark_for_review: true,
    bookmark: true,
    time_spent_seconds: 31,
    option_switch_count: 2,
    final_answer_changed: true,
    was_revisited: true,
  });

  assert.equal(next.answers[0].selected_option_id, 44);
  assert.equal(next.answers[0].is_marked_for_review, true);
  assert.equal(next.answers[1].selected_option_id, null);
  assert.equal(next.time_spent_seconds, 38);
});

test('mock delta helper and keep-awake helper stay truthful for live timed attempts', () => {
  const attempt = {
    status: 'in_progress',
    elapsed_seconds: 10,
    time_remaining_seconds: 120,
    answers: [
      { id: 1, selected_option_id: null, is_marked_for_review: false, is_bookmarked: false, time_spent_seconds: 10, option_switch_count: 0, final_answer_changed: false, changed_answer_corrected: false, was_revisited: false, version: 0 },
    ],
  };

  const next = applyMockAnswerDelta(attempt, {
    attempt: {
      status: 'in_progress',
      elapsed_seconds: 22,
      time_remaining_seconds: 98,
    },
    answer: {
      id: 1,
      selected_option_id: 3,
      is_marked_for_review: false,
      is_bookmarked: true,
      time_spent_seconds: 22,
      option_switch_count: 1,
      final_answer_changed: true,
      changed_answer_corrected: false,
      was_revisited: true,
      version: 2,
      updated_at: '2026-08-03T12:00:00.000Z',
    },
  });

  assert.equal(next.answers[0].version, 2);
  assert.equal(next.time_remaining_seconds, 98);
  assert.equal(shouldKeepAwakeForMockAttempt({ visible: true, mode: 'live', appState: 'active', attempt: next }), true);
  assert.equal(shouldKeepAwakeForMockAttempt({ visible: true, mode: 'live', appState: 'background', attempt: next }), false);
  assert.equal(shouldKeepAwakeForMockAttempt({ visible: true, mode: 'live', appState: 'active', attempt: { ...next, status: 'paused' } }), false);
});

test('mock snapshot merge keeps local unsynced answer fields over refreshed server payload', () => {
  const merged = mergeMockAttemptSnapshot({
    id: 44,
    time_spent_seconds: 12,
    answers: [
      { id: 1, selected_option_id: 1, is_marked_for_review: false, is_bookmarked: false, time_spent_seconds: 12, option_switch_count: 1, final_answer_changed: false, was_revisited: false },
    ],
  }, {
    id: 44,
    time_spent_seconds: 39,
    answers: [
      { id: 1, selected_option_id: 4, is_marked_for_review: true, is_bookmarked: true, time_spent_seconds: 39, option_switch_count: 3, final_answer_changed: true, was_revisited: true },
    ],
  });

  assert.equal(merged.answers[0].selected_option_id, 4);
  assert.equal(merged.answers[0].is_marked_for_review, true);
  assert.equal(merged.time_spent_seconds, 39);
});

test('practice helpers keep counters in sync', () => {
  const session = {
    status: 'active',
    answered_count: 0,
    correct_count: 0,
    wrong_count: 0,
    skipped_count: 0,
    time_spent_seconds: 0,
    session_questions: [
      {
        id: 1,
        selected_option_id: null,
        is_skipped: false,
        is_bookmarked: false,
        time_spent_seconds: 0,
        is_correct: null,
        version: 0,
        question: {
          options: [{ id: 11, is_correct: true }, { id: 12, is_correct: false }],
        },
      },
    ],
  };

  const optimistic = applyOptimisticPracticeAnswer(session, 1, {
    selected_option_id: 11,
    time_spent_seconds: 19,
    bookmark: true,
  });
  const delta = applyPracticeAnswerDelta(optimistic, {
    session: {
      status: 'active',
      answered_count: 1,
      correct_count: 1,
      wrong_count: 0,
      skipped_count: 0,
      time_spent_seconds: 19,
    },
    question: {
      id: 1,
      selected_option_id: 11,
      is_correct: true,
      is_skipped: false,
      is_bookmarked: true,
      time_spent_seconds: 19,
      version: 1,
      updated_at: '2026-08-03T12:00:00.000Z',
    },
  });

  assert.equal(optimistic.correct_count, 1);
  assert.equal(delta.session_questions[0].version, 1);
  assert.equal(delta.time_spent_seconds, 19);
});

test('practice snapshot merge preserves local counters and selections after background refresh', () => {
  const merged = mergePracticeSessionSnapshot({
    id: 55,
    answered_count: 0,
    correct_count: 0,
    wrong_count: 0,
    skipped_count: 0,
    time_spent_seconds: 0,
    session_questions: [
      { id: 10, selected_option_id: null, is_skipped: false, is_bookmarked: false, time_spent_seconds: 0, is_correct: null },
    ],
  }, {
    id: 55,
    answered_count: 1,
    correct_count: 0,
    wrong_count: 1,
    skipped_count: 0,
    time_spent_seconds: 25,
    session_questions: [
      { id: 10, selected_option_id: 12, is_skipped: false, is_bookmarked: true, time_spent_seconds: 25, is_correct: false },
    ],
  });

  assert.equal(merged.session_questions[0].selected_option_id, 12);
  assert.equal(merged.session_questions[0].is_bookmarked, true);
  assert.equal(merged.answered_count, 1);
  assert.equal(merged.wrong_count, 1);
  assert.equal(merged.time_spent_seconds, 25);
});

test('runtime error helpers preserve status and recovery detection', () => {
  const error = toHttpError({ status: 409, responseText: 'Conflict' }, {
    message: 'Conflict happened',
    redirect: '/login',
  });

  assert.equal(getApiErrorStatus(error), 409);
  assert.equal(getApiErrorMessage(error, 'Fallback'), 'Conflict happened');
  assert.equal(isMockSessionRecoveryError(error), true);
});

test('storage helpers support batch reads and writes with fallback storage implementations', async () => {
  const map = new Map();
  const storage = {
    async getItem(key) {
      return map.has(key) ? map.get(key) : null;
    },
    async setItem(key, value) {
      map.set(key, value);
    },
    async removeItem(key) {
      map.delete(key);
    },
  };

  await saveJsonItem('json-key', { count: 2 }, storage);
  assert.deepEqual(await loadJsonItem('json-key', { count: 0 }, storage), { count: 2 });

  await storageSetMany([['a', '1'], ['b', '2']], storage);
  assert.deepEqual(await storageGetMany(['a', 'b'], storage), [['a', '1'], ['b', '2']]);

  await storageRemoveMany(['a'], storage);
  assert.deepEqual(await storageGetMany(['a', 'b'], storage), [['a', null], ['b', '2']]);
  assert.deepEqual(getMobileViniStorageKeys('22'), {
    sessionKey: 'vertexexam.vini.session_id.22',
    messagesKey: 'vertexexam.vini.messages.22',
  });
});

test('secure token storage clears blank tokens safely', async () => {
  const state = new Map();
  const secureStore = {
    async getItemAsync(key) {
      return state.get(key) ?? null;
    },
    async setItemAsync(key, value) {
      state.set(key, value);
    },
    async deleteItemAsync(key) {
      state.delete(key);
    },
  };

  const tokenStorage = createSecureTokenStorage('vertexexam.auth.token', secureStore);
  await tokenStorage.setToken('abc123');
  assert.equal(await tokenStorage.getToken(), 'abc123');
  await tokenStorage.setToken('');
  assert.equal(await tokenStorage.getToken(), '');
});
