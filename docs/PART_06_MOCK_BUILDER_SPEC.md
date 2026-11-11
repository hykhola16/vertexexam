# Part 06 — Exam-scoped Mock Builder and Live Test Scheduling

## Shipped source components
- Migration `000014_create_mock_builder`: `mock_tests`, authoring blueprints and exact allocations, manual locked questions, immutable published versions, frozen question snapshot rows, live schedules and immutable event logs.
- `MockManager`: creates, configures, clones and archives mock test definitions with optimistic revisions and audit history.
- `MockAssembler`: **only** reads `ApprovedQuestionPool` (exam ID + approved syllabus version + published marking pattern + approved status), enforces per-slot subject/concept/difficulty allocation, manual/automatic/hybrid modes, frozen question content and marking snapshot, deterministic ordering, failure on shortages.
- `LiveScheduleManager`: future UTC-based start/join/end, explicit offset timestamps, reschedule/cancel before start, final join must permit full duration, audit events, optimistic revisions.
- `MockCatalogController`: lists published test metadata to students without any answer key, questions, correction or paper content. Unscheduled/cancelled Live Tests hidden.
- Responsive Admin development UI: `web/mock-builder-admin.html` + CSS/JS. Actual API-connected login and authoring; no fake persistence.

## Tests types
1. `full`: full syllabus per selected allocation policy.
2. `subject`: exactly one exam-specific subject.
3. `topic`: exactly one exam-specific micro concept.
4. `expert`: admin-defined advanced blueprint.
5. `pyq`: verified PYQ questions only (`source_metadata.verified_pyq=true` + independently approved); no fallback to normal questions.
6. `live`: frozen common paper; no per-student randomized question order; separate schedule and release policy.

## Mandatory isolation rules
- `mock_tests.exam_id` determines the only allowed exam context. Admin cannot attach a subject, micro concept, manual assignment, syllabus or marking policy from a different exam.
- Database composite foreign keys provide a second safety boundary on subject/concept mappings, assignments, syllabus/pattern versions, paper rows, live schedule version.
- Haryana Police Maths and CET Group D Maths are distinct `exam_subjects` even when their display names match.
- **No automatic cross-exam question reuse.** Part 05 controlled sharing must be explicitly approved first, and the resulting assignment must match the selected exam, syllabus version and marking policy.
- If an allocation needs 30 medium questions but the matching approved pool has only 28, publication fails with `INSUFFICIENT_APPROVED_QUESTION_POOL` and per-slot shortage details. Never steal 2 questions from another exam, difficulty, syllabus or concept.

## Explicit fifth option and scoring snapshot
- Mode `none`: 4 answer options A–D.
- Mode `decline`: 4 answer options A–D, E represents explicit Not Attempted; no E answer stored.
- Mode `answer`: 5 actual answers A–E.
- Blank/no option and explicit E-decline remain distinct. Frozen `pattern_snapshot` includes correct/wrong/explicit_skip/blank mark values, chosen from the exam-specific published pattern version.
- Example Police/CET penalties are never hardcoded in Part 06; selected published policies are copied into each mock test version. Real computation occurs in Part 08 using Part 05 `ResponsePolicy`.

## Frozen test version integrity
- `mock_test_versions` contains published syllabus/pattern IDs and JSON snapshots. `mock_test_questions` stores exact position, assignment, revision, subject, difficulty and fully frozen question text/options/answer/explanations plus SHA-256. `paper_sha256` hashes the ordered materialized question array.
- Update to the source question, its review state or future syllabus/pattern does not mutate the historic frozen test version. New paper publication creates a new version, supersedes the previous active version and writes an audit event.
- A published Live paper with an active scheduled slot cannot be republished; cancel/reschedule are controlled before start.
- Student APIs only expose titles, durations, counts, instructions, scheduling and score-policy metadata; no paper content or answer keys until Part 07/08.

## External dependencies still planned
- Part 07: attempt creation, server-authoritative timer, player, question delivery without answer keys, autosave/resume/submit, eligibility, billing entitlements, duplicate attempt control.
- Part 08: scoring using the **frozen** marking snapshot, result release timing, answer review, leaderboards and re-evaluation/correction workflow.
- Part 09–11: exam-scoped learning/weakness/practice/recovery use evidence only from the matching exam and appropriate question and marking context.
- Part 12: integrate this development mock admin into unified production admin navigation, RBAC and monitoring.
- Part 14: Screen 06/07/08/09/10 and 13/24 Compose UI implements approved PNG references; this package preserves all original 25 PNG assets but **does not implement 25 Android Screens**.
