# Part 09 REST contracts (Laravel routes in `backend/routes/api.php`)

## Authenticated student (Sanctum student ability, active account)

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/v1/exams/{exam:slug}/weakness` | Current user + exact exam/syllabus summary, concepts, evidence and source checksum |
| GET | `/api/v1/exams/{exam:slug}/weakness/subjects` | Per-subject severity counts |
| GET | `/api/v1/exams/{exam:slug}/weakness/concepts` | Paged concept profiles, max 50 per page |
| GET | `/api/v1/exams/{exam:slug}/weakness/concepts/{concept}` | Own exam-specific frozen concept profile; 404 for other concepts |
| GET | `/api/v1/exams/{exam:slug}/weakness/priorities` | Top 20 concepts requiring assessment or practice |
| GET | `/api/v1/exams/{exam:slug}/weakness/progress` | Recent run history and descriptive trend status |
| GET | `/api/v1/exams/{exam:slug}/weakness/practice-input` | Versioned Part 10 question budget/priority contract; no actual questions or answer keys |
| POST | `/api/v1/exams/{exam:slug}/weakness/refresh` | Debounced background recompute (HTTP 202) |

Students cannot specify another user ID on these endpoints. HTTP 202 `refresh_required` means stale/no current snapshot and a job was queued; HTTP 423 indicates pending paper-wide correction. Current reports include `data_quality.sample_truncated` and `data_quality.unmapped_result_items`.

Example response shape (numbers are structural examples, **not real student results**):

```json
{"ok":true,"data":{"status":"ready","run_id":1,"engine_version":1,"syllabus_version_id":3,"source_sha256":"<64 hex>","data":{"schema_version":1,"coverage_bps":5000,"assessed_coverage_bps":2500,"profiles":[{"id":10,"subject_id":2,"severity":"unknown","evidence_status":"insufficient","independent_questions":2,"confidence_bps":1000,"recommendation":"assessment","potential_prerequisites":[]}],"data_quality":{"mapped_evidence_items":2,"unmapped_result_items":0,"sample_truncated":false}}}}
```

## Authorized admin

| Method | Path | Permission |
|---|---|---|
| GET | `/api/v1/admin/weakness/overview` | `learning.read` |
| GET | `/api/v1/admin/weakness/quality` | `learning.read` |
| GET | `/api/v1/admin/weakness/rules` | `learning.read` |
| POST | `/api/v1/admin/weakness/rules/draft` | `learning.manage` |
| POST | `/api/v1/admin/weakness/rules/{version}/publish` | `learning.manage` |
| GET | `/api/v1/admin/weakness/jobs` | `learning.read` |
| GET | `/api/v1/admin/weakness/users/{user}/exams/{exam:slug}` | `learning.read` |
| POST | `/api/v1/admin/weakness/recompute` | `learning.manage` |

Rules Draft request: `{"rules":{...all 8 integer keys from WeaknessEstimator::DEFAULTS...}}`. The engine rejects extra/missing keys and disordered thresholds. Publish requires a draft and preserves previous published history. Admin recompute request: `{"user_id":123,"exam_id":7}`. Roles and permissions are seeded in `RolePermissionSeeder`.

## Security & versioning

* Every student endpoint is behind `auth:sanctum`, `abilities:student`, `account.active`, `throttle:student-api`.
* Admin endpoints are behind admin ability/account middleware and explicit `learning.read`/`learning.manage` permissions.
* `ResultEngine::visible('result')` is checked before evidence enters weakness analysis; no leaked live answer key or unreleased score evidence.
* `source_sha256` is not a secret; it is a freshness fingerprint, not an access token.
* `confidence_bps` is an uncalibrated evidence-strength score, **not a prediction confidence probability**.
