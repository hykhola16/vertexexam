# Part 10 API contract — implemented routes

All routes are within `/api/v1` and require existing authenticated Laravel student/admin middleware. Student session routes apply **owner checks**. `exam` is resolved by `{exam:slug}`.

## Student
- `GET /exams/{exam:slug}/practice/modes` — 5 modes, syllabus subjects/topics and rules; weakness availability status.
- `GET /exams/{exam:slug}/practice/progress` — exam-scoped historical practice results/evidence.
- `POST /exams/{exam:slug}/practice/sessions` — body `mode`, optional `question_count`, `difficulty`, subject/topic/concept identifiers where appropriate. Returns `201` created or `200` resumed; `409` shortage/stale/conflict.
- `GET /student/practice/history` — paginated owned practice sessions.
- `GET /student/practice/sessions/{session}` — timer deadline, palette, saved response revisions; never answer key.
- `GET /student/practice/sessions/{session}/questions/{position}` — owner and deadline checked, registered visit, safe question & display options.
- `PUT /student/practice/sessions/{session}/responses/{position}` — `{idempotency_key: UUID, expected_revision: integer, client_sequence: integer, selected_label: "A"|"B"|"C"|"D"|"E"|null, marked_for_review?: boolean}`; 409 includes `recoverable:true, current` on stale revision.
- `POST /student/practice/sessions/{session}/submit` — idempotent immutable receipt, frozen result evidence.
- `GET /student/practice/sessions/{session}/result` — completed practice stats.
- `GET /student/practice/sessions/{session}/review/{position}` — answer key, classification and explanation **only after submission**.
- `GET /student/practice/sessions/{session}/questions/{position}/media/{media}` — owned image + SHA verification.

## Admin
- `GET /admin/practice/overview` — aggregate sessions, modes and separate practice evidence exports.
- `GET /admin/practice/sessions` — bounded pagination with filters; `permission:learning.read`.
- `GET /admin/practice/rules` — history of published/draft configs; `permission:learning.read`.
- `POST /admin/practice/rules/draft` — validate versioned config; `permission:learning.manage`.
- `POST /admin/practice/rules/{version}/publish` — immutable published rules; `permission:learning.manage`.
- `POST /admin/practice/expire` — bounded manual expiry; `permission:learning.manage`.

Typical envelope `{ "ok": true, "data": ... }` or `{ "ok": false, "error": "..." }` with appropriate HTTP status. Do not treat browser mocked-API outcomes as backend integration evidence.
