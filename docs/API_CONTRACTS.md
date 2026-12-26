# API Contracts v1 — schema-level foundation

Base: `https://vertexexam.in/api/v1` production; HTTPS mandatory. Local: `http://localhost:8000/api/v1`. All endpoints except GET system health below are **proposals for later parts**, not implemented in this ZIP.

## Request/response conventions

- JSON UTF-8, snake_case API fields; E.164 phone numbers. Dates remain ISO 8601 UTC on the wire; user-facing displays and date filters use Asia/Kolkata (IST).
- `Accept: application/json`, `X-Request-Id: <UUID>`, `Idempotency-Key` for start/submit/pay/resend actions.
- Auth token `Authorization: Bearer <token>` or browser secure HttpOnly session depending client. Never expose bearer token to logs.
- Success `{ "data": {...}, "meta": {"api_version":"v1", "request_id":"..."} }`.
- Validation errors `{ "error": {"code":"validation_failed", "message":"...", "fields":{"phone":["..."]}}, "meta":{"request_id":"..."} }` with appropriate HTTP codes.
- 401 unauthenticated; 403 unauthorized/entitlement; 404 no resource; 409 stale/state conflict; 422 validation; 429 rate limited; 5xx service errors. Retry-After where relevant.
- Version APIs (`v1`) without committing client to internal database representation; clients tolerate optional fields.

## Identity & profile (Part 03)

| Verb | Path | Data / idempotency |
|---|---|---|
| POST | `/auth/register/start` | name, whatsapp_phone, optional email, password, exams; returns queued challenge |
| GET | `/auth/register/{challenge_id}/status` | Auth-scoped coarse delivery status |
| POST | `/auth/register/verify` | challenge + otp; creates account once |
| POST | `/auth/register/resend` | challenge + idempotency; cooldown |
| POST | `/auth/login/password` | phone or verified email + password |
| POST | `/auth/login/otp/start` | WhatsApp phone; user-enumeration safe |
| POST | `/auth/login/otp/verify` | challenge + otp; consumes challenge |
| POST | `/auth/password/forgot` | purpose-scoped challenge |
| POST | `/auth/password/verify` | challenge + otp |
| POST | `/auth/password/reset` | reset transaction; revoke sessions |
| GET | `/auth/me` | server-owned profile/entitlement; excludes secrets |
| POST | `/auth/logout` | revokes current session |
| GET/DELETE | `/auth/sessions[/{id}]` | sessions, device revoke |
| GET/PATCH | `/student/profile` | read/update allowed fields |

## Taxonomy & questions (Parts 04/05)

- `GET /exams`, `/exams/{id}`, `/exams/{id}/subjects`, `/subjects/{id}/topics`, `/topics/{id}/concepts`.
- Admin create/update/archive of exams, subjects, master/category/micro topics, dependencies, syllabi and question mappings.
- `GET /questions/{id}` only through entitled review context; do not expose answer keys in active attempts.
- Admin question quality states `draft|review|approved|published|withdrawn`; bulk import preflight/commit/jobs.

## Mock & live (Parts 06–08)

- `GET /mocks?exam_id=&type=&page=`, `GET /mocks/{id}`, `POST /mocks/{id}/attempts` -> attempt ID, server start/end, immutable blueprint.
- `GET /attempts/{id}` -> only authorized question payload + statuses, no correct answers pre-submission.
- `PUT /attempts/{id}/answers/{question_id}` -> choice/marked, monotonic `client_revision`, idempotency; server adjudicates latest valid write.
- `POST /attempts/{id}/submit` -> durable finalization idempotently, server score. `GET /attempts/{id}/result`, `/review` -> only after finalization.
- `GET /live/{id}/leaderboard` -> only visible after release rules (protect fairness and PII).

## Learning (Parts 09–11)

- `GET /learning/weakness?exam_id=` returns categories plus separate measured weakness, evidence confidence, coverage, mastery, behaviour risk and explanations.
- `POST /learning/practice/sessions` -> server-selected immutable question allocation + selection reasons + policy version.
- `PUT /learning/practice/sessions/{id}/answers/{question_id}`, `POST .../{id}/complete` with safe retry.
- `POST /learning/recovery/sessions`, `POST .../{id}/submit`, `GET /learning/revision/due`, `POST /learning/revision/sessions`.
- All learning changes use authoritative evidence from trusted attempts; learner cannot submit raw weakness/mastery values.

## Billing / GSM / admin (Parts 12/15)

- `GET /billing/plans`, `POST /billing/order`, `GET /billing/entitlements`, `GET /billing/history`.
- `POST /webhooks/play`, `POST /webhooks/cashfree` verify signed server payloads, idempotency and delayed settlement.
- `POST /gsm/registrations`, `GET /gsm/registrations/{id}`, `GET /gsm/my-eligibility`.
- `/admin/v1/**` role protected. Never trust admin UI hidden menu state as authorization.

## Part 01 LIVE implementation

`GET /api/v1/system/health`: JSON `{"data":{"service":"vertexexam-api","status":"foundation","version":"2.0.15"},"meta":{"api_version":"v1"}}`. Expose no sensitive infrastructure details.

## Open decisions to validate before Part 03/07/15

Mobile number ownership change flow, multiple verified numbers, availability/terms of WhatsApp authentication messages for specific MSG91 account, exact SMS backup policy (none implemented), purchase policy eligibility, device offline answer conflict scheme, exam-specific time/negative-marking policies.
