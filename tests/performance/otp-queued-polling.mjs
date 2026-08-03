import {
    assertSafeTarget,
    createUuid,
    jsonHeaders,
    parseJsonBody,
    printSummary,
    resolveBaseUrl,
    timedFetch,
} from './_helpers.mjs';

const baseUrl = resolveBaseUrl();
assertSafeTarget(baseUrl);

const registerResult = await timedFetch(`${baseUrl}/api/v2/mobile/register`, {
    method: 'POST',
    headers: jsonHeaders({
        'X-Request-ID': createUuid(),
    }),
    body: JSON.stringify({
        name: process.env.VERTEXEXAM_TEST_NAME || 'Perf Test Student',
        email: process.env.VERTEXEXAM_TEST_EMAIL || `perf-${Date.now()}@example.test`,
        country_code: process.env.VERTEXEXAM_TEST_COUNTRY_CODE || '+91',
        phone: process.env.VERTEXEXAM_TEST_PHONE || '9999999999',
        selected_exam_id: Number(process.env.VERTEXEXAM_TEST_EXAM_ID || 0),
        password: process.env.VERTEXEXAM_TEST_PASSWORD || 'Password@123',
        password_confirmation: process.env.VERTEXEXAM_TEST_PASSWORD || 'Password@123',
        accepted_legal: true,
        referral_code: process.env.VERTEXEXAM_TEST_REFERRAL_CODE || '',
    }),
});

const registerPayload = parseJsonBody(registerResult.bodyText);
const verificationToken = registerPayload?.verification?.verification_token ?? null;

if (!verificationToken) {
    printSummary('otp-queued-polling', {
        registerStatus: registerResult.response.status,
        registerBodyBytes: registerResult.bodyBytes,
        registerDurationMs: registerResult.durationMs,
        verificationToken: null,
    });
    process.exit(0);
}

const statusResult = await timedFetch(`${baseUrl}/api/v2/mobile/register/${verificationToken}/delivery-status`, {
    headers: jsonHeaders(),
});
const statusPayload = parseJsonBody(statusResult.bodyText);

printSummary('otp-queued-polling', {
    registerStatus: registerResult.response.status,
    registerBodyBytes: registerResult.bodyBytes,
    registerDurationMs: registerResult.durationMs,
    verificationToken,
    deliveryStatusHttp: statusResult.response.status,
    deliveryStatus: statusPayload?.status ?? null,
    provider: statusPayload?.verification?.otp_channel ?? null,
});
