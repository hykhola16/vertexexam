import {
    assertSafeTarget,
    authHeaders,
    createUuid,
    jsonHeaders,
    parseJsonBody,
    printSummary,
    resolveBaseUrl,
    timedFetch,
} from './_helpers.mjs';

const baseUrl = resolveBaseUrl();
const mockAttemptId = Number(process.env.VERTEXEXAM_MOCK_ATTEMPT_ID || 0);
const answerId = Number(process.env.VERTEXEXAM_MOCK_ANSWER_ID || 0);
const expectedVersion = Number(process.env.VERTEXEXAM_EXPECTED_VERSION || 0);

if (mockAttemptId <= 0 || answerId <= 0) {
    throw new Error('VERTEXEXAM_MOCK_ATTEMPT_ID and VERTEXEXAM_MOCK_ANSWER_ID are required.');
}

assertSafeTarget(baseUrl);

const result = await timedFetch(`${baseUrl}/api/v2/mock-attempts/${mockAttemptId}/answer`, {
    method: 'POST',
    headers: jsonHeaders({
        ...authHeaders(),
        'X-Request-ID': createUuid(),
    }),
    body: JSON.stringify({
        answer_id: answerId,
        selected_option_id: String(process.env.VERTEXEXAM_SELECTED_OPTION_ID || '1'),
        bookmark: false,
        mark_for_review: false,
        time_spent_seconds: Number(process.env.VERTEXEXAM_TIME_SPENT_SECONDS || 12),
        option_switch_count: Number(process.env.VERTEXEXAM_OPTION_SWITCH_COUNT || 0),
        final_answer_changed: false,
        was_revisited: false,
        operation_id: createUuid(),
        expected_version: expectedVersion,
    }),
});

const payload = parseJsonBody(result.bodyText);

printSummary('answer-delta-latency', {
    status: result.response.status,
    durationMs: result.durationMs,
    bodyBytes: result.bodyBytes,
    returnedVersion: payload?.answer?.version ?? null,
    returnedStatus: payload?.attempt?.status ?? null,
});
