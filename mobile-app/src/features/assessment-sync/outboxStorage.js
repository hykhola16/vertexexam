const {
  buildAnswerOutboxStorageKey,
  createEmptyAnswerOutbox,
} = require('./constants');
const {
  normalizeOutboxSnapshot,
} = require('./outboxReducer');

function createOutboxStorage(asyncStorageClient) {
  async function readRaw(key) {
    if (!asyncStorageClient || typeof asyncStorageClient.getItem !== 'function') {
      return '';
    }

    try {
      return `${await asyncStorageClient.getItem(key) || ''}`;
    } catch {
      return '';
    }
  }

  async function writeRaw(key, value) {
    if (!asyncStorageClient || typeof asyncStorageClient.setItem !== 'function') {
      return;
    }

    try {
      await asyncStorageClient.setItem(key, value);
    } catch {
    }
  }

  async function removeRaw(key) {
    if (!asyncStorageClient || typeof asyncStorageClient.removeItem !== 'function') {
      return;
    }

    try {
      await asyncStorageClient.removeItem(key);
    } catch {
    }
  }

  return {
    async loadUserOutbox(userId) {
      const storageKey = buildAnswerOutboxStorageKey(userId);
      const raw = await readRaw(storageKey);

      if (!raw) {
        return createEmptyAnswerOutbox();
      }

      try {
        const parsed = JSON.parse(raw);
        const normalized = normalizeOutboxSnapshot(parsed);

        return {
          operations: normalized.operations.map((operation) => ({
            ...operation,
            status: operation.status === 'syncing' ? 'pending' : operation.status,
          })),
        };
      } catch {
        return createEmptyAnswerOutbox();
      }
    },

    async saveUserOutbox(userId, snapshot) {
      const storageKey = buildAnswerOutboxStorageKey(userId);
      const normalized = normalizeOutboxSnapshot(snapshot);

      await writeRaw(storageKey, JSON.stringify(normalized));
    },

    async clearUserOutbox(userId) {
      const storageKey = buildAnswerOutboxStorageKey(userId);
      await removeRaw(storageKey);
    },
  };
}

module.exports = {
  createOutboxStorage,
};
