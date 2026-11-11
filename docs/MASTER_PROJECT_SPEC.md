# Vertex Exam — master project specification

**Date:** 2026-11-05. **Release:** `versionName=2.0.15`, `versionCode=36`. **Fixed scope:** 16 development parts, 25 native Kotlin UI screens. Primary domain: `vertexexam.in`. Legacy Android appId seen in ZIP: `in.vertexexam.app` (verify with Play Console signing before release).

## Product surfaces

1. Native **Kotlin + Jetpack Compose** Android — no Expo/React Native/WebView wrapper.
2. Responsive public website and authenticated student web on same Laravel API.
3. Responsive Advanced Admin Panel with 15 top-level management groups and permission-controlled operations.
4. Laravel 12 backend / MySQL compatible persistence; queue workers, scheduled jobs, object storage and CDN as required.
5. GSM village activation and eligible student entitlements; no automatic access without verified eligibility.

## V1 includes

Registration/Login with WhatsApp number, MSG91 WhatsApp OTP and secure password alternative; exam taxonomy; multilingual question bank; full/subject/topic/expert/PYQ/live mocks; results, reviews, rank/leaderboard; Weakness Detection V2; adaptive Smart Practice; recovery verification; spaced revision; billing/entitlements; village/GSM; student profile, settings, notifications, support, web and admin.

## Explicit V1 exclusions

Community, Vini Chat, Jobs, Jobs Alerts, Jobs Admin, referrals and partners (including associated screens, APIs, jobs and admin). Video Learning/YouTube link manager deferred to **V1.1**. No direct video uploads in future YouTube-only feature.

## Architectural principles

- API and server own student identity, plans/entitlements, test timers, scoring, randomization seed, attempts, verification and authoritative learning records.
- Domain/feature boundaries rather than one huge controller/component. Use PHP services and Android feature modules with repositories + use cases + ViewModels.
- Designs faithfully reproduce each approved reference's logo, icon, illustration, header, card, color, typography and interactions. No embedding screenshots in UI to fake fidelity.
- Accessibility, local font/display scaling and device window size trump literal pixel coordinates. Preserve visual hierarchy and required assets under adaptive reflow.
- Standardize component semantics across web/admin/android; respect user theme/language and safe areas.
- Everything tied to APIs, persisted state, honest error handling; no dead buttons or fake business data in production.
- For tests: fixtures are mock/illustrative and clearly marked; production contents must be API-provided.

## Source of truth order

1. Explicit latest user requirements (this release/version, native Kotlin, 25 approved designs and dropped modules).
2. Approved screen visuals for visual geometry/assets (after original source PNGs are obtained).
3. Versioned domain rules/contract docs and tests.
4. Legacy ZIP for data and behavior migration only — never implicitly import legacy job/chat/referral modules.

## Acceptance/release blockers

All 25 screen visual checklists; all test/player and billing paths; Android package/signing compatibility; MSG91 template deliverability with approved sender; data migration reconciliation; responsive/zoom and accessibility tests; privacy/security; correct version 2.0.15/36; backup and rollback drills. Do not claim that Part 01 scaffold is the full delivered app.
