# VertexExam VDAE — SDUI-06 Screen Presentation Integration Report

**Status:** Source Integration Candidate — **NOT** production-ready or complete 28-screen dynamic rendering.

## 1. Source baseline

- Based on: `VertexExam_VDAE_SDUI01_to_SDUI05_Native_Sync_Source.zip`.
- Preserves the native Android, Laravel, Admin and Website source from SDUI-05.
- Android app version increased from 36 (`2.0.15`) to 37 (`2.0.16`) because new native features need a newly installed app binary.
- New screen presentation channel is **disabled by default** and is opt-in with `-PvertexSduiScreenShells=true` after staging/device testing. HOME SDUI channel remains independent.

## 2. Route integration: exactly 28 Android routes

- **1 existing HOME**: original SDUI-05 full Native Compose HOME renderer with validated HOME V1 schema.
- **16 newly integrated presentational shells**: CENTER, MOCKS, RESULT, LEADERBOARD, HISTORY, WEAKNESS, CONCEPT, PRACTICE, RECOVERY, REVISION, ANALYTICS, BOOKMARKS, PROFILE, PLANS, NOTIFICATIONS, SETTINGS.
- **11 protected native core routes**: WELCOME, LOGIN, REGISTER, OTP, FORGOT, ADDRESS, ADDRESS_CHANGE, INSTRUCTIONS, PLAYER, REVIEW, EDIT_PROFILE. Admin drafts stay editable/storable; live shell publishing remains blocked.

The 16 new shells render **only** verified bilingual screen-level heading/subtitle, accent/density and up to two optional static explanatory notes. The original native screen is **always** rendered underneath with its original API calls, scroll state, filters, actions, and entitlement checks. Per-widget data bindings, hiding/reordering functional native sections, images, remote screens/forms, full Elementor-style layout and conditional access rules are **not** applied to Android by SDUI-06. Admin UI clearly labels this limitation.

## 3. New Laravel integration

- Migration `2026_11_12_000008_create_app_presentation_bundle_releases.php` creates separate immutable release and pointer tables. Does not modify the HOME release tables.
- `PresentationBundleSchema` validates 16-eligible, schema V2 staged drafts and projects only safe static screen text and appearance fields; strips private media IDs, dynamic data sources, targeting and actions; UTF-16 limits match native parser.
- `PresentationBundleReleases` provides conflict-safe separate versioned publish/rollback based on saved draft revision and global active version, mandatory reason and audit events.
- `DynamicAppPresentationController` provides role-guarded status, validation, publication, history and rollback APIs.
- `DynamicAppPresentationsController` exposes **published snapshots only**, never drafts, through fixed HTTPS endpoints:
  - `GET /api/v2/app/presentations/manifest?app_version_code=37&capabilities=screen_shell.v1`
  - `GET /api/v2/app/presentations/bundle?release=<VERSION>&app_version_code=37&capabilities=screen_shell.v1`
- Server responses include byte count, SHA-256 and ETag for immutable release verification. Incompatible old clients get unavailable/fallback.

## 4. New Android integration

- `ScreenPresentationSchema.kt`: strict schema V3 parser, 16 exact route/widget allowlists, max 256 KiB, explicit dimensions, allowed color/layout tokens, no executable action or untrusted URL field.
- `VdaeScreenPresentationRepository.kt`: fixed endpoints, bounded HTTPS fetches, release/version/hash validation, atomic offline snapshot, ETag, cached/native fallback and explicit server disable semantics.
- `VdaeScreenPresentationViewModel.kt` + `VdaeScreenPresentationWorker.kt`: foreground app/page-resume sync and optional scheduled background refresh; no student API token, answer or payment data.
- `SduiScreenShell.kt` + `NativeScreens.kt`: safer presentation-only wrapper around **existing** non-sensitive Native Composables. Auth, address, mock player, answer review and instructions remain in the protected compiled native branch.
- `VertexApplication.kt`: gated WorkManager schedule, canceled when disabled.

## 5. App Builder Pro changes

- 16 supported Screens: saved draft → safe schema validate → permissioned publish, with reason, revision and release status.
- 11 protected native Screens: draft-only with publish disabled; HOME keeps original full SDUI publish flow.
- Separate shell release list, rollback UI, and dashboard status. HTML/JS copies in `web/` and `backend/public/` remain identical.
- **Browser preview remains a simulation**; the native Draft Preview Code flow from SDUI-05 still supports HOME only. Do not confuse a successful server publish with confirmed device adoption.

## 6. Tests actually run on this source

| Test | Result |
|---|---|
| PHP syntax | 419/419 PASS |
| HOME schema PHP smoke | — PASS |
| Existing Builder smoke | 26 PASS |
| Advanced Builder smoke | 39 PASS |
| New publication projection contract | 107 PASS |
| New Browser mock API UI workflow | 12 PASS |
| Previous Browser regression (mock API) | 16 PASS |
| Cross-layer static contract | 20 PASS |
| Part 17 source preflight | SOURCE_CHECKS_PASS |
| Android Gradle compile and Kotlin unit tests | NOT RUN: Gradle 8.13 distribution inaccessible |
| Laravel PHPUnit / real migrations | NOT RUN: Composer `vendor/autoload.php` absent |
| Android physical device, offline and rollback drills | NOT RUN |

PHP smoke, Browser smoke and static source checks are **not equivalent** to compiled Android, Laravel integration, or device tests.

## 7. Deployment checklist (Staging FIRST)

1. Back up current DB and code. Deploy Backend + web/public assets from the same ZIP.
2. Install Composer dependencies in a suitable environment. Run `php artisan migrate --force` in staging; test new migration and rollback.
3. Run `php artisan test --filter=DynamicAppPart06ScreenPresentationTest` and all existing DynamicApp/Builder suites with a real test DB.
4. Build Android `versionCode 37` on a correctly configured Android SDK/Gradle machine. The new feature needs a newly distributed APK/AAB before remote presentation can work.
5. First run native UI and SDUI tests with `VDAE_SCREEN_PRESENTATIONS=false`. Then build staging only with `-PvertexSduiScreenShells=true`. Independently opt-in HOME via `-PvertexSduiRemoteHome=true` only when its SDUI-05 device tests pass.
6. Publish a saved WEAKNESS presentation from Admin. Confirm manifest, payload SHA-256, resulting Android header and unchanged weakness-related controls.
7. Switch offline, corrupt test cache, test version mismatch, background/foreground changes, roll back a presentation and ensure live mock player and OTP are unaffected.
8. Only enable in staged rollout after crash, accessibility, responsive, security and billing regressions pass.

## 8. Pending before calling SDUI-06 complete

- Implement screen-specific Compose widget/slot mappings for the 16 Full/Hybrid screens so widget order, styling and selected safe visibility apply to real native elements, not only a top-level decorative shell.
- Define legitimate restricted presentation-only controls for the 11 protected native screens, without permitting any exam/auth/payment logic override.
- Add real DEBUG native Draft Preview for non-HOME screens, with short-lived token authorization.
- Add verified dynamic asset delivery, approved live-data bindings and actual adaptive per-component design support where necessary.
- Execute full Gradle, Kotlin unit, Laravel PHPUnit, MySQL Migration, physical Android device and offline/release rollback tests.
- Produce final acceptance evidence and sign-off; server publish alone is not proof of install/device adoption.

**Production readiness:** Not established. This package is an **SDUI-06 Source Integration Candidate**. No remote code download, Kotlin injection or app-store code policy bypass is used.
