# Vertex Exam Part 07 — Frozen Submission Evidence Contract (Revision 2)

## Goal
Submission must not depend on mutable working responses when Part 08 scores and reviews a finished Mock. The additive migration `2026_11_05_000017_harden_submission_evidence.php` adds a nullable `responses_snapshot` JSON column, `snapshot_schema_version` and `not_visited_count` to `test_submission_receipts`.

## Schema V2
`responses_snapshot[]` has `position`, `response_state` (`answered` / `explicit_skip` / `blank` / `not_visited`), `selected_label`, `canonical_label`, `marked_for_review`, `visited`. Sorted by ascending question position. `answers_sha256` is SHA-256 of JSON with `schema_version=2` and `responses` in this order (JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).

`not_visited_count` counts items never opened. `blank_count` counts both visited blank and not-visited because both are scored by the **frozen** marking policy, but they MUST remain distinct analytics signals. E=Not Attempted is `explicit_skip`; genuine fifth answer E is `answered`.

## Immutability
`TestSubmissionReceipt` blocks Eloquent updates/deletes; save and submit are serialized under a locked attempt row. The receipt has a unique `attempt_id`. Reading Part 08 MUST verify the frozen evidence hash and original frozen question/pattern version. An operator with direct database privileges could still rewrite both JSON and unkeyed SHA-256; database backups, restricted DB access and audit are still mandatory.

## Legacy receipts
Records written before migration may have NULL `snapshot_schema_version` and NULL `responses_snapshot` and must be treated as **legacy/unverified**, not silently certified by the new verifier. Backfilling needs a documented audit procedure.

## Expiry atomicity
Question GET/visit finalizes an expired attempt **within the DB transaction**, commits a unique receipt, and only then returns HTTP 410. Throwing inside the same transaction would rollback that finalized receipt. The new `__error` sentinel is never returned to clients.

## Autosave conflict
A `409 STALE_RESPONSE_REVISION` / `STALE_RESPONSE_SEQUENCE` includes owner-scoped `current` state (`selected_label`, `revision`, `client_sequence`, `marked_for_review`). Clients refresh and allow user review; they must never automatically replay/overwrite stale patches. An idempotency key only replays the original receipt for an identical request.

## Live admission
A zero-width no-late-join window in Part 06 would be impossible for mobile clients; Part 07 permits **30 seconds of admission/network tolerance** after scheduled start, without extending exam duration or end time. Live test timing is server-authoritative and is configurable in a future schedule policy revision.
