# VertexExam VDAE — SDUI-06C Deep Native Functional Integration

**Status:** Source Integration Candidate. **Not production-ready or Android-device verified.**

This is additive to the prior `SDUI-06B` source. The primary goal is to preserve compiled Kotlin/Compose business actions while letting the VDAE admin release reorder/style *actual native sections* instead of merely adding separate decorative presentation cards. No WebView, executable remote code, free-form HTTP action, or override of Play Billing/OTP/Scoring was introduced.

## Implemented in source

### 1. Actual compiled-section presentation (15 of the 16 Full/Hybrid non-HOME screens)

- `CENTER`: exam categories, exam actions.
- `MOCKS`: filter, exam picker, published mock cards and locked Premium actions.
- `RESULT`: score, verified score graphic, breakdown and answer-review navigation.
- `LEADERBOARD`: rank, verified leaderboard rows, pagination.
- `HISTORY`: status filter, attempt cards, released result shortcuts.
- `WEAKNESS`: severity indicators, verified evidence, Practice/Recovery links.
- `CONCEPT`: concept summary, evidence and practice link.
- `PRACTICE`: resume, real mode selector, subject/topic selectors, quota-protected start button.
- `RECOVERY`: resume, eligible concept rows and scheduled revision link.
- `REVISION`: due summary and native revision actions.
- `ANALYTICS`: native metric cards and verified progress chart.
- `BOOKMARKS`: local search, Premium lock, native saved question cards.
- `PROFILE`: real account/profile panel, exam picker, settings/navigation.
- `NOTIFICATIONS`: local category filter, empty state, native read actions.
- `SETTINGS`: preferences, support, privacy/account deletion safeguards.

**How it works:** `NativeFunctionalSections` receives **compiled** `NativeFunctionalSlot` closures and reorders them by approved `PresentationWidget.id`. It applies verified presentation style, localized headings, SHA-verified images, and display-only native state labels. Protected workflows remain visible even if the admin hides a design widget. No arbitrary Kotlin actions can be added by JSON. Keys preserve Compose slot identity through reordering.

**16th screen `PLANS`:** Existing Google Play Billing / product and entitlement logic remain compiled. Only the previously available safe presentation shell is used. Its actual purchase cards are **not** yet deep-reorderable. All 11 other protected Native routes remain restricted to safe theme tokens.

### 2. Native Preview fidelity — source changes

- DEBUG-only one-time `VDAE-...` code continues to be required for saved draft preview.
- Supported 15 screens render their **real compiled Native UI**, using already-loaded state snapshots. Native mock/OTP/payment actions are **not** executed by preview interactions. A pointer-interception layer and cleared semantics protect preview from taps/accessibility action activation.
- Verified draft images (up to 256 KiB per image and 512 KiB cumulative) are transferred **once** in the one-time no-store preview response. The image is matched to an approved media descriptor, validated by digest/size/dimensions and decoded in memory; no public draft-image URL is created.
- Large draft images are omitted from this one-time preview and must be checked with an appropriate device/image QA workflow. The native preview is not a completed device screenshot parity test.
- `PRACTICE`'s side-effectful subject refresh is suppressed during read-only preview.

### 3. Approved data adapters

Android state-only adapters now recognize all previously approved symbolic source names: `exam_catalog`, `mock_catalog`, `attempt_summary`, `weakness_summary`, `revision_summary`, `progress_summary`, `plans_summary`, `bookmark_summary`, `leaderboard_summary`, and `notification_summary`. They read the relevant `NativeUiState`/already-loaded repository results for the current page and return **no fabricated metrics** when not loaded. Real native charts, filters, scoring and purchase state continue to use their existing ViewModels.

These are **display summaries**, not a complete replacement of all repository/domain data bindings. In particular, Google Play product/price cards remain controlled by Billing, not by the declarative schema.

### 4. App/backend compatibility

- Android `versionCode`: **39** (previous: 38).
- Published presentation schema: **4**, minimum native version: **39**.
- Client/server capability: **`screen_widgets.v3`**.
- Previously released v38 bundles are **not** delivered as compatible v39 bundles. The administrator must republish from saved drafts after deploying the updated backend. Until then the app uses its native fallback.
- Existing HOME renderer and release pipeline are independent; the new screen-shell feature still needs explicit build opt-in `-PvertexSduiScreenShells=true` following staging/device testing.

## Test results and gaps

| Check | Outcome |
|---|---|
| PHP lint | 420/420 PASS |
| Kotlin PSI parser | 45 Kotlin source files, 0 syntax errors |
| SDUI-06C source contract | 57/57 PASS |
| Existing V4 PHP presentation contract | 154/154 PASS |
| Builder smoke checks | 26/26 + 39/39 PASS |
| HOME schema smoke checks | PASS |
| App Builder browser mock-API flow | 12/12 PASS |
| Part 17 source preflight | `SOURCE_CHECKS_PASS` |
| Source ZIP CRC and preservation | PASS |
| Android Gradle/Compose compilation | **NOT RUN:** Gradle 8.13 wrapper download failed DNS (`UnknownHostException`) |
| Laravel PHPUnit + real MySQL migrations | **NOT RUN:** local Composer/MySQL integration prerequisites not available |
| Native preview, images, offline/rollback real-device QA | **NOT RUN:** no Android emulator/physical device available |

**Source/PSI parser tests do not prove Kotlin type-checking, Compose runtime fidelity, safe gesture handling in TalkBack, database migrations, or production readiness.**

## How to verify on your Windows staging computer

1. Back up the current project, its database and uploads. Extract this ZIP to a *new staging folder*, not over a running production directory.
2. In `backend`, install the versions in `composer.lock`, configure staging `.env` (never copy production secrets to an untrusted environment), run `php artisan migrate --force` **only against staging**, then run the Laravel dynamic-app/preview Feature Tests.
3. In `android`, build using your installed Android SDK and Gradle Wrapper: `gradlew.bat :app:assembleDebug -PvertexSduiScreenShells=true -PvertexApiBaseUrl=https://YOUR-STAGING-HOST/api/v1/`. Use an actual staging URL.
4. Confirm supported admin drafts publish with capability `screen_widgets.v3`. Use the one-time Preview Code on a debug test device. Verify that section order, localized labels, native charts/actions, images and responsive layouts match the approved screen references.
5. Test Free/Premium, offline/cache, weak connectivity, release rollback, long Hindi text, talkback, empty data, and active mock-session state. Inspect Billing and OTP flows separately in **safe test mode**.
6. Only after compilation, database tests and device acceptance pass should production release opt-in be considered. A new signed AAB is required to ship these new native components to existing users.

## Still pending for the original Elementor-plus target

- Truly arbitrary nested Grid/Container design on every native functional widget without an app update.
- Deep reordering of the real Google Play `PLANS` purchase cards (deliberately excluded for purchase safety).
- Native test-device screenshot parity and multi-device accessibility/load testing.
- Complete end-to-end backend data contracts for every domain widget beyond the approved display-summary adapters.
- Full Gradle/Compose build, Laravel/MySQL integration and physical-device release acceptance.
