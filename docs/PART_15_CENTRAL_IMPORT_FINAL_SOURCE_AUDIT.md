# Vertex Exam — Part 15 Central Question Bank & Exam Marking Upgrade

**Status:** Revised source implementation and portable audit complete. **Not** a production release certification.

## Changes on top of the previous 873-entry Part 15 ZIP

1. **Exam Create:** Optional marking-policy draft in the same transaction as exam creation: none/decline/real E, independent correct/wrong/blank/explicit-skip marks. Maximum **three decimal places**, e.g. -0.97, -0.25, 1.25; no 4-decimal conversion. Must publish the separately versioned official-source-backed draft before use.
2. **Central Bulk Import:** New secured `/api/v1/admin/exams/{slug}/central-question-imports` stage/show/edit/skip/commit APIs. The original single-exam route remains for compatibility. Admin selects multiple targets and can correct JSON rows or skip rows.
3. **Content identity:** Exam-independent exact normalized stem + choices + media fingerprint. Micro-concept ID is not part of content identity. Multiple exams receive assignments pinned to a canonical revision; same-exam re-import skips an already-linked assignment.
4. **Conflicts:** Different answer keys, explanation divergence, multiple existing canonical IDs sharing an identity or a changed same-exam concept mapping require review. No fuzzy or silent rewriting of approved content.
5. **Concurrent uploads:** Globally unique fingerprint ledger and row lock in transaction during canonical assignment prevent simultaneous central imports from creating two canonical questions for the same exact fingerprint. Existing manual/old noncentral create paths are not covered by this ledger; production concurrency tests remain required.
6. **Taxonomy:** Resolves full Subject > Master Topic > Category > Micro Concept chain by parent-scoped code and normalized name. Creates missing nodes in the *working draft*, reuses matching nodes, rejects ambiguities; uses source `exam_code` when importing an older exam's numeric concept ID into a newer exam.
7. **Batches:** Existing import remains <=500 rows / 2MB. Central import stages <=5,000 rows / 10MB, supports partial import, row review and a queued worker for >500 rows. Import history and outcomes persist. Every new or shared assignment remains **draft** for independent reviewer approval.
8. **Draft syllabus safety:** Newly created taxonomy has zero weight until reviewed. Admin must assign valid weights and publish the affected exam's syllabus before committing rows. Publishing is never triggered implicitly by importing.
9. **Admin UI:** Exam creation has E and marks; Question Bank import has targets, stage preview, JSON edit/skip, commit/queue and refresh. Web assets and backend-public copies synchronized.
10. **Unchanged:** Part 15 billing/free-premium/player source, official brand/logo and 25 reference screens, Parts 01–14 historical code. GSM is still Part 16; Final QA/release remains Part 17.

## Verification performed (current container)

- Python portable source/contracts: **218/218 passed**, including previous 208.
- Standalone PHP domain test checks exact question identity across 4-choice NONE/DECLINE, explicit E skip vs real E, answer-conflict identity and 3-decimal acceptance/4-decimal rejection: PASS.
- PHP question-bank portable contract and hardening checks: PASS.
- PHP syntax: **321 files with zero parse errors**.
- JS syntax: **34 checked files with zero parse errors**.
- Web vs published asset copies (`exam-admin.js`, `question-bank.js`): byte-identical.
- Archive integrity: verified after packing.

## Important gates NOT verified

- Laravel vendor packages are not bundled in the current ZIP. No real Laravel/MySQL migrations or integration tests executed here.
- MySQL parent-scoped taxonomy and global fingerprint-row-lock concurrency must be tested with real simultaneous workers.
- Queued imports need the configured production queue worker, retry/dead-letter monitoring and capacity measurement.
- Admin must reconcile parent scoped taxonomy names/weights, publish affected syllabus + pattern, then approve draft assignments. *Not automatic publishing*.
- Legacy records with NULL `identity_sha256` need controlled backfill/reconciliation before expecting complete global matching.
- Existing/manual question-create paths are not yet forced through the central fingerprint ledger. Their cross-exam concurrency must be hardened before a production-wide global dedup guarantee.
- The earlier Part 15 Google Play/Cashfree sandbox, live production legacy migration and Android Gradle/device/screenshot checks remain unverified.
- Optional Mock-specific marking overrides, true XLSX embedded-image extraction and full Native UI parity testing are not implemented/verified by this change.
- No claims of completed production deployment or real payment migration are made.

## Required staging acceptance tests

1. Import 500 Group D questions, approve, publish; upload the exact same XLSX targeting Police: zero new canonical questions and 500 draft Police assignments (subject to pattern/syllabus compatibility).
2. Reupload same 500 Police questions: skip existing assignments without new records.
3. Same text/options with different answer => conflict and no overwrite. Same question with different target micro concept => mapping review, not an extra canonical copy.
4. Two concurrent imports of the identical question from different exams => exactly one central fingerprint ledger and canonical ID.
5. Import taxonomy names with repeated spaces/case and then repeat: existing parent-scoped nodes reused. Homonyms in different parents remain distinct. Unrecognized/ambiguous names block auto-merge.
6. E decline appears only as exam-defined explicit skip; actual fifth answer E remains a real response. Wrong/blank/skip correct fractional marking verified against 3-decimal policy snapshots.
7. Stage >500 question batch and run queue worker with retry; verify every row outcome, partial error correction, and independent review approval.

**Delivery:** cumulative source ZIP for development, not a production-ready signed Android package.
