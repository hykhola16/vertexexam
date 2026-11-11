# Part 06 API v1 contracts

All endpoints are under `/api/v1`. Error envelope: `{ "ok": false, "error": "MACHINE_CODE" }` (400/403/404/409/422 as appropriate). All Admin endpoints require authenticated `abilities:admin` with per-route `tests.read` or `tests.manage`.

## Admin (all nested under `admin/exams/{exam:slug}`)
- `GET /mocks?type=full&status=published&per_page=25`: exam-scoped paginated definitions.
- `POST /mocks` `{slug,name_en,name_hi?,test_type}` creates Draft.
- `GET /mocks/{mock}` returns draft configuration and version/schedule metadata.
- `PUT /mocks/{mock}/blueprint` `{expected_revision,blueprint,allocations,manual_assignment_ids?}`. Blueprint fields: question_count (1..500), duration_seconds (60..86400), selection_mode (`auto|manual|hybrid`), question_order_mode (`fixed|shuffle`); option_shuffle, max_attempts, is_free, show_result_immediately, instructions_{en,hi}, access_rules. Each allocation requires **exam_subject_id, optional exam_micro_concept_id, difficulty and question_count**. Allocation counts must exactly sum to total. Topic mocks require one exact concept. PYQ requires `access_rules.pyq_only=true` and verified PYQ sources. Live fixed order only.
- `POST /mocks/{mock}/validate` assembles a dry run; returns count/version metadata but NOT answers/paper. On shortage: 422 with `shortages[]` containing required/available/subject/concept/difficulty.
- `POST /mocks/{mock}/publish` `{expected_revision}` freezes a new version (201; ID/version/count/SHA-256).
- `POST /mocks/{mock}/clone` `{slug,name_en,name_hi?}` copies blueprint/manual selections into a new Draft, not paper/schedule.
- `POST /mocks/{mock}/archive` `{expected_revision}` archives with preservation of historic versions. No active live schedule may be archived.
- `GET /mocks/{mock}/versions` immutable public-safe version metadata (admin role still required).
- `GET /mocks/{mock}/versions/{version}/paper` **Admin restricted** frozen detailed paper including answer key. Never use this for Student UI.
- `POST /mocks/{mock}/schedule`, `PUT /mocks/{mock}/reschedule`: `{expected_revision,starts_at,join_closes_at,ends_at,result_releases_at?,allow_late_join?}`. Times must include Z or timezone offset. Future-only, no full-duration cutoff violations, only published Live paper.
- `POST /mocks/{mock}/cancel` `{expected_revision,reason}` before start. After start, incident workflow will belong to Part 07/12.
- `GET /mocks/{mock}/events` paginated audit.

## Published Student catalog (metadata only)
- `GET /exams/{exam:slug}/mocks?type=...&per_page=20`
- `GET /exams/{exam:slug}/mocks/{mock}`
- `GET /exams/{exam:slug}/mocks/{mock}/instructions`

There are **no student test start, question, response or submit endpoints in Part 06**. Parts 07–08 must use immutable `mock_test_versions` and frozen paper `mock_test_questions`, not mutable question bank assignments.
