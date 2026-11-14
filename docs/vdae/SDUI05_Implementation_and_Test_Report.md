# VertexExam VDAE — SDUI-05 Source Implementation Report

**Date:** 12 November 2026  
**Input:** SDUI-01…04 CompletionPass Source ZIP  
**Status:** SOURCE INTEGRATED / STAGING VALIDATION REQUIRED — **NOT PRODUCTION VERIFIED**

## Purpose and design boundary

SDUI-05 connects the **published HOME schema V1** to the native Kotlin Compose renderer. It does not expose arbitrary code execution and does not convert the app to a WebView. The other 27 screens remain native and/or staged-design-only. Player, mock scoring, practice, OTP and billing code paths were not changed.

## Source changes delivered

| Area | Implemented source behavior |
|---|---|
| Kotlin `VdaeRemoteRepository` | Dedicated no-bearer HTTPS client, published manifest polling, 60-second foreground throttle, allowed HOME-only route, no off-host redirects, bounded download. |
| Kotlin `VdaeReleaseContract` | Explicit manifest schema, required capability list, version/path/bytes/digest validation, verified downloaded document consistency. |
| Persistent cache | Android `AtomicFile`, no-backup storage, SHA-256 revalidation, current + previous good snapshots, bundled native fallback, explicit server-unavailable handling. |
| UI activation | Remote HOME only when explicitly enabled in the APK build. Existing native HOME is fallback; no PLAYER/Exam/Billing rendering changes. |
| Foreground/background | HOME resume check plus 12-hour opportunistic WorkManager check. Scheduled worker is removed if a later APK disables the feature. |
| Preview | Authorized Admin issues a random **128-bit, one-time, 10-minute** saved HOME draft code. DEBUG build enters code as POST body, checks Schema, renders native components; private native slots become inert preview placeholders and navigation is disabled. No draft code is written to public CDN. |
| Laravel API | `POST /api/v1/admin/dynamic-app/preview/issue` (permission: `dynamic_app.manage`), `POST /api/v2/app/preview/redeem` (one-time; no-store), `GET /api/v1/admin/dynamic-app/diagnostics` (permission: `dynamic_app.read`). Existing published `manifest` / `screens/HOME` reused unchanged. |
| DB | Additive `app_preview_tickets` migration; hashed tickets, expiry, consumed marker, issuing admin, immutable validated draft snapshot, audit issuance, bounded pruning. |
| Admin | `Native Preview Code` toolbar button for saved HOME drafts; one-time code dialog; server-release diagnostics; existing 28-screen manager preserved. Files mirrored in `web/` and `backend/public/`. |

## Source files added (principal)

- `android/app/src/main/java/in/vertexexam/app/data/VdaeRemoteRepository.kt`
- `android/app/src/main/java/in/vertexexam/app/data/VdaeReleaseContract.kt`
- `android/app/src/main/java/in/vertexexam/app/data/VdaeRefreshWorker.kt`
- `android/app/src/main/java/in/vertexexam/app/ui/VdaeHomeViewModel.kt`
- `android/app/src/test/java/in/vertexexam/app/data/VdaeReleaseContractTest.kt`
- `backend/app/Http/Controllers/Api/V1/Admin/DynamicAppPreviewIssueController.php`
- `backend/app/Http/Controllers/Api/V2/DynamicAppPreviewRedemptionController.php`
- `backend/database/migrations/2026_11_12_000007_create_dynamic_app_preview_tickets.php`
- `backend/tests/Feature/DynamicAppPart05PreviewTest.php`
- `scripts/vdae05_source_verify.py`
- `scripts/vdae05_native_preview_browser_smoke.py`

Principal changed files include: `android/app/build.gradle.kts`, `android/app/src/main/java/in/vertexexam/app/VertexApplication.kt`, `android/app/src/main/java/in/vertexexam/app/ui/SduiHomeHost.kt`, `backend/routes/api.php`, `backend/app/Http/Controllers/Api/V1/Admin/DynamicAppController.php`, and mirrored App Builder HTML/JS assets.

## Installation and staging verification

**Do not enable the remote HOME in a production AAB on the basis of source-only QA.** First validate your staging Laravel database, admin roles and actual Android devices.

1. Restore the updated source and stage on a separate test environment. Run `composer install` in `backend/` using the existing lockfile. Configure staging `.env` privately, never package secrets.
2. Apply additive migrations: `php artisan migrate --force` (with backups and the standard release procedure).
3. Run `php artisan test --filter=DynamicAppPart05PreviewTest`, plus `DynamicAppPart03Test`, `DynamicAppBuilderPart04Test` and `DynamicAppBuilderCompletionTest`.
4. Compile a **DEBUG test APK** against staging; for example: `cd android && ./gradlew :app:assembleDebug -PvertexApiBaseUrl=https://staging.example.com/api/v1/ -PvertexSduiRemoteHome=true`. The URL must be the real staging HTTPS host.
5. In Admin → App Builder Pro → HOME, save a V1-compatible draft, click **Native Preview Code**, and enter that code in the DEBUG APK's HOME → **Preview code** dialog. Validate the result on a real phone. Preview allows only native component rendering; real native slots are placeholders.
6. Publish HOME using the existing Admin workflow. On the test Android HOME, verify manifest update, downloaded SHA/bytes, rendered order, and prior release fallback after disconnect.
7. Run **rollback drills**, corrupt JSON/digest network tests, app-version compatibility, app relaunch after offline, large Hindi fonts, login transitions, resume running mock, scoring/billing regression, and crash/performance checks.
8. **Only after QA evidence exists**, explicitly enable the release build with `-PvertexSduiRemoteHome=true`. Without the property the existing HOME stays active by default. Rollback of a server layout cannot remotely replace an APK.

### Privacy and release constraints

- No student access token is attached to the public VDAE polling channel. No score/answer/payment changes are permitted by the UI schema.
- One-time debug preview ticket is kept as a SHA-256 hash in the database and cannot be redeemed twice. Ticket code itself is never logged or included in a URL.
- Admin diagnostics report the **server published snapshot only**, not actual device adoption; no client device telemetry is collected by this phase.
- Only `HOME` is in the native V1 parser. Non-HOME screen drafts, themes and navigation drafts are **not** live Android changes yet.
- This phase does **not** provide Firebase push invalidation, staged user rollout, real-device telemetry, crash-loop automatic rollback, global themes, or the 27 other screen renderers. These require subsequent tested work.

## Validation performed here

| Check | Result |
|---|---|
| Backend PHP syntax | 412/412 PASS |
| HOME schema PHP smoke | 21/21 PASS |
| Builder PHP smoke | 26/26 PASS |
| Advanced Builder PHP smoke | 39/39 PASS |
| Browser UI regression, mocked API | 16/16 PASS |
| New Browser Preview Code UI, mocked API | 5/5 PASS |
| SDUI-05 static source contract | 34/34 PASS |
| Original Part 17 source preflight | `SOURCE_CHECKS_PASS` |
| JavaScript syntax (both public copies) | PASS |
| ZIP integrity / prior file preservation | See separate package verification report |
| Android Gradle build, emulator, hardware | **NOT RUN**: Gradle 8.13 wrapper distribution cannot download (`UnknownHostException` in offline environment). |
| Laravel PHPUnit and MySQL migrations | **NOT RUN**: `backend/vendor/autoload.php` absent. Tests were written but cannot be counted as passing. |

**Final decision:** SDUI-05 is a source-integration candidate, not a verified production release. HOME pull-sync and restricted Compose preview are implemented in source but device behavior must be measured and signed off on staging. SDUI-06 integrates other screens after those gates succeed.
