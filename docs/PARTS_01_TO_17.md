# Vertex Exam — full 16-part development map

Parts form a staged acceptance workflow. A later Part may add modules and files to previous components. Implement feature-specific admin CRUD progressively, then unify them in Part 12.

## Part 01 — Architecture, Design System & Foundation

**Work packages:** Repo skeleton, 25-screen/asset registry, design tokens, native Compose core components, adaptive policy, Laravel API scaffold, responsive web/admin demo, authentication specification, DB/API blueprint, CI/tests.

**Deliverable:** Repo + runnable static UI preview + Kotlin/Laravel source and docs.

**Done when:** Reference manifest verified, code syntax/contract tests pass; build limitations disclosed.

## Part 02 — Laravel Backend Platform

**Work packages:** Laravel 12, MySQL, roles, Sanctum, versioned APIs, queues, scheduler, storage/CDN, cache, security/observability/backup.

**Deliverable:** Backend running with migrations and health APIs.

**Done when:** Database migration, integration and health tests pass.

## Part 03 — WhatsApp Authentication & Student Accounts

**Work packages:** MSG91/Meta WhatsApp OTP register/login/reset, mobile/password login, optional email, templates, throttling, sessions, profile, deletion.

**Deliverable:** Working web/mobile authentication APIs + support controls.

**Done when:** OTP purpose/rate/fallback tests; live template checks; sessions secure.

## Part 04 — Taxonomy, Exams & Syllabus

**Work packages:** Exam, subject, master/category/micro-concept, prerequisites, cross-exam mappings, bilingual names, blueprint/weightage, versioning.

**Deliverable:** Exam taxonomy API + admin CRUD.

**Done when:** Referenced concepts valid, hierarchical integrity tests pass.

## Part 05 — Question Bank & Quality

**Work packages:** Manual/bulk JSON/CSV/XLSX import, bilingual answers/explanations, image/math, difficulty, PYQ, duplicates, tags, review/version/history.

**Deliverable:** Quality-assured question bank + import validation.

**Done when:** Answer key/cross exam mapping/duplicates verified.

## Part 06 — Mock Builder & Live Scheduling

**Work packages:** Full/subject/topic/expert/PYQ/live blueprints, selection and difficulty, grading, negative marking, preview, publish, access, schedules.

**Deliverable:** Admin test composer + published mock endpoints.

**Done when:** Blueprint deterministic, no invalid question assignment.

## Part 07 — Mock / Live Test Attempt Engine

**Work packages:** Server authoritative timer, saved answer states, question palette, Mark Review, online/offline sync, resume, submit idempotency, lock/expiry, concurrency.

**Deliverable:** Reliable attempt engine used by web & Kotlin.

**Done when:** Crash/network/late submit/race load tests pass.

## Part 08 — Results, Review & Analytics

**Work packages:** Server grading, negative marking, review/explanation, score/accuracy/time, history, live leaderboard, trends, question analytics.

**Deliverable:** Results/answer review APIs + basic web/admin views.

**Done when:** Reproducible grade and tamper tests pass.

## Part 09 — Weakness Detection V2

**Work packages:** Difficulty/behaviour/evidence, calibrated confidence, mastery/coverage separation, root cause, misconception, learning velocity, versioned reason codes.

**Deliverable:** Weakness engine + audit trail.

**Done when:** Controlled simulation & low-evidence edge cases pass.

## Part 10 — Adaptive Smart Practice

**Work packages:** 20-question pack (default 13 weakness + 7 coverage), freshness, difficulty, prerequisite, diagnostic/exploration, session sync and priority.

**Deliverable:** Smart set generator + practice APIs.

**Done when:** Selection trace, repeat fallback and eligibility tests pass.

## Part 11 — Recovery & Revision

**Work packages:** Fresh-question independent recovery, delayed recheck, verified mastery, recency/retention/revision queues, schedules, reminder events.

**Deliverable:** Recovery/revision services + state history.

**Done when:** No unrelated mock can verify; no unseen question shortage misclassified.

## Part 12 — Responsive Advanced Admin

**Work packages:** 15 management groups, role permissions, student/admin analytics, content/mocks/intelligence rules/MSG91/GSM/billing/settings/security/logs.

**Deliverable:** Complete responsive admin routes and workflows.

**Done when:** 320–1920px + zoom, CRUD security, keyboard/CI checks pass.

## Part 13 — Public & Student Website

**Work packages:** SEO/landing, student dashboard, mock/practice/results/recovery/account/billing, responsive components, API sync.

**Deliverable:** Production-responsive website + student web.

**Done when:** Desktop/mobile/tablet/zoom reflow, E2E tests pass.

## Part 14 — Kotlin Native Android 25 Screens

**Work packages:** Implement every approved source reference; image/icon parity; Compose navigation; Hilt/Room/Retrofit/WorkManager; theming and scaled phone/foldable/tablet.

**Deliverable:** Native Kotlin Android app UI + screenshot regression tests.

**Done when:** 25/25 visuals and functional flows pass on supported windows.

## Part 15 — Google Play, Website Cashfree, Unified Premium & Legacy Migration

**Work packages:** Native Android Google Play Billing **only**; student website Cashfree **only**; three existing Play products; server-verified provider billing; secure Google Pub/Sub RTDN and Cashfree webhook processing; centralized entitlements, renewals/refunds, admin plan limits; legacy encrypted snapshot/archive, reviewed identity mapping and provider-verified legacy subscriptions.

**Deliverable:** Cumulative verified-billing source, migration tooling, provider test runbooks and source audit. The actual external credentials, provider sandbox purchases, production DB snapshot and Android device build remain external release gates.

**Done when:** Google Play license test purchases and restore, Cashfree sandbox checkout/refunds, MySQL migration, historical reconciliation and rollback tests have been independently demonstrated. Source-only tests are not completion evidence for live billing.

## Part 16 — Vertex Exam Gram Shiksha Mission (GSM)

**Work packages:** Village registration, payment and verification, GSM village membership and eligibility, invoice, annual service, admin review and reports. **No GSM execution in Part 15.**

**Deliverable:** GSM website, database, verified provider integration and eligibility workflow.

**Done when:** Registration→payment→approval→student eligibility tests and reversal/renewal tests pass.

## Part 17 — Security, QA, Release & Deployment

**Work packages:** Load/security/E2E, 25-screen native screenshot parity, font scale/accessibility, real Android devices, backups, Google Play signing and upload, signed AAB v2.0.15(36).

**Deliverable:** Verified release artifacts and rollback plan.

**Done when:** No P0/P1 blockers; all production, integration, screenshot and store gates pass.

## Critical dependencies

- 01 → 02 → 03 and 04. Question data (05) depends on taxonomy (04).
- 07 depends on 05–06 and feeds 08. 09 depends on 07–08 telemetry. 10 depends on 09. 11 depends on 10 and independent assessment.
- 12–14 consume established APIs and design tokens. 15 must reconcile identity and billing across surfaces; 16 adds GSM entitlements; 17 is continuous QA plus final release.

**V1 exclusions** remain off throughout all parts; no legacy features copied just because they exist in the ZIP.


## 8 Nov 2026 Part 17 source closeout correction
The Part 17 cumulative release-candidate source merges the **LGD branch** and the **Legal release branch**, which had diverged. Source/portable tests, public asset parity and browser mock checks are not substitutes for vendor-installed Laravel + MySQL, Play/Cashfree sandbox or native Android device E2E. See `docs/PART17_FINAL_INTEGRATION_RUNBOOK.md` and `reports/PART17_PRODUCTION_GATE.json`. The actual production release remains **NO-GO without external evidence**.
