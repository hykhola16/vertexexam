# Vertex Exam — Parts 01–04 deep-audited source status

## Exact release identity
- Android `applicationId=in.vertexexam.app`, `versionName=2.0.15`, `versionCode=36`.
- **25/25 PNG design reference assets are included**; hashes/PNG decoding verified.
- 16-part plan remains unchanged. Video Learning/Jobs/Community/Vini/Referrals/Partners are not in V1.

## Part 01 — design / Android / website foundation
- Source created: Kotlin Compose design-system and adaptive size policy, Android showcase Activity, web/student/admin static previews.
- Audit improvements: Kotlin compiler-options DSL moved to project scope, window-insets and keyboard-safe layout, OS dark-mode default plus semantic foreground contrast, Android cleartext disabled, optional Gradle wrapper bootstrap scripts.
- **Not completed:** 25 finished functional Android screens. Assets are source references only. Official Gradle wrapper binary jar and full Android build require a Gradle/Android environment.

## Part 02 — Laravel API/infrastructure foundation
- Source created: Laravel 12, core MySQL migrations, Sanctum, RBAC, settings encryption, audit logs, private media, queues/scheduler, backup tools, health and CI.
- Audit improvements: queue/scheduler included in readiness condition, Sanctum global-expiry mismatch fixed, trusted bootstrap admin path now requires explicit phone-possession attestation and produces a login-capable admin user.
- **Not completed locally:** Composer vendor install, actual Laravel application boot, SQLite/MySQL migration execution, worker and backup/restore drills.

## Part 03 — authentication source
- Source created: phone/password login, WhatsApp registration/login/reset, purpose-specific OTP challenge + hashing, MSG91 adapter, deliveries, session revocation, admin account controls, deletion request, profile.
- Audit improvements: prohibit verify while provider send queued/failed; daily OTP budget includes resends; stale job generation guarded; reset invalidates previous reset grants/login-reset OTPs; session budget, fifth-failed OTP HTTP 429 with persisted lockout counters, optional verified-email flow (unverified claims remain `pending_email`, not `email`), MSG91 admin enable and configuration-status endpoint.
- **Not completed locally:** live MSG91 sender/template approval and delivery receipts; Laravel PHPUnit integration on database; actual Android authentication screen UI (Part14).

## Part 04 — independent exam syllabus source
- Source created: `exams`, per-exam `exam_subjects`, master/category topics, micro concepts, composite foreign keys, prerequisites, difficulty profiles, weighted syllabus, immutable snapshots, admin CRUD, published-only student APIs, responsive development editor.
- Audit improvements: bounded-query tree builder (no N+1 per topic), revision increment on every edit, revision-guarded publish, immutable snapshot model guard, active-ancestor validation for prerequisites, status/audit checks.
- **Not yet built (per 16-part plan):** question bank and exam-specific question pool (Part05), mock builder (Part06), mastery/weakness/practice/recovery engines (Parts09–11), production Admin (Part12), student website (Part13), 25 finished Compose screens (Part14).

## Automated checks and limitations
- `reports/DEEP_AUDIT_PARTS_01_04.md` and `reports/FILE_BY_FILE_AUDIT.csv` provide exact file inventory, findings and test evidence.
- PHP syntax, independent PHP policy assertions, Python source/unit tests, JS syntax, JSON/XML/PNG checks and static browser layout tests can run in this environment.
- **Not verified:** end-to-end Laravel/MySQL, real email/MSG91 delivery, Android Gradle/SDK build. No Composer vendor directory, PHP PDO database driver, Gradle wrapper jar or SDK is supplied by this container. These are remaining release gates, not silently passed tests.

Read `README_FIRST.md` and `docs/DEEP_AUDIT_RETEST.md` before using the source. Do not deploy before required integration/runtime checks pass.

## Part 05 — Exam Question Bank implementation (Nov 5, 2026)
- Implemented source: exam-scoped QuestionBank schema, per-exam/pattern/subject/concept assignments, revisions, options, published response policy, independent review, explicit sharing, import/preview/atomic commit, private media reference, question reports and approved pool.
- Fifth option modes: none (A–D), decline (A–D plus E explicit skip), answer (A–E true choices). Blank is a separate response state.
- Authoring/admin: API-connected responsive development Question Bank UI; NOT finished production Admin (Part12).
- Test evidence: `reports/PART_05_VERIFICATION.md`, 25 original PNG SHA256 comparisons.
- Pending release gates: actual Composer dependency installation; Laravel MySQL migration & integration tests; Excel XLSX runtime import; live browser API via Laravel auth; native Kotlin app screens (Part14).


## Part 05 — Deep re-audited source revision
- Fixed stale import batch vs published syllabus/pattern, stale drafts at submit/review, per-exam composite version FKs, identity-level duplicate checks, E/blank classification validation, immutable source history and marking source reference on publish.
- Added student question report submission, full import validation row display in admin, question image upload inputs, reports/review queue, pagination and policy revalidation UI.
- Added Feature regression tests and portable policy/fingerprint checks. The Feature tests are **written but not executed locally** without Composer and PHP database extensions.
- See `reports/PART_05_REAUDIT_FINDINGS.md` and `docs/PART_05_REAUDIT_RUNBOOK.md` for precise scope, tests, migration caveats and blockers.

## Part 06 — Mock Builder & Live Scheduling (source implemented)
- Added Laravel migration 000014, models, exam-scoped assembler, auto/manual/hybrid slot selection, failed-pool reports, frozen question snapshot/marks/paper version SHA-256, client preview, live schedule/reschedule/cancel and audit.
- Added responsive API-connected development Admin mock builder with approved-question picker and published-only student metadata API.
- 25 original PNG references unchanged, one functional native Android screen still NOT completed in this phase.
- Portable domain, static source, browser mocked API tests run. **Laravel/MySQL integration/Composer install and signed Android build remain unexecuted release blockers**. See Part 06 docs/reports.

## Part 07 — Student Mock & Live Attempt Engine (source implemented)
- Migration 000016: attempts, frozen attempt question/order + option map, visited/saved responses, idempotency receipts, immutable final submission receipt and audit events with exam-scoped compound foreign keys.
- APIs: start/resume, self attempt listing/state, heartbeat, safe question delivery, visit, autosave/clear/review, secured per-question image, submit; read-only Admin monitoring.
- Policies: server UTC deadline, max attempts, Live schedule admission (30-second no-late-join start grace), per-attempt A–E option shuffle, E-decline vs blank vs real E, fail-closed non-free tests before Part 15.
- Implemented responsive API-connected development browser player harness (not replacement for reference Screen 10 / native Compose Part 14).
- Verified in container: portable domain assertions, inherited Parts 01–06 regressions, PHP/JS syntax, original 25 PNGs and 320/390/768/1440px static layout. Runtime MySQL/PHPUnit tests are **written, not executed in this environment**.
- Next: Part 08 Results, Answer Review, Leaderboard and Analytics; then Parts 09–11 weakness/recovery.
- Docs: `docs/PART_07_*`, `reports/PART_07_VERIFICATION.md`, CI `.github/workflows/backend-part07.yml`.


## Part 08 — Result, Answer Review, Leaderboard, Analytics (source implemented)
- MySQL migration 000018: result evidence and immutable revisions/items, release policies, disputes, leaderboard versioned snapshots and audit. Total scores in signed BIGINT millimarks to avoid overflow.
- Deterministic ResultScorer from Part 07 immutable receipt and Part 06 frozen paper. Correct/wrong/E-decline/E-actual-answer/visited-blank/not-visited distinguishable; blank penalized once, displayed and canonical option labels validated.
- `ResultEngine`: idempotent calculation, strict response/frozen paper verification, student answer review with shuffled option order, subject/topic/concept/difficulty observed performance, cross-mock trends, immutable audited re-evaluation, dispute workflow, result/review release policies and live ranking with tie rank and ECDF percentile.
- Restricted Student/Admin APIs, RBAC, schedule/CLI pending-result calculator, mobile responsive admin result view. Existing 25 PNG design references unchanged.
- Portable scoring, browser UI mocked APIs, previous Parts 01–07 regression and PHP source syntax passed locally. Laravel/MySQL PHPUnit Feature tests and live runtime **NOT RUN**; full responsive Native Kotlin design still scheduled in Part14. Reliable per-question timing is unavailable from old visit-only events; no invented times.
- Refer to `README_FIRST.md`, `docs/PART_08_API_CONTRACTS.md`, `docs/PART_08_SETUP_AND_RUNTIME_GATES.md`, `reports/PART_08_IMPLEMENTATION_AND_VERIFICATION.md`.
