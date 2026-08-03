function applyOptimisticMockAnswer(attempt, answerId, payload = {}) {
  if (!attempt?.answers?.length) {
    return attempt;
  }

  const answers = attempt.answers.map((answer) => {
    if (answer.id !== answerId) {
      return answer;
    }

    const hasSelection = Object.prototype.hasOwnProperty.call(payload, 'selected_option_id');
    const hasReview = Object.prototype.hasOwnProperty.call(payload, 'mark_for_review');
    const hasBookmark = Object.prototype.hasOwnProperty.call(payload, 'bookmark');
    const hasTime = Object.prototype.hasOwnProperty.call(payload, 'time_spent_seconds');
    const hasSwitchCount = Object.prototype.hasOwnProperty.call(payload, 'option_switch_count');
    const hasAnswerChanged = Object.prototype.hasOwnProperty.call(payload, 'final_answer_changed');
    const hasRevisited = Object.prototype.hasOwnProperty.call(payload, 'was_revisited');

    return {
      ...answer,
      selected_option_id: hasSelection ? payload.selected_option_id ?? null : answer.selected_option_id,
      is_marked_for_review: hasReview ? Boolean(payload.mark_for_review) : answer.is_marked_for_review,
      is_bookmarked: hasBookmark ? Boolean(payload.bookmark) : answer.is_bookmarked,
      time_spent_seconds: hasTime ? Number(payload.time_spent_seconds || 0) : answer.time_spent_seconds,
      option_switch_count: hasSwitchCount ? Number(payload.option_switch_count || 0) : answer.option_switch_count,
      final_answer_changed: hasAnswerChanged ? Boolean(payload.final_answer_changed) : answer.final_answer_changed,
      was_revisited: hasRevisited ? Boolean(payload.was_revisited) : answer.was_revisited,
    };
  });

  return {
    ...attempt,
    answers,
    time_spent_seconds: answers.reduce((sum, answer) => sum + Number(answer.time_spent_seconds || 0), 0),
  };
}

function mergeMockAttemptSnapshot(serverAttempt, currentAttempt) {
  if (!serverAttempt?.answers?.length || !currentAttempt?.answers?.length) {
    return serverAttempt;
  }

  const localAnswers = new Map(currentAttempt.answers.map((answer) => [answer.id, answer]));

  return {
    ...serverAttempt,
    answers: serverAttempt.answers.map((answer) => {
      const local = localAnswers.get(answer.id);

      return local ? {
        ...answer,
        selected_option_id: local.selected_option_id,
        is_marked_for_review: local.is_marked_for_review,
        is_bookmarked: local.is_bookmarked,
        time_spent_seconds: local.time_spent_seconds,
        option_switch_count: local.option_switch_count,
        final_answer_changed: local.final_answer_changed,
        was_revisited: local.was_revisited,
      } : answer;
    }),
    time_spent_seconds: currentAttempt.time_spent_seconds ?? serverAttempt.time_spent_seconds,
  };
}

function applyMockAnswerDelta(attempt, payload = {}) {
  if (!attempt?.answers?.length || !payload?.answer) {
    return attempt;
  }

  const nextAnswers = attempt.answers.map((answer) => (
    answer.id === payload.answer.id
      ? {
          ...answer,
          selected_option_id: payload.answer.selected_option_id ?? null,
          is_marked_for_review: Boolean(payload.answer.is_marked_for_review),
          is_bookmarked: Boolean(payload.answer.is_bookmarked),
          time_spent_seconds: Number(payload.answer.time_spent_seconds || 0),
          option_switch_count: Number(payload.answer.option_switch_count || 0),
          final_answer_changed: Boolean(payload.answer.final_answer_changed),
          changed_answer_corrected: Boolean(payload.answer.changed_answer_corrected),
          was_revisited: Boolean(payload.answer.was_revisited),
          version: Number(payload.answer.version || answer.version || 0),
          updated_at: payload.answer.updated_at || answer.updated_at || null,
        }
      : answer
  ));

  return {
    ...attempt,
    status: payload?.attempt?.status || attempt.status,
    elapsed_seconds: Number(payload?.attempt?.elapsed_seconds ?? attempt.elapsed_seconds ?? 0),
    time_remaining_seconds: Number(payload?.attempt?.time_remaining_seconds ?? attempt.time_remaining_seconds ?? 0),
    answers: nextAnswers,
    time_spent_seconds: nextAnswers.reduce((sum, answer) => sum + Number(answer.time_spent_seconds || 0), 0),
  };
}

function replayPendingMockAttempt(attempt, operations = []) {
  if (!attempt || !Array.isArray(operations) || !operations.length) {
    return attempt;
  }

  return operations.reduce(
    (current, operation) => applyOptimisticMockAnswer(current, operation.answer_id, operation.payload || {}),
    attempt,
  );
}

function shouldKeepAwakeForMockAttempt({
  visible = false,
  mode = 'live',
  appState = 'active',
  attempt = null,
} = {}) {
  if (!visible || appState !== 'active' || mode !== 'live' || !attempt) {
    return false;
  }

  if (`${attempt?.status || ''}`.trim() !== 'in_progress') {
    return false;
  }

  return Number(attempt?.time_remaining_seconds || attempt?.duration_seconds || 0) > 0;
}

module.exports = {
  applyMockAnswerDelta,
  applyOptimisticMockAnswer,
  mergeMockAttemptSnapshot,
  replayPendingMockAttempt,
  shouldKeepAwakeForMockAttempt,
};
