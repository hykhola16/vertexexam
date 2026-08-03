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
const mockTestId = Number(process.env.VERTEXEXAM_MOCK_TEST_ID || 0);

if (mockTestId <= 0) {
    throw new Error('VERTEXEXAM_MOCK_TEST_ID must be set to a non-zero mock test id.');
}

assertSafeTarget(baseUrl);

const result = await timedFetch(`${baseUrl}/api/v2/mock-tests/${mockTestId}/start`, {
    method: 'POST',
    headers: jsonHeaders({
        ...authHeaders(),
        'X-Request-ID': createUuid(),
    }),
    body: JSON.stringify({
        question_count: 100,
    }),
});

const payload = parseJsonBody(result.bodyText);

printSummary('mock-start-100q', {
    status: result.response.status,
    durationMs: result.durationMs,
    bodyBytes: result.bodyBytes,
    attemptId: payload?.id ?? null,
    answerCount: Array.isArray(payload?.answers) ? payload.answers.length : null,
});
