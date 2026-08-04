const React = require('react');
const NetInfo = require('@react-native-community/netinfo').default || require('@react-native-community/netinfo');
const { AppState } = require('react-native');
const {
  ANSWER_SYNC_ERROR_CODES,
  ANSWER_SYNC_KINDS,
  ANSWER_SYNC_STATES,
  buildAnswerResourceKey,
  createEmptyAnswerOutbox,
} = require('./constants');
const { flushAnswerOutbox } = require('./answerSyncEngine');
const { createOutboxStorage } = require('./outboxStorage');
const {
  getOperationsForResource,
  getPendingOperations,
  hasPendingOperations,
  normalizeOutboxSnapshot,
  upsertOperation,
} = require('./outboxReducer');

function deriveResourceSyncState(snapshot = {}, kind, resourceId) {
  const operations = getOperationsForResource(snapshot, kind, resourceId);

  if (!operations.length) {
    return {
      state: 'saved',
      label: 'Saved',
      retryable: false,
      blocking: false,
    };
  }

  if (operations.some((operation) => operation.status === ANSWER_SYNC_STATES.FAILED)) {
    if (operations.some((operation) => operation.last_error_code === ANSWER_SYNC_ERROR_CODES.DEVICE_PERSIST_FAILED)) {
      return {
        state: 'failed',
        label: 'Answer could not be saved on device',
        retryable: false,
        blocking: true,
      };
    }

    return {
      state: 'failed',
      label: 'Sync failed - tap to retry',
      retryable: true,
      blocking: true,
    };
  }

  if (operations.some((operation) => operation.last_error_code === ANSWER_SYNC_ERROR_CODES.OFFLINE || operation.last_error_code === ANSWER_SYNC_ERROR_CODES.TIMEOUT || operation.last_error_code === ANSWER_SYNC_ERROR_CODES.DNS_OR_CONNECTION)) {
    return {
      state: 'offline_saved',
      label: 'Offline - saved on device',
      retryable: false,
      blocking: true,
    };
  }

  if (operations.some((operation) => operation.status === ANSWER_SYNC_STATES.SYNCING)) {
    return {
      state: 'saving',
      label: 'Saving...',
      retryable: false,
      blocking: true,
    };
  }

  return {
    state: 'saving',
    label: 'Saving...',
    retryable: false,
    blocking: true,
  };
}

function useAnswerSync({
  userId = '',
  storageClient = null,
  sendOperation,
  applyServerDelta,
  createOperationId,
  isOnline = async () => true,
} = {}) {
  const storage = React.useMemo(() => createOutboxStorage(storageClient), [storageClient]);
  const normalizedUserId = String(userId || '').trim();
  const [snapshot, setSnapshot] = React.useState(createEmptyAnswerOutbox());
  const [hydrated, setHydrated] = React.useState(false);
  const snapshotRef = React.useRef(snapshot);
  const flushQueueRef = React.useRef(Promise.resolve());
  const storageRef = React.useRef(storage);

  React.useEffect(() => {
    snapshotRef.current = snapshot;
  }, [snapshot]);

  React.useEffect(() => {
    storageRef.current = storage;
  }, [storage]);

  React.useEffect(() => {
    let active = true;

    if (!normalizedUserId) {
      setSnapshot(createEmptyAnswerOutbox());
      setHydrated(true);
      return () => {
        active = false;
      };
    }

    setHydrated(false);

    storage.loadUserOutbox(normalizedUserId)
      .then((loaded) => {
        if (!active) {
          return;
        }

        setSnapshot(normalizeOutboxSnapshot(loaded));
        setHydrated(true);
      })
      .catch(() => {
        if (!active) {
          return;
        }

        setSnapshot(createEmptyAnswerOutbox());
        setHydrated(true);
      });

    return () => {
      active = false;
    };
  }, [normalizedUserId, storage]);

  React.useEffect(() => {
    if (!hydrated || !normalizedUserId) {
      return;
    }

    storage.saveUserOutbox(normalizedUserId, snapshot).catch(() => null);
  }, [hydrated, normalizedUserId, snapshot, storage]);

  const flushOperations = React.useMemo(() => (
    (filter = null) => {
      flushQueueRef.current = flushQueueRef.current
        .catch(() => null)
        .then(async () => {
          if (!normalizedUserId || !hydrated) {
            return {
              snapshot: snapshotRef.current,
              stopReason: null,
              processedOperationIds: [],
            };
          }

          const result = await flushAnswerOutbox(snapshotRef.current, {
            filter,
            isOnline,
            sendOperation,
            createOperationId,
            onSnapshot(nextSnapshot) {
              snapshotRef.current = nextSnapshot;
              setSnapshot(nextSnapshot);
            },
            onApplyAuthoritative(operation, payload) {
              if (typeof applyServerDelta === 'function') {
                return applyServerDelta(operation, payload);
              }

              return null;
            },
          });

          snapshotRef.current = result.snapshot;
          setSnapshot(result.snapshot);

          return result;
        });

      return flushQueueRef.current;
    }
  ), [applyServerDelta, createOperationId, hydrated, isOnline, normalizedUserId, sendOperation]);

  React.useEffect(() => {
    if (!normalizedUserId || !hydrated || !hasPendingOperations(snapshot)) {
      return undefined;
    }

    const unsubscribe = NetInfo?.addEventListener?.((state) => {
      const online = Boolean(state?.isConnected) && state?.isInternetReachable !== false;

      if (online) {
        flushOperations();
      }
    });

    return () => {
      if (typeof unsubscribe === 'function') {
        unsubscribe();
      }
    };
  }, [flushOperations, hydrated, normalizedUserId, snapshot]);

  React.useEffect(() => {
    if (!normalizedUserId || !hydrated || !hasPendingOperations(snapshot)) {
      return undefined;
    }

    const subscription = AppState.addEventListener('change', (nextState) => {
      if (nextState === 'active') {
        flushOperations();
      }
    });

    return () => subscription.remove();
  }, [flushOperations, hydrated, normalizedUserId, snapshot]);

  React.useEffect(() => {
    if (normalizedUserId && hydrated && hasPendingOperations(snapshot)) {
      flushOperations();
    }
  }, [flushOperations, hydrated, normalizedUserId]);

  const enqueueOperation = React.useMemo(() => (
    async (operation) => {
      const now = new Date().toISOString();
      const operationId = operation?.operation_id || createOperationId(operation?.kind === ANSWER_SYNC_KINDS.MOCK_ANSWER ? 'mock-answer' : 'practice-answer');
      const nextSnapshot = upsertOperation(snapshotRef.current, {
        ...operation,
        operation_id: operationId,
        created_at: operation?.created_at || now,
        updated_at: now,
        retry_count: 0,
        last_error_code: null,
        status: ANSWER_SYNC_STATES.PENDING,
      });

      try {
        if (normalizedUserId) {
          await storageRef.current.saveUserOutbox(normalizedUserId, nextSnapshot);
        }
      } catch {
        const failedSnapshot = patchOperation(nextSnapshot, operationId, {
          status: ANSWER_SYNC_STATES.FAILED,
          last_error_code: ANSWER_SYNC_ERROR_CODES.DEVICE_PERSIST_FAILED,
          updated_at: new Date().toISOString(),
        });

        snapshotRef.current = failedSnapshot;
        setSnapshot(failedSnapshot);

        return {
          ok: false,
          operation_id: operationId,
          snapshot: failedSnapshot,
          error_code: ANSWER_SYNC_ERROR_CODES.DEVICE_PERSIST_FAILED,
        };
      }

      snapshotRef.current = nextSnapshot;
      setSnapshot(nextSnapshot);

      flushOperations({
        kind: operation.kind,
        resourceId: operation.resource_id,
      }).catch(() => null);

      return {
        ok: true,
        operation_id: operationId,
        snapshot: nextSnapshot,
      };
    }
  ), [createOperationId, flushOperations, normalizedUserId]);

  function getPendingResourceOperations(kind, resourceId) {
    return getOperationsForResource(snapshotRef.current, kind, resourceId);
  }

  function applyPendingToResource(kind, resourceId, baseResource, applyOperation) {
    if (!baseResource || typeof applyOperation !== 'function') {
      return baseResource;
    }

    return getPendingResourceOperations(kind, resourceId)
      .reduce((current, operation) => applyOperation(current, operation), baseResource);
  }

  function clearUserOutbox(targetUserId = normalizedUserId) {
    const normalizedTargetUserId = String(targetUserId || '').trim();

    if (!normalizedTargetUserId) {
      return Promise.resolve();
    }

    if (normalizedTargetUserId === normalizedUserId) {
      snapshotRef.current = createEmptyAnswerOutbox();
      setSnapshot(createEmptyAnswerOutbox());
    }

    return storageRef.current.clearUserOutbox(normalizedTargetUserId);
  }

  function getResourceSyncState(kind, resourceId) {
    return deriveResourceSyncState(snapshotRef.current, kind, resourceId);
  }

  return {
    hydrated,
    snapshot,
    pendingCount: getPendingOperations(snapshot).length,
    enqueueOperation,
    flushAll: () => flushOperations(),
    flushResource: (kind, resourceId) => flushOperations({ kind, resourceId }),
    hasPendingOperations: () => hasPendingOperations(snapshotRef.current),
    hasPendingResource: (kind, resourceId) => getOperationsForResource(snapshotRef.current, kind, resourceId).length > 0,
    getPendingResourceOperations,
    applyPendingToResource,
    getResourceSyncState,
    clearUserOutbox,
    resourceStatusKey: buildAnswerResourceKey,
  };
}

module.exports = {
  deriveResourceSyncState,
  useAnswerSync,
};
