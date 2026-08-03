function applyOptimisticPracticeAnswer(session, sessionQuestionId, payload = {}) {
  if (!session?.session_questions?.length) {
    return session;
  }

  const sessionQuestions = session.session_questions.map((sessionQuestion) => {
    if (sessionQuestion.id !== sessionQuestionId) {
      return sessionQuestion;
    }

    const hasSelection = Object.prototype.hasOwnProperty.call(payload, 'selected_option_id');
    const hasSkip = Object.prototype.hasOwnProperty.call(payload, 'is_skipped');
    const hasBookmark = Object.prototype.hasOwnProperty.call(payload, 'bookmark');
    const hasTime = Object.prototype.hasOwnProperty.call(payload, 'time_spent_seconds');
    const selectedOptionId = hasSelection ? payload.selected_option_id ?? null : sessionQuestion.selected_option_id;
    const isSkipped = hasSkip ? Boolean(payload.is_skipped) : sessionQuestion.is_skipped;
    const matchedOption = selectedOptionId === null
      ? null
      : sessionQuestion.question?.options?.find((option) => String(option.id) === String(selectedOptionId));
    const isCorrect = isSkipped
      ? null
      : (selectedOptionId === null ? sessionQuestion.is_correct : Boolean(matchedOption?.is_correct));

    return {
      ...sessionQuestion,
      selected_option_id: selectedOptionId,
      is_skipped: isSkipped,
      is_bookmarked: hasBookmark ? Boolean(payload.bookmark) : sessionQuestion.is_bookmarked,
      time_spent_seconds: hasTime ? Number(payload.time_spent_seconds || 0) : sessionQuestion.time_spent_seconds,
      is_correct: isCorrect,
    };
  });

  const answeredCount = sessionQuestions.filter((item) => item.is_correct !== null).length;
  const correctCount = sessionQuestions.filter((item) => item.is_correct === true).length;
  const wrongCount = sessionQuestions.filter((item) => item.is_correct === false).length;
  const skippedCount = sessionQuestions.filter((item) => item.is_skipped).length;

  return {
    ...session,
    session_questions: sessionQuestions,
    answered_count: answeredCount,
    correct_count: correctCount,
    wrong_count: wrongCount,
    skipped_count: skippedCount,
    time_spent_seconds: sessionQuestions.reduce((sum, item) => sum + Number(item.time_spent_seconds || 0), 0),
  };
}

function mergePracticeSessionSnapshot(serverSession, currentSession) {
  if (!serverSession?.session_questions?.length || !currentSession?.session_questions?.length) {
    return serverSession;
  }

  const localQuestions = new Map(currentSession.session_questions.map((item) => [item.id, item]));

  return {
    ...serverSession,
    session_questions: serverSession.session_questions.map((item) => {
      const local = localQuestions.get(item.id);

      return local ? {
        ...item,
        selected_option_id: local.selected_option_id,
        is_skipped: local.is_skipped,
        is_bookmarked: local.is_bookmarked,
        time_spent_seconds: local.time_spent_seconds,
        is_correct: local.is_correct,
      } : item;
    }),
    answered_count: currentSession.answered_count ?? serverSession.answered_count,
    correct_count: currentSession.correct_count ?? serverSession.correct_count,
    wrong_count: currentSession.wrong_count ?? serverSession.wrong_count,
    skipped_count: currentSession.skipped_count ?? serverSession.skipped_count,
    time_spent_seconds: currentSession.time_spent_seconds ?? serverSession.time_spent_seconds,
  };
}

function applyPracticeAnswerDelta(session, payload = {}) {
  if (!session?.session_questions?.length || !payload?.question) {
    return session;
  }

  return {
    ...session,
    status: payload?.session?.status || session.status,
    answered_count: Number(payload?.session?.answered_count ?? session.answered_count ?? 0),
    correct_count: Number(payload?.session?.correct_count ?? session.correct_count ?? 0),
    wrong_count: Number(payload?.session?.wrong_count ?? session.wrong_count ?? 0),
    skipped_count: Number(payload?.session?.skipped_count ?? session.skipped_count ?? 0),
    time_spent_seconds: Number(payload?.session?.time_spent_seconds ?? session.time_spent_seconds ?? 0),
    session_questions: session.session_questions.map((sessionQuestion) => (
      sessionQuestion.id === payload.question.id
        ? {
            ...sessionQuestion,
            selected_option_id: payload.question.selected_option_id ?? null,
            is_correct: payload.question.is_correct,
            is_skipped: Boolean(payload.question.is_skipped),
            is_bookmarked: Boolean(payload.question.is_bookmarked),
            time_spent_seconds: Number(payload.question.time_spent_seconds || 0),
            version: Number(payload.question.version || sessionQuestion.version || 0),
            updated_at: payload.question.updated_at || sessionQuestion.updated_at || null,
          }
        : sessionQuestion
    )),
  };
}

function replayPendingPracticeSession(session, operations = []) {
  if (!session || !Array.isArray(operations) || !operations.length) {
    return session;
  }

  return operations.reduce(
    (current, operation) => applyOptimisticPracticeAnswer(current, operation.answer_id, operation.payload || {}),
    session,
  );
}

module.exports = {
  applyOptimisticPracticeAnswer,
  applyPracticeAnswerDelta,
  mergePracticeSessionSnapshot,
  replayPendingPracticeSession,
};
