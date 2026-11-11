# Vertex Exam — Part 15 Player & Premium Upgrade (2026-11-06)

## Approved scope
- Only two access tiers: Free and Premium, **no trial / no ads**.
- Android app purchases **only via Google Play Billing** (reuse `premium_monthly_129`, `premium_half_yearly`, `premium_yearly`); website purchases **only via Cashfree**; server-verifiable unified entitlements and legacy billing/migration from base Part 15 retained.
- GSM remains **Part 16**; release/security/production QA remains **Part 17**.

## Free / Premium rules
- Free: a first eligible regular Mock immediately, then configurable one regular Mock every seven days; all limits enforced server-side, across Android/Web.
- **Expert Mock is visible but Premium-locked**; direct API start fails for Free. Live Mock follows separate published/admin schedule/free flag; not a regular Free Mock quota consumer.
- Free: 10 shared subject+topic Practice questions per day, midnight **Asia/Kolkata**; weakness/coverage-gap/mixed smart practice, recovery/revision and detailed learning features Premium-only.
- Free: released normal result, first configurable five wrong-question basic review entries (without advanced explanations), top one weak subject preview from real scored evidence (when sufficient); Premium full released review/analytics/weakness. Admin can set quota, preview and review limits.
- A student's session creation records `access_tier_at_start`; Premium sessions do not later use up Free quotas when the account expires. Historical sessions without reliable tier evidence retain NULL and are not retroactively classified by guesswork.
- Free can bookmark in Mock/Live/Practice; all bookmarks persist by authenticated student and canonical question revision, across renewal/upgrade/expiry. Premium-only collection/Library, locked upgrade CTA for Free. No result/explanation leak through bookmarks.

## Player rules
- **Three separate experiences** with shared components: Mock; Live Mock; Practice. Mock/Live answers/red-green/explanations stay embargoed until authorized result release; Practice gets correct/wrong, immutable feedback only **after server-accepted saved answer**. Recovery verification does not get early feedback.
- Old-style Mock actions: Mark & Next, Clear, Save & Next, Previous/Next, submit summary and server timer. All have ONE Question Palette button, horizontal question number strip, saved/marked/blank/explicit-decline/current palette indicators.
- English and Hindi stem and every option shown **simultaneously** (EN then HI) when both present, otherwise whichever exists, identical text de-duplicated; **no subject hardcoding** or forced language switch. Secure private media in active/released states, with full-width scroll; diagrams/tables never force entire page overflow.
- Header+footer fixed to player viewport, only question/answer/explanation center scrolls; horizontal number strip scrolls independently; responsive phone/tablet/desktop/landscape, safe-area support.
- Explain with AI HI/EN buttons only when authorized stored explanation exists; circular loading then progressive typing, autoscroll near bottom but respect manual scroll. No 'pre-prepared' UI label and no skip-animation/full-text toggle.
- Report Question always in Practice (before/after answer), only in released Mock/Live answer review; server validates session ownership and publication/Free review access.

## Changed surface areas
- `backend`: FreePremiumPolicy; AttemptEngine; PracticeSessionService+Controller; MockCatalogController; StudentWeaknessController; TestResultController; StudentPlayerUtilityController; routes; AdminBillingController; BillingPlanSeeder; bookmark and access-tier migrations.
- `web`: `student-player.js`, `student-player-upgrade.css`, `student-app.js`, `student.html`, `admin-panel.js`. Web assets exactly synced to `backend/public/` deployment copies.
- `android`: new/updated NativeState, TestPlayerScreen, UpgradedReviewScreen, TestCatalogScreens, LearningScreens, AccountScreens and navigation. These are **source-level** changes; real Android Gradle compilation was not possible in this environment.
- `tests`: JS executable bilingual/XSS checks, regression source-policy checks, Kotlin JVM session-policy test, seven Chromium offline UI fixture layouts.

## Verification
- Python source-contract regression suite: **208 / 208 passed**.
- PHP lint: **314 PHP files passed** (recheck exact number if adding more PHP later).
- JS syntax: **36 / 36 passed**.
- Kotlin JVM `SessionWirePolicy` verification: **passed**.
- Chromium local *in-memory model fixtures* with genuine upgraded `StudentPlayer.render`: 320×640, 393×852, 820×1180, 1366×768, Mock 393×852, landscape 640×360, 320×568: **7/7 layout fixtures passed**. Screenshots in `docs/qa/player_fixture_evidence/`; these are **NOT** production/backend or Android screenshots.

## NOT VERIFIED / mandatory gates for production
1. Native Gradle assemble / compile, device tests, Accessibility/TalkBack, 25 original reference image screenshot parity and 200% font scaling.
2. Laravel/MySQL end-to-end seeded DB tests, migrations/rollbacks under real MySQL, actual queue/scheduler operation, concurrent saves, quota boundaries and premium overlap/expiry.
3. Google Play license/sandbox payment/RTDN; Cashfree sandbox webhooks/refunds; credentials and app signing.
4. Actual legacy production DB reconciliation/cutover; no real student/account/payment data were migrated.
5. Security penetration and load testing; final app release checks (Part 17).

**Do not mark Part 15 as production-ready solely because source checks and offline visual fixtures passed.**
