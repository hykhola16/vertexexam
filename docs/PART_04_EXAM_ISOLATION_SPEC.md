# Part 04 — Exam-scoped Taxonomy and Syllabus Architecture

## Non-negotiable user requirement

Haryana Police and CET Group D can both contain **Mathematics**, but their question difficulty, syllabus, topics, timing, marking, mock blueprint, mastery, and question pool are NOT assumed to match. No arbitrary cross-exam mixing is permitted. Other exams (SSC, Railway, etc.) follow exactly the same isolation.

### True isolation at the data model level

`exams.id` is a tenant-like partition key for academic content (but is not a billing tenant). `exam_subjects` is a different row for each exam, even if its `catalog_subject_id` or code is the same. `exam_master_topics`, `exam_category_topics`, and `exam_micro_concepts` carry `exam_id` and `exam_subject_id`. Composite foreign keys enforce exact exam/subject ancestry. `exam_concept_prerequisites` has composite FKs for both ends; a concept can never depend on a concept from another exam. Part 04 API routes scope nodes to their selected exam and reject mismatch.

`subject_catalog` only helps assign common display names — it is not a shared syllabus or question bank. No automatic reuse is implied. Each `exam_subjects` row has independent `easy_pct`, `medium_pct`, `hard_pct` and `expected_time_seconds`; these describe the EXAM-SPECIFIC PLANNED DISTRIBUTION, not an individual question's difficulty. Individual question's effective difficulty will live in the exam-question mapping in Part 05.

### Published vs working state

Admin editing writes to a private working taxonomy; publish is an explicit serialized transaction. Public endpoints read only a published immutable version snapshot. Once published, `exam_syllabus_versions.snapshot_json`, `snapshot_sha256`, and `exam_syllabus_version_items` are historical records. They must never be edited by an application endpoint. The next publish makes a new version and supersedes the last; publishing an unchanged snapshot is idempotent.

Weight validation before publish:
- all active subjects of an exam: sum `weight_bps = 10000`;
- active masters within each subject: sum `10000`;
- active categories within each master: sum `10000`;
- active micro concepts within each category: sum `10000`;
- within EACH exam-specific subject, `easy_pct + medium_pct + hard_pct = 100`;
- every active parent has at least one active child, with no dangling prerequisites or directed graph cycles.

Basis points avoid floating point percentage errors. All default weights/difficulty are 0 — admins must verify syllabus percentages. No fake official difficulty mixes will be inserted into production.

### Part 05 — Question Bank binding (MUST implement)

`questions` holds reusable question content, BUT **not exam eligibility**. `question_exam_mappings` requires `question_id`, `exam_id`, `exam_subject_id`, `exam_micro_concept_id`, `syllabus_version_id` (or stable approved version range), `effective_difficulty` for that exam, reviewer, explicit `approval_status`, and `approved_at`. Mapping to multiple exams requires a **separate explicit approval for each exam**; the presence of an equal subject code is not permission. Foreign keys and services must validate all IDs share the same exam context. Question revisions must keep answer keys/history versioned.

`exam_question_pools` are scoped by exam and publication state; count shortages must raise admin alerts, **not import other-exam questions**. Part 04 intentionally does **not** implement/seed question tables or selection services, because full question bank is Part 05.

### Part 06 — Mocks/Live Test Builder (MUST implement)

All test blueprints include `exam_id`, `syllabus_version_id`, exam-specific subject and concept IDs, and target difficulty distribution. Mock selection must include eligible **approved** mappings for exactly that exam/version, with negative marking, duration, and blueprint weightage defined by that exam. No cross-exam random fallback on shortages. Already-started attempts pin to an immutable blueprint/syllabus snapshot.

### Part 09 — Weakness Engine (MUST implement)

Key each student concept evidence by `(student_id, exam_id, exam_micro_concept_id)` and source attempt/question mapping. Keep weakness severity, confidence, coverage, mastery, behaviour risk separate **within each exam**. A shared concept label MUST NOT transfer scores or evidence automatically across exams.

### Part 10 — Smart Practice (MUST implement)

Practice selection MUST filter by selected `exam_id`, approved exam-specific content and pinned syllabus/version; independently apply that exam's effective difficulty and weights. The default 13 weakness + 7 coverage mix is a *set composition policy*, not permission to use another exam's question bank. Use explicit informed cross-exam linking only for future suggestions, never pooled scoring.

### Part 11 — Recovery & Revision (MUST implement)

Verification tests require new approved question mappings from the SAME exam and syllabus context. `recovery_evidence` and mastery verification are scoped by `(student_id,exam_id,exam_micro_concept_id)` and immutable question version. Recovery in Haryana Police does not automatically certify CET Group D mastery. Revision schedule and retention calculations are exam-specific.

### Admin, Android and web

Admin must choose an exam BEFORE editing subjects, questions, rules. Changing Police Mathematics cannot mutate CET Group D Mathematics. Compare Exams is read-only. Android profile exam selection and all student APIs must pass explicit `exam_id`/slug. User preferences store both immutable `exam_id` (FK) and backward-compatible `exam_slug` for migration.

### Important limits of Part 04

Part 04 enforces exam boundaries on taxonomy, prerequisites, public syllabus data and registration preferences. Part 05 question mappings, Part 06 Mock Builder, and Parts 09–11 learning evidence are **contracts only**, not completed implementations. CI/PHPUnit integration requires Composer + database setup.
