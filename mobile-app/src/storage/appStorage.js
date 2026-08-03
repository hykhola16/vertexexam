let AsyncStorage = null;
let SecureStore = null;

try {
  AsyncStorage = require('@react-native-async-storage/async-storage');
} catch {
  AsyncStorage = null;
}

try {
  SecureStore = require('expo-secure-store');
} catch {
  SecureStore = null;
}

const resolvedAsyncStorage = AsyncStorage?.default || AsyncStorage;
const resolvedSecureStore = SecureStore?.default || SecureStore;

function getMobileViniStorageKeys(userId) {
  const normalizedUserId = String(userId || '').trim();

  return {
    sessionKey: `vertexexam.vini.session_id.${normalizedUserId}`,
    messagesKey: `vertexexam.vini.messages.${normalizedUserId}`,
  };
}

async function storageGetMany(keys, storageClient = resolvedAsyncStorage) {
  if (!storageClient || !Array.isArray(keys) || !keys.length) {
    return [];
  }

  if (typeof storageClient.multiGet === 'function') {
    return storageClient.multiGet(keys);
  }

  if (typeof storageClient.getMany === 'function') {
    const values = await storageClient.getMany(keys);
    return keys.map((key) => [key, values?.[key] ?? null]);
  }

  if (typeof storageClient.getItem === 'function') {
    return Promise.all(keys.map(async (key) => [key, await storageClient.getItem(key)]));
  }

  return [];
}

async function storageSetMany(entries, storageClient = resolvedAsyncStorage) {
  if (!storageClient || !Array.isArray(entries) || !entries.length) {
    return;
  }

  if (typeof storageClient.multiSet === 'function') {
    await storageClient.multiSet(entries);
    return;
  }

  if (typeof storageClient.setMany === 'function') {
    await storageClient.setMany(Object.fromEntries(entries));
    return;
  }

  if (typeof storageClient.setItem === 'function') {
    await Promise.all(entries.map(([key, value]) => storageClient.setItem(key, value)));
  }
}

async function storageRemoveMany(keys, storageClient = resolvedAsyncStorage) {
  if (!storageClient || !Array.isArray(keys) || !keys.length) {
    return;
  }

  if (typeof storageClient.multiRemove === 'function') {
    await storageClient.multiRemove(keys);
    return;
  }

  if (typeof storageClient.removeMany === 'function') {
    await storageClient.removeMany(keys);
    return;
  }

  if (typeof storageClient.removeItem === 'function') {
    await Promise.all(keys.map((key) => storageClient.removeItem(key)));
  }
}

async function loadJsonItem(key, fallbackValue, storageClient = resolvedAsyncStorage) {
  if (!storageClient || typeof storageClient.getItem !== 'function') {
    return fallbackValue;
  }

  try {
    const raw = await storageClient.getItem(key);
    return raw ? JSON.parse(raw) : fallbackValue;
  } catch {
    return fallbackValue;
  }
}

async function saveJsonItem(key, value, storageClient = resolvedAsyncStorage) {
  if (!storageClient || typeof storageClient.setItem !== 'function') {
    return;
  }

  try {
    await storageClient.setItem(key, JSON.stringify(value));
  } catch {
  }
}

function createSecureTokenStorage(storageKey, secureStoreClient = resolvedSecureStore) {
  return {
    async getToken() {
      if (!secureStoreClient || typeof secureStoreClient.getItemAsync !== 'function') {
        return '';
      }

      try {
        return `${await secureStoreClient.getItemAsync(storageKey) || ''}`.trim();
      } catch {
        return '';
      }
    },

    async setToken(token) {
      if (!secureStoreClient || typeof secureStoreClient.setItemAsync !== 'function') {
        return;
      }

      const normalizedToken = `${token || ''}`.trim();
      if (!normalizedToken) {
        await this.clearToken();
        return;
      }

      try {
        await secureStoreClient.setItemAsync(storageKey, normalizedToken);
      } catch {
      }
    },

    async clearToken() {
      if (!secureStoreClient || typeof secureStoreClient.deleteItemAsync !== 'function') {
        return;
      }

      try {
        await secureStoreClient.deleteItemAsync(storageKey);
      } catch {
      }
    },
  };
}

module.exports = {
  createSecureTokenStorage,
  getMobileViniStorageKeys,
  loadJsonItem,
  resolvedAsyncStorage,
  resolvedSecureStore,
  saveJsonItem,
  storageGetMany,
  storageRemoveMany,
  storageSetMany,
};
