# Performance Scripts

These scripts are for non-production validation only.

## Safety rule

They refuse to run against known production hosts unless `ALLOW_PRODUCTION_LOAD_TESTS=1` is set after explicit approval.

## Required environment

- `VERTEXEXAM_BASE_URL`
- `VERTEXEXAM_BEARER_TOKEN` for authenticated student endpoints
- Flow-specific IDs such as `VERTEXEXAM_MOCK_TEST_ID`, `VERTEXEXAM_MOCK_ATTEMPT_ID`, `VERTEXEXAM_MOCK_ANSWER_ID`, and `VERTEXEXAM_TEST_EXAM_ID`

## Scripts

- `node tests/performance/shell-bootstrap.mjs`
- `node tests/performance/mock-start-100q.mjs`
- `node tests/performance/answer-delta-latency.mjs`
- `node tests/performance/concurrent-duplicate-start.mjs`
- `node tests/performance/otp-queued-polling.mjs`

Each script prints a compact JSON summary with HTTP status, latency, and response-size details that can be copied into release audits.
