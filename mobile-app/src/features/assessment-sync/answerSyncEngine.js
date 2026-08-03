const {
  ANSWER_SYNC_ERROR_CODES,
  ANSWER_SYNC_KINDS,
  ANSWER_SYNC_STATES,
} = require('./constants');
const {
  cloneOutboxSnapshot,
  getPendingOperations,
  patchOperation,
  removeOperation,
  replaceOperation,
} = require('./outboxReducer');

function extractErrorCode(error = {}) {
  const explicitCode = `${error?.code || error?.payload?.code || ''}`.trim();

  if (explicitCode) {
    return explicitCode;
  }

  const status = Number(error?.status || 0);
  if (status === 401) {
    return ANSWER_SYNC_ERROR_CODES.AUTH;
  }

  if (status === 422) {
    return ANSWER_SYNC_ERROR_CODES.VALIDATION;
  }

  if (status === 409) {
    return ANSWER_SYNC_ERROR_CODES.CONFLICT;
  }

  return ANSWER_SYNC_ERROR_CODES.UNKNOWN;
}

function operationMatchesFilter(operation, filter = null) {
  if (!filter) {
    return true;
  }

  if (filter.kind && operation.kind !== filter.kind) {
    return false;
  }

  if (filter.resourceId && Number(operation.resource_id) !== Number(filter.resourceId)) {
    return false;
  }

  return true;
}

function buildComparableShape(kind, source = {}) {
  if (kind === ANSWER_SYNC_KINDS.MOCK_ANSWER) {
    const answer = source.answer || source;

    return {
      selected_option_id: answer?.selected_option_id ?? null,
      mark_for_review: Boolean(answer?.is_marked_for_review ?? source?.mark_for_review),
      bookmark: Boolean(answer?.is_bookmarked ?? source?.bookmark),
      time_spent_seconds: Number(answer?.time_spent_seconds || 0),
      final_answer_changed: Boolean(answer?.final_answer_changed ?? source?.final_answer_changed),
      was_revisited: Boolean(answer?.was_revisited ?? source?.was_revisited),
    };
  }

  const question = source.question || source;

  return {
    selected_option_id: question?.selected_option_id ?? null,
    is_skipped: Boolean(question?.is_skipped ?? source?.is_skipped),
    bookmark: Boolean(question?.is_bookmarked ?? source?.bookmark),
    time_spent_seconds: Number(question?.time_spent_seconds || 0),
  };
}

function operationStillDiffersFromAuthoritative(operation, authoritativePayload = {}) {
  const desired = buildComparableShape(operation.kind, operation.payload);
  const current = buildComparableShape(operation.kind, authoritativePayload);

  return Object.keys(desired).some((key) => desired[key] !== current[key]);
}

function isTerminalConflict(error = {}) {
  const code = extractErrorCode(error);

  return [
    'ATTEMPT_ALREADY_SUBMITTED',
    'SESSION_ALREADY_COMPLETED',
  ].includes(code);
}

async function flushAnswerOutbox(snapshot = {}, options = {}) {
  const {
    filter = null,
    isOnline = async () => true,
    sendOperation,
    createOperationId,
    onSnapshot = null,
    onApplyAuthoritative = null,
  } = options;

  if (typeof sendOperation !== 'function') {
    throw new Error('sendOperation is required.');
  }

  if (typeof createOperationId !== 'function') {
    throw new Error('createOperationId is required.');
  }

  let nextSnapshot = cloneOutboxSnapshot(snapshot);
  let stopReason = null;
  const processedOperationIds = [];
  const queue = getPendingOperations(nextSnapshot).filter((operation) => operationMatchesFilter(operation, filter));

  const commitSnapshot = async (updatedSnapshot) => {
    nextSnapshot = cloneOutboxSnapshot(updatedSnapshot);

    if (typeof onSnapshot === 'function') {
      await Promise.resolve(onSnapshot(nextSnapshot));
    }
  };

  for (const queuedOperation of queue) {
    let currentOperation = getPendingOperations(nextSnapshot).find((operation) => operation.operation_id === queuedOperation.operation_id);
    if (!currentOperation) {
      continue;
    }

    if (!await isOnline()) {
      const pendingSnapshot = patchOperation(nextSnapshot, currentOperation.operation_id, {
        status: ANSWER_SYNC_STATES.PENDING,
        last_error_code: ANSWER_SYNC_ERROR_CODES.OFFLINE,
      });
      await commitSnapshot(pendingSnapshot);
      stopReason = { code: ANSWER_SYNC_ERROR_CODES.OFFLINE };
      break;
    }

    const syncingSnapshot = patchOperation(nextSnapshot, currentOperation.operation_id, {
      status: ANSWER_SYNC_STATES.SYNCING,
      last_error_code: null,
    });
    await commitSnapshot(syncingSnapshot);
    currentOperation = getPendingOperations(nextSnapshot).find((operation) => operation.operation_id === currentOperation.operation_id) || currentOperation;

    try {
      const response = await sendOperation(currentOperation);
      if (typeof onApplyAuthoritative === 'function') {
        await Promise.resolve(onApplyAuthoritative(currentOperation, response));
      }

      await commitSnapshot(removeOperation(nextSnapshot, currentOperation.operation_id));
      processedOperationIds.push(currentOperation.operation_id);
      continue;
    } catch (error) {
      const status = Number(error?.status || 0);
      const code = extractErrorCode(error);

      if (status === 409 && code === 'ANSWER_VERSION_CONFLICT') {
        if (typeof onApplyAuthoritative === 'function') {
          await Promise.resolve(onApplyAuthoritative(currentOperation, error.payload || {}));
        }

        if (!operationStillDiffersFromAuthoritative(currentOperation, error.payload || {})) {
          await commitSnapshot(removeOperation(nextSnapshot, currentOperation.operation_id));
          processedOperationIds.push(currentOperation.operation_id);
          continue;
        }

        if (Number(currentOperation.retry_count || 0) < 1) {
          const retryOperation = {
            ...currentOperation,
            operation_id: createOperationId(currentOperation.kind === ANSWER_SYNC_KINDS.MOCK_ANSWER ? 'mock-answer' : 'practice-answer'),
            expected_version: Math.max(0, Number(error?.payload?.current_version || currentOperation.expected_version || 0)),
            retry_count: Number(currentOperation.retry_count || 0) + 1,
            updated_at: new Date().toISOString(),
            status: ANSWER_SYNC_STATES.PENDING,
            last_error_code: null,
          };

          await commitSnapshot(replaceOperation(nextSnapshot, currentOperation.operation_id, retryOperation));
          currentOperation = retryOperation;

          try {
            const retryResponse = await sendOperation(currentOperation);
            if (typeof onApplyAuthoritative === 'function') {
              await Promise.resolve(onApplyAuthoritative(currentOperation, retryResponse));
            }

            await commitSnapshot(removeOperation(nextSnapshot, currentOperation.operation_id));
            processedOperationIds.push(currentOperation.operation_id);
            continue;
          } catch (retryError) {
            const retryCode = extractErrorCode(retryError);
            const retryStatus = Number(retryError?.status || 0);

            if (retryStatus === 401) {
              await commitSnapshot(patchOperation(nextSnapshot, currentOperation.operation_id, {
                status: ANSWER_SYNC_STATES.FAILED,
                last_error_code: ANSWER_SYNC_ERROR_CODES.AUTH,
              }));
              stopReason = { code: ANSWER_SYNC_ERROR_CODES.AUTH };
              break;
            }

            if (retryStatus === 409 && isTerminalConflict(retryError)) {
              if (typeof onApplyAuthoritative === 'function') {
                await Promise.resolve(onApplyAuthoritative(currentOperation, retryError.payload || {}));
              }

              await commitSnapshot(patchOperation(nextSnapshot, currentOperation.operation_id, {
                status: ANSWER_SYNC_STATES.FAILED,
                last_error_code: retryCode,
              }));
              stopReason = { code: retryCode };
              break;
            }

            if ([ANSWER_SYNC_ERROR_CODES.OFFLINE, ANSWER_SYNC_ERROR_CODES.TIMEOUT, ANSWER_SYNC_ERROR_CODES.DNS_OR_CONNECTION].includes(retryCode)) {
              await commitSnapshot(patchOperation(nextSnapshot, currentOperation.operation_id, {
                status: ANSWER_SYNC_STATES.PENDING,
                last_error_code: retryCode,
              }));
              stopReason = { code: retryCode };
              break;
            }

            await commitSnapshot(patchOperation(nextSnapshot, currentOperation.operation_id, {
              status: ANSWER_SYNC_STATES.FAILED,
              last_error_code: retryCode,
            }));
            stopReason = { code: retryCode };
            break;
          }
        }

        await commitSnapshot(patchOperation(nextSnapshot, currentOperation.operation_id, {
          status: ANSWER_SYNC_STATES.FAILED,
          last_error_code: ANSWER_SYNC_ERROR_CODES.CONFLICT,
        }));
        stopReason = { code: ANSWER_SYNC_ERROR_CODES.CONFLICT };
        break;
      }

      if (status === 401) {
        await commitSnapshot(patchOperation(nextSnapshot, currentOperation.operation_id, {
          status: ANSWER_SYNC_STATES.FAILED,
          last_error_code: ANSWER_SYNC_ERROR_CODES.AUTH,
        }));
        stopReason = { code: ANSWER_SYNC_ERROR_CODES.AUTH };
        break;
      }

      if (status === 422 || (status === 409 && isTerminalConflict(error))) {
        await commitSnapshot(patchOperation(nextSnapshot, currentOperation.operation_id, {
          status: ANSWER_SYNC_STATES.FAILED,
          last_error_code: code,
        }));
        stopReason = { code };
        break;
      }

      if ([ANSWER_SYNC_ERROR_CODES.OFFLINE, ANSWER_SYNC_ERROR_CODES.TIMEOUT, ANSWER_SYNC_ERROR_CODES.DNS_OR_CONNECTION].includes(code)) {
        await commitSnapshot(patchOperation(nextSnapshot, currentOperation.operation_id, {
          status: ANSWER_SYNC_STATES.PENDING,
          last_error_code: code,
        }));
        stopReason = { code };
        break;
      }

      await commitSnapshot(patchOperation(nextSnapshot, currentOperation.operation_id, {
        status: ANSWER_SYNC_STATES.FAILED,
        last_error_code: code,
      }));
      stopReason = { code };
      break;
    }
  }

  return {
    snapshot: nextSnapshot,
    stopReason,
    processedOperationIds,
  };
}

module.exports = {
  buildComparableShape,
  extractErrorCode,
  flushAnswerOutbox,
  operationStillDiffersFromAuthoritative,
};
