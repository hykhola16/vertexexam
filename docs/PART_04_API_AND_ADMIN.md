# Part 04 API contract / admin operations

API root: `/api/v1`. All administrator endpoints require `Authorization: Bearer <token>` containing `admin` ability, an active account, and `exams.read` or `exams.manage` permission. A real Admin role is needed; Part 03 SessionIssuer has been corrected to grant admin ability only for users with an assigned Role. Never put a production token into source, logs, screenshots or local storage.

## Public student APIs (published snapshots only)

- `GET /exams`
- `GET /exams/{slug}`
- `GET /exams/{slug}/syllabus`
- `GET /exams/{slug}/subjects`
- `GET /exams/{slug}/subjects/{subjectCode}/topics`
- `GET /exams/{slug}/concepts/{microConceptId}`

All return 404 for drafts/archived exams or missing/mismatched concept IDs. The published snapshot includes version number and content hash.

## Admin APIs (permission `exams.read` or `exams.manage`)

- `GET /admin/exams`, `POST /admin/exams`
- `GET /admin/exams/{slug}`, `PATCH /admin/exams/{slug}` (requires `revision`)
- `POST /admin/exams/{slug}/archive` (requires `revision`)
- `GET /admin/exams/{slug}/working`
- `POST /admin/exams/{slug}/publish` (requires JSON `{"expected_revision": <current exam revision>}`; stale revision returns HTTP 409)
- `GET /admin/exams/{slug}/versions`
- `GET /admin/exams/{slug}/versions/{versionNumber}`
- `GET/POST /admin/subject-catalog` (catalog is display-name aid only)
- `GET/POST /admin/exams/{slug}/taxonomy/{level}`
- `PATCH /admin/exams/{slug}/taxonomy/{level}/{id}` (requires `revision`)
- `GET/POST /admin/exams/{slug}/prerequisites`
- `DELETE /admin/exams/{slug}/prerequisites/{id}`

`{level}` MUST be one of `subjects`, `masters`, `categories`, `concepts`. A created node has `code`, `name_en`, `name_hi`, `weight_bps`, `sort_order` and `parent_id` (for non-subject nodes); parents must belong to same exam. Code/parent cannot change after creation. `PATCH` supports bilingual labels, weight, active state, sort order; subject additionally supports `% difficulty` and seconds. Stale update revision returns 409. An archived exam is read-only.

Sample: create two **independent** mathematics subjects under different exam slugs (you must create exams first):

```json
{"code":"maths","name_en":"Mathematics","name_hi":"गणित","weight_bps":10000,"easy_pct":15,"medium_pct":55,"hard_pct":30,"expected_time_seconds":75}
```

Create via `POST /admin/exams/haryana-police/taxonomy/subjects`; CET Group D may also use `code:"maths"` with its own entirely different difficulty mix, IDs, hierarchy, questions and analytics.

**Do not claim these numeric examples are official exam patterns.** Admin must confirm syllabus against actual syllabus notifications.

### Live editor

`web/exam-syllabus-admin.html` is a responsive development UI, backed by the secured APIs. It supports admin login, exam creation, editing, archiving, subjects/masters/categories/concepts creation/update, active toggle, difficulty fields, prerequisites, publish, versions, and comparisons. It uses only transient in-memory tokens; serve `web/` from `http://localhost:8080`, configure `WEB_ALLOWED_ORIGINS`, and run Laravel at `http://127.0.0.1:8000`.

**Security limitation:** this developer-oriented SPA interface uses a Bearer token in ephemeral JS memory. Before general production Admin access (Part 12), implement hardened server-side admin web session/BFF, 2FA, stricter CSP, CSRF and full operational UX review. It is not a claim of a production-ready admin portal.

To grant access from a trusted server shell to a verified account: `php artisan vertex:admin:grant-exam-role 9876543210`. Never create a default publicly known admin password.
