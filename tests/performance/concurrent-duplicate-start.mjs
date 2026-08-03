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
const practiceMode = String(process.env.VERTEXEXAM_PRACTICE_MODE || 'practice').trim();
const examId = Number(process.env.VERTEXEXAM_EXAM_ID || 0);
const sharedRequestId = createUuid();

if (examId <= 0) {
    throw new Error('VERTEXEXAM_EXAM_ID must be set for duplicate start testing.');
}

assertSafeTarget(baseUrl);

const createPracticeSession = () => timedFetch(`${baseUrl}/api/v2/practice-sessions`, {
    method: 'POST',
    headers: jsonHeaders({
        ...authHeaders(),
        'X-Request-ID': sharedRequestId,
    }),
    body: JSON.stringify({
        exam_id: examId,
        mode: practiceMode,
        question_count: Number(process.env.VERTEXEXAM_QUESTION_COUNT || 20),
        client_request_id: sharedRequestId,
    }),
});

const [first, second] = await Promise.all([
    createPracticeSession(),
    createPracticeSession(),
]);

const firstPayload = parseJsonBody(first.bodyText);
const secondPayload = parseJsonBody(second.bodyText);

printSummary('concurrent-duplicate-start', {
    sharedRequestId,
    firstStatus: first.response.status,
    secondStatus: second.response.status,
    firstBodyBytes: first.bodyBytes,
    secondBodyBytes: second.bodyBytes,
    firstSessionId: firstPayload?.id ?? null,
    secondSessionId: secondPayload?.id ?? null,
    sameSession: (firstPayload?.id ?? null) === (secondPayload?.id ?? null),
});
