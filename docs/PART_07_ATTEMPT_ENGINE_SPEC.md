# Vertex Exam · Part 07 — Mock and Live Test Attempt Engine

## Scope and status
Part 07 adds actual **Laravel attempt API source** over the Part 06 published/frozen mock versions. It is not the Android Compose implementation (Part 14) or the result/leaderboard service (Part 08). The browser `web/attempt-player-dev.html` is an API-connected test harness, not the final mobile screen design.

## Non-negotiable contracts
1. `exam_id`, `mock_test_id` and `mock_test_version_id` are bound together with composite foreign keys. A question belongs to that same frozen version. A student must have selected that exam.
2. Part 06 `FrozenPaperVerifier` checks the paper and the publication/marking fingerprint at attempt creation. Mutable authoring questions are not a source of student exam content.
3. **No answer keys or explanations in student requests**: `AttemptQuestionPresenter` allow-lists stem, answer text, safe media pointers and fifth-option mode. `correct_label`, explanations and authoring metadata remain server-side.
4. Fifth-option modes: `none` = A–D; `decline` = A–D and E explicit not-attempted; `answer` = A–E genuine answer. Blank / never opened / E explicit decline remain distinct.
5. Frozen paper `option_shuffle` creates a per-attempt **display-label → original-label** map; responses store both `selected_label` and `canonical_label`. E=decline never shuffles into an answer.
6. The server assigns `started_at` and `deadline_at` in UTC. A live attempt deadline is `min(start + duration, schedule ends_at)`.
7. Every mutation takes a transaction lock on `test_attempts` before touching response rows. No edits after expiry/submission. Concurrent starts are serialised by the locked student row.
8. Autosave uses `idempotency_key` (UUID), per-question `client_sequence`, and `expected_revision`. Replaying an accepted request yields the same receipt, even after final submission; reusing its key with different content is rejected.
9. Question palettes independently represent `not_visited`, `blank`, `answered`, `explicit_skip` and `marked_for_review`. Review is **not** an answer state.
10. Finalisation writes a single unique receipt including answer snapshot digest and classifications; it does **not** calculate scores. Part 08 will calculate from canonical labels and frozen marking snapshot.
11. Background scheduler finalises expired active attempts. Reading an expired attempt also finalises lazily. The mobile clock or background state never extends the deadline.
12. Paid/GSM access **fails closed** until Part 15 provides verified entitlements. Part 07 attempts can be started on `is_free=true` mocks. Do not treat this as a completed billing implementation.

## State machine
- Create attempt → `active`.
- `active`: visit question, save/clear answer, mark/unmark, refresh palette/heartbeat, submit.
- Student submits before deadline → `submitted`, `final_reason=student_submitted`.
- Server deadline expires → `auto_submitted`, `final_reason=deadline_expired`.
- Terminal statuses cannot return to active, accept new responses, or mint a second receipt.
- Existing unexpired active attempt is returned by Start, not replaced with a new attempt.

## Data tables (migration 000016)
`test_attempts`, `test_attempt_questions`, `test_responses`, `test_save_requests`, `test_attempt_events`, `test_submission_receipts`. The new composite indexes bind paper question IDs to attempt version and exam.

## Live scheduling
Part 06's persisted `mock_test_schedules` controls admission. Start must be after the schedule begins and before join closes. With `allow_late_join=false`, Part 06 sets `join_closes_at = starts_at`; Part 07 permits a **30-second start grace window** for clock/network jitter, not extra exam time. Canceled/mismatched schedule versions are rejected. Expiry always respects both version duration and live end.

## What is in the student web prototype?
`web/attempt-player-dev.html` and `web/assets/attempt-player-dev.js` demonstrate calling actual API endpoints: Start/Resume, visit, fetch question, choose A–E, save, review, palette, server clock, submit, and authenticated question image fetching. Student token stays in page memory only. It does not bypass account permissions and should **not** be deployed as an anonymous production test player.

## Forward compatibility
- Part 08 consumes immutable `test_responses.canonical_label`, `test_submission_receipts.answers_sha256`, question snapshots, and `pattern_snapshot`; it must not infer wrong/skip/blank from visible UI color.
- Part 09 uses per-exam and per-concept context, plus `test_attempt_events` and response classifications, not a global mathematics mastery score.
- Parts 10–11 use the same explicit E/Blank semantics and exam-scoped question/recovery pools.
- Part 14 implements original Screen 10 visual reproduction and native offline pending-save queue/Room/WorkManager, with the API revision/idempotency protocol.
- Part 15 implements verified Google Play/Cashfree/GSM entitlements and enables non-free mocks by replacing the currently fail-closed guard with an independently tested verifier.
