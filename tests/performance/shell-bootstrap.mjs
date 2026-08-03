import { assertSafeTarget, authHeaders, jsonHeaders, printSummary, resolveBaseUrl, timedFetch } from './_helpers.mjs';

const baseUrl = resolveBaseUrl();
assertSafeTarget(baseUrl);

const result = await timedFetch(`${baseUrl}/api/v2/student/bootstrap-shell`, {
    headers: jsonHeaders(authHeaders()),
});

printSummary('bootstrap-shell', {
    status: result.response.status,
    durationMs: result.durationMs,
    bodyBytes: result.bodyBytes,
});
