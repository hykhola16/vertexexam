# Part 11 — Independent Recovery Verification + Smart Revision

## Source baseline

Cumulative parts 01–10 Deep-Audited Revised. Part 11 adds **new** models, migration `000022`, Recovery domain rules, selectors, state/session services, two authenticated web previews, Admin APIs and tests. No claim of a production-tested build without MySQL/Laravel dependencies.

## System invariants

1. **Recovery and Revision are distinct modes** with two separate student controls. Part 10's Weakness, Coverage Gap, Subject-wise, Topic-wise and Smart Mixed modes remain separate and unchanged.
2. **Recovery only from fresh, sufficient-evidence weak profiles**, exam-scoped to `user_id + exam_id + published syllabus_version_id + concept_id`; verified practice evidence (three *different* correctly answered question hashes by default) and a minimum delayed period are required before initial verification. Coverage Gap (`unknown` / insufficient) is NOT recovered by passing a mock.
3. **Recovery questions must be approved, exam-specific, version-aligned, holdout-reserved, independent unseen questions**. Candidate exclusion checks previously visited Practice and Mock questions across exams by canonical question ID + content SHA, plus ALL recovery paper assignments (reserved even if unopened). No substitution if stock is short. Same question cannot be reused on delayed recheck.
4. **Revision explicitly reuses previously exposed practice content** but never draws from recovery holdout questions; revision success is evidence of reinforcement, NOT independent recovery proof.
5. **Paper frozen at creation:** question revisions, options, images hashes, subject, concept, difficulty and per-student option mapping. Hash covers all fields and is checked on delivery, finalization, result and media retrieval. Source snapshots include answer keys but the Student question presenter strips correct answers and explanations.
6. **Server deadline**, mutually exclusive active sessions per student/exam (serialized on user row), optimistic answer revisions, monotonic client sequences, idempotent request receipts and idempotent final submit; exactly one immutable submission receipt per session. No browser/device-clock extension.
7. **Haryana E = explicit skip** when the selected pattern is `decline`, **E is a normal actual answer** in five-answer `answer` patterns. Blank and Not Visited are separate. Recovery pass uses `correct / ALL questions`, not `correct / answered` so skipping hard questions cannot manufacture a pass. The same frozen response pattern is used at finalization.
8. Initial independent pass -> `provisional`, NOT `verified`. Create due dates at **1, 3, 7 and 15 days** relative to provisional completion. Day 1/3/7 are revision sessions. The day-15 verification is a *second* independent recovery exam and requires the previous three revision stages completed. Pass -> `verified`; fail -> `needs_practice` and cancel pending schedules.
9. Failed concepts may re-enter a **new cycle** only after NEW qualifying practice and the configured delay. All previous paper/receipts/state events/cycles remain immutable in history; schedule uniqueness includes cycle.
10. **Material official-result correction:** compare stable `WeaknessEvidenceItem` lineage (result revision, classification, question SHA, concept, difficulty, engine version), *not* the Part 09 UTC-day anchored fingerprint. An unrelated date change alone does not invalidate recovery. Changed official evidence causes `reassessment_required`, no valid verified badge or new success while stale, and new practice is required to re-arm. Source drift during final submission cannot award verified status.
11. Admin rules are versioned and frozen on each session. Published rules immutable except controlled transition to superseded; no silent score rewriting. Cron `recovery:expire` finalizes timed-out sessions, and result/state endpoints also perform lazy expiry when needed.
12. P11 evidence is **not inserted as Part 08 official mock Result** and cannot silently inflate Part 09 official Mastery. It is its own bounded/reviewable evidence stream.

## Database additions

- `recovery_rule_versions`
- `student_concept_recovery_states` (exam-scoped, cycle-aware)
- `recovery_revision_schedules` (due dates per cycle)
- `recovery_sessions` (student-owned, schedule + frozen version)
- `recovery_session_questions` (frozen content, options and hashes)
- `recovery_responses` (answer/skip/blank, revision/sequence)
- `recovery_save_receipts` (idempotent autosave replay)
- `recovery_submission_receipts` (immutable answer/score evidence and hashes)
- `recovery_state_events` (immutable status transitions)

## Operational notes

- Queued email/push/WhatsApp reminders are **not** sent by Part 11. Due-date APIs and UI are implemented; channel notification delivery belongs to later work.
- Part 11 supports server-side APIs and responsive API-connected browser views. Native Kotlin Compose Screen 18/19 parity is explicitly allocated to Part 14, not misrepresented as done.
- Question availability may be low because Recovery uses only the Part 10 holdout population. Return shortage errors; never reclassify a seen revision question as unseen recovery evidence.
- Student feedback is released after final submission, not while the independent verification is in progress.
- The original 25 reference screens are kept unchanged. Never substitute generated unrelated references for them.
- If MySQL migration 000022 fails because previous migrations did not apply, fix the prior migration in a **test** DB first; do not change user production data to fit a static test.
