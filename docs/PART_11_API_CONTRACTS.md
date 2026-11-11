# Part 11 API Contracts

## Student (Bearer student Sanctum, account.active, throttle)

- `GET /api/v1/exams/{exam:slug}/recovery`: current exam-scoped weakness/recovery dashboard, eligibility, status and due schedules. **Does not** return answer keys.
- `GET /api/v1/exams/{exam:slug}/revision/due`: due revision/recheck list.
- `GET /api/v1/exams/{exam:slug}/revision/calendar`: calendar source (same bounded concept/schedules data).
- `POST /api/v1/exams/{exam:slug}/recovery/sessions`: `{"concept_id": int, "mode":"recovery"|"revision"}`; creates/resumes frozen authorized session; 201/200, 403/409/422 on errors.
- `GET /api/v1/student/recovery/history`: paginated completion history (max per_page=50).
- `GET /api/v1/student/recovery/sessions/{session}`: owner-only state, palette, timer.
- `GET /api/v1/student/recovery/sessions/{session}/questions/{position}`: visited event + sanitized options, no correct key.
- `PUT /api/v1/student/recovery/sessions/{session}/responses/{position}`: UUID idempotency_key, expected_revision>=0, client_sequence>0, selected_label A-E or null, marked_for_review optional boolean. Stale writes return 409 with current state.
- `POST /api/v1/student/recovery/sessions/{session}/submit`: idempotent immutable receipt; also auto-finalizes expired sessions server-side.
- `GET /api/v1/student/recovery/sessions/{session}/result`: after finalization; signed-in owner only.
- `GET /api/v1/student/recovery/sessions/{session}/review/{position}`: after finalization, with correctness/explanations.
- `GET /api/v1/student/recovery/sessions/{session}/questions/{position}/media/{media}`: authenticated, hash-verified private blob, only visited question pre-submit.

## Admin (Bearer admin Sanctum, permission learning.read/manage)

- `GET /api/v1/admin/recovery/overview`: aggregate counts.
- `GET /api/v1/admin/recovery/sessions`: paginated optional exam_id/status filtering.
- `GET /api/v1/admin/recovery/events`: paginated status-audit evidence.
- `GET /api/v1/admin/recovery/rules`: draft/published/superseded versions.
- `POST /api/v1/admin/recovery/rules/draft`: complete rule JSON with `RecoveryRules::DEFAULTS` keys (no partial draft).
- `POST /api/v1/admin/recovery/rules/{version}/publish`: publish draft, supersede old version, audit.
- `POST /api/v1/admin/recovery/expire`: authorized batch finalization.

## Error and safety codes

- `RECOVERY_WEAKNESS_REFRESH_REQUIRED`: Part 09 analysis not yet fresh/current.
- `RECOVERY_NEW_PRACTICE_REQUIRED`, `RECOVERY_OFFICIAL_EVIDENCE_CHANGED`: retest or new practice after official result correction.
- `RECOVERY_DELAY_NOT_ELAPSED`, `REVISION_NOT_DUE`, `RECOVERY_DELAYED_RECHECK_NOT_DUE`: server timing gates.
- `RECOVERY_REVISION_STAGES_REQUIRED`: day 15 recheck requires day 1/3/7 completion.
- `INSUFFICIENT_INDEPENDENT_RECOVERY_QUESTIONS` or `INSUFFICIENT_SEEN_REVISION_QUESTIONS`: no fallback to invalid question source.
- `RECOVERY_STALE_RESPONSE`: 409 with current server answer, revision and sequence.
- `RECOVERY_FROZEN_PAPER_TAMPERED`, `RECOVERY_RECEIPT_INTEGRITY_FAILED`: return domain error, do NOT re-score silently.

The API excludes correctness on pre-submit question responses. Do not expose administrative rules changes to students. Staff cannot modify submitted answer evidence through these endpoints.
