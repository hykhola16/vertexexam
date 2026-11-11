# Part 07 — REST API Contract (actual implemented source)

Base `/api/v1`; student operations require `Authorization: Bearer {student_token}`, `auth:sanctum`, `abilities:student`, active account, throttle. API routes use owner-scoped attempt queries; guessing another student's attempt ID yields 404.

| Method | Route | Function |
|---|---|---|
| POST | `/exams/{examSlug}/mocks/{mockId}/attempts` | Start or resume one attempt; checks frozen publication, exam, selected exam, free entitlement, schedule and max attempts. |
| GET | `/attempts` | Own attempts; `status`, `per_page` filters. |
| GET | `/attempts/{attemptId}` | Current server state + palette + counts; lazily finalize expired. |
| POST | `/attempts/{attemptId}/heartbeat` | Server time, deadline, remaining seconds. |
| GET | `/attempts/{attemptId}/questions/{position}` | Safe question DTO, records question visited; no answer/explanation. |
| POST | `/attempts/{attemptId}/visit` | `{ "position": 2 }` moves the server-side navigation state. |
| PUT | `/attempts/{attemptId}/responses/{position}` | Idempotent answer/clear/review update. |
| GET | `/attempts/{attemptId}/questions/{position}/media/{mediaId}` | Authenticated, immutable/hashed image of already-visited question only. |
| POST | `/attempts/{attemptId}/submit` | Idempotent finalisation receipt, no score before Part 08. |

Read-only admin routes: `GET /api/v1/admin/attempts` and `/api/v1/admin/attempts/{attempt}` gated by `abilities:admin` + `tests.read`. They expose participation status and audit events, no answer keys or manual response editing.

## Response save sample
```json
{
  "idempotency_key":"9a12b422-b577-458e-9815-2e7eb62e13b2",
  "client_sequence":1,
  "expected_revision":0,
  "selected_label":"E",
  "marked_for_review":true
}
```
Only send `selected_label` to change/clear a choice (`null` clears), or `marked_for_review` to toggle review without altering the existing choice. Both may be present. E is classified as `explicit_skip` only when frozen pattern mode is `decline`; otherwise A–E is a genuine answer in the `answer` mode. Blank is never offered as a sixth radio button.

Successful save `data` includes `attempt_id`, `position`, `selected_label`, `response_state`, `marked_for_review`, `revision`, `client_sequence`, `server_saved_at`. A duplicate idempotency key with the same payload returns the original receipt.

## State response
```json
{
  "ok":true,
  "data":{
    "attempt_id":101,
    "status":"active",
    "server_now":"2026-11-05T10:30:00+00:00",
    "deadline_at":"2026-11-05T11:30:00+00:00",
    "last_position":1,
    "counts":{"answered":0,"explicit_skip":1,"blank":0,"not_visited":99,"marked":1},
    "palette":[{"position":1,"status":"explicit_skip","marked_for_review":true,"selected_label":"E","response_revision":1,"client_sequence":1}]
  }
}
```
Numbers above illustrate shape, not a real student or live test.

## Errors
- `403`: Account inactive, exam preference absent, required entitlement system not configured.
- `404`: Missing attempt, wrong student, wrong exam/mock or unknown media.
- `409`: Stale revision/sequence, duplicate key with different payload, attempt finalised, attempt limit.
- `410`: Deadline expired / not active / live join window closed.
- `422`: Invalid option/policy, missing configured data, incompatible frozen paper.
- `425`: Live test has not started.

## Notes
The native UI must preserve `response_revision` and `client_sequence` per question, and should only show **Saved** when a server receipt confirms it. `ETag`/HTTP cache are not substitutes for the revision/idempotency protocol.
