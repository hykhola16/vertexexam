# Part 05 — API Contract (Laravel /api/v1)

All endpoints below require `auth:sanctum`, active account, `admin` token ability, and individual permission checks.

- `GET /admin/exams/{slug}/question-patterns` — `questions.read` — list versions.
- `POST /admin/exams/{slug}/question-patterns` — `questions.manage` — create draft policy.
- `DELETE /admin/exams/{slug}/question-patterns/{version}` — `questions.manage` — discard draft only.
- `POST /admin/exams/{slug}/question-patterns/{version}/publish` — `questions.review` — publish version.
- `GET /admin/exams/{slug}/questions` — `questions.read` — list optional status/difficulty/subject filters.
- `POST /admin/exams/{slug}/questions` — `questions.manage` — new draft question with options.
- `GET /admin/exams/{slug}/questions/{assignment}` — `questions.read` — admin-only details and revision history.
- `PATCH /admin/exams/{slug}/questions/{assignment}/mapping` — `questions.manage` — update exam-specific difficulty, subject/concept; resets approval.
- `PUT /admin/exams/{slug}/questions/{assignment}/revision` — `questions.manage` — create immutable revision, reset owner approval.
- `POST /admin/exams/{slug}/questions/{assignment}/submit` — `questions.manage` — submit for independent review.
- `POST /admin/exams/{slug}/questions/{assignment}/review` — `questions.review` — `{action:'approve'|'reject',reason?}`.
- `POST /admin/exams/{slug}/questions/{assignment}/share` — `questions.manage` — request cross-exam reuse as draft mapping.
- `POST /admin/exams/{slug}/questions/{assignment}/archive` — `questions.review` — archive mapping, not historical records.
- `GET /admin/exams/{slug}/approved-question-pool?syllabus_version_id=&pattern_version_id=` — `questions.read` — filtered assignment IDs and metadata, not unfiltered full pool.
- `POST /admin/exams/{slug}/question-imports` — `questions.import` — upload file, exam_subject_id.
- `GET /admin/exams/{slug}/question-imports/{batch}` — `questions.import` — preview validated/errors.
- `POST /admin/exams/{slug}/question-imports/{batch}/commit` — `questions.import` — transactionally create drafts once.
- `GET /admin/exams/{slug}/question-reports` — `questions.review` — reports list.
- `PATCH /admin/exams/{slug}/question-reports/{report}` — `questions.review` — resolution.

Example POST question:
```json
{
  "exam_subject_id": 123,
  "exam_micro_concept_id": 456,
  "effective_difficulty": "medium",
  "stem_hi": "25 का 20% कितना?",
  "stem_en": "What is 20% of 25?",
  "options": [
    {"label":"A","text_hi":"5"},
    {"label":"B","text_hi":"10"},
    {"label":"C","text_hi":"15"},
    {"label":"D","text_hi":"20"}
  ],
  "correct_label": "A",
  "explanation_hi": "25 × 20 / 100 = 5",
  "source_metadata": {"source_type":"original"}
}
```

Policy `decline` adds E dynamically to player response options and DOES NOT require an E object in this payload. Policy `answer` REQUIRES a real E object and permits `correct_label=E`.

HTTP 422 is returned for invalid policy, duplicates, bad exam mappings, or missing published syllabus. HTTP 403 for denied permissions. 404 for different-exam assignment IDs. Syllabus/pattern version pins are set on approval, not client-controlled.
