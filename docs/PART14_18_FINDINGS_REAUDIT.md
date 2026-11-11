# Vertex Exam — Part 14 Independent Re-Audit After Remediation

**Input:** `Vertex_Exam_Parts_01_to_14_NATIVE_KOTLIN_SOURCE.zip` (cumulative Parts 01–14).
**Output:** `Vertex_Exam_Parts_01_to_14_18_FINDINGS_REAUDITED_SOURCE.zip`.
**Verdict:** source-level remediation delivered; **NOT 100% production verified**. None of the APK/emulator/native screenshot/staging checks were run here.

## Closure accounting

| Result | Count | Meaning |
|---|---:|---|
| Source-fixed | 13 | Source changes and portable static/contract checks present; device validation still needed |
| Partially addressed | 3 | Mitigations in source, but incomplete release acceptance |
| Open external gates | 2 | Android compile/emulator prerequisites unavailable here |

**Important:** all 18 items have been re-examined and addressed in code, tests or gate documentation; **this is not a claim that all 18 are fully closed**.

## Finding-by-finding verification

| ID | Priority | Re-audit status | What changed / remains |
|---|---|---|---|
| A01 | P0 | OPEN — runtime/build verification | Bundled verified Gradle wrapper JAR/launcher and actual Gradle build remain unavailable in offline environment; trusted installed Gradle instructions and CI workflow added. |
| A02 | P0 | OPEN — runtime/device verification | Added JVM tests, Compose androidTest sources, CI emulator job, and documented real-device 25-screen parity gate. No emulator/SDK to execute them locally. |
| A03 | P1 | SOURCE-FIXED | Concept ID stored synchronously before navigation; page generation guards stale responses. |
| A04 | P1 | PARTIALLY MITIGATED | Page epoch and job cancellation, page-specific payload cache, requests-in-flight tracking and session mutex. Fully separate feature ViewModels and randomized network race E2E remain unverified. |
| A05 | P1 | SOURCE-FIXED | Practice active history and recovery active-session discovery, Resume controls, same-server session fetch. Process-death E2E still unverified. |
| A06 | P1 | SOURCE-FIXED | Authenticated, bounded review media loads and question/option diagram rendering; no public image URL fallback. |
| A07 | P1 | SOURCE-FIXED | 401/logout/deletion clears private state and token; auth boundary navigation clears stack. Must test back press on device. |
| A08 | P1 | SOURCE-FIXED | Unsaved answer prompts on Back/tab navigation; selection draft encrypted in Android Keystore and tied to user/session/question, not treated as server saved. |
| A09 | P2 | SOURCE-FIXED | Leaderboard and attempt history consume paginated responses and expose Load More controls. |
| A10 | P2 | SOURCE-FIXED | Modes requiring fresh evidence blocked when unavailable; shortage/validation errors surfaced, Practice active sessions resumable. |
| A11 | P2 | SOURCE-FIXED | Adaptive width policy now called in screen composition and responsive containers. Device/tablet/foldable appearance unverified. |
| A12 | P2 | SOURCE-FIXED | Mock heartbeat repeated while active; authoritative server deadline remains only source of expiry. Network-loss/device behavior unverified. |
| A13 | P2 | SOURCE-FIXED | 6-character OTP boxes, validation messages, real server-provided resend_after_seconds (removed 60-second constant). |
| A14 | P2 | PARTIALLY ADDRESSED | Verified result ring, accuracy trend, top-3 leaderboard cards and responsive layouts added. No original-vs-native device screenshots; pixel-perfect claim unjustified. |
| A15 | P2 | SOURCE-FIXED | Theme tokens shared through core design system and branded gradient buttons/navigation, original user logo preserved. Device visuals pending. |
| A16 | P2 | SOURCE-FIXED | Room refresh clear/replace performed atomically in db.withTransaction. |
| A17 | P2 | SOURCE-FIXED | Backend option role (decline_to_attempt) is independent of answer-E; pure JVM policy checks all three cases. Native device test pending. |
| A18 | P2 | PARTIALLY ADDRESSED | Light/Dark/System settings now persistent. Real Part 15 billing/entitlements history remain intentionally unavailable and not faked. |

## Code provenance (selected relevant paths)

- **A01**: `android/BUILD_RELEASE_GATES.md; .github/workflows/android-part14-release-gates.yml`.
- **A02**: `android/app/src/test/; android/app/src/androidTest/; .github/workflows/android-part14-release-gates.yml`.
- **A03**: `android/app/src/main/java/in/vertexexam/app/ui/NativeState.kt; ui/LearningScreens.kt`.
- **A04**: `android/app/src/main/java/in/vertexexam/app/ui/NativeState.kt`.
- **A05**: `android/app/src/main/java/in/vertexexam/app/ui/NativeState.kt; ui/LearningScreens.kt`.
- **A06**: `android/app/src/main/java/in/vertexexam/app/ui/SessionWirePolicy.kt; ui/NativeState.kt; ui/ResultScreens.kt`.
- **A07**: `android/app/src/main/java/in/vertexexam/app/ui/NativeState.kt; ui/NativeScreens.kt`.
- **A08**: `android/app/src/main/java/in/vertexexam/app/security/ResponseDraftVault.kt; ui/TestPlayerScreen.kt; ui/NativeScreens.kt`.
- **A09**: `android/app/src/main/java/in/vertexexam/app/ui/NativeState.kt; ui/ResultScreens.kt`.
- **A10**: `android/app/src/main/java/in/vertexexam/app/ui/LearningScreens.kt; data/Network.kt`.
- **A11**: `android/app/src/main/java/in/vertexexam/app/ui/NativeScreens.kt`.
- **A12**: `android/app/src/main/java/in/vertexexam/app/ui/TestPlayerScreen.kt; ui/NativeState.kt`.
- **A13**: `android/app/src/main/java/in/vertexexam/app/ui/AuthScreens.kt; ui/NativeState.kt; data/Network.kt`.
- **A14**: `android/app/src/main/java/in/vertexexam/app/ui/VerifiedWidgets.kt; ui/ResultScreens.kt; ui/LearningScreens.kt`.
- **A15**: `android/core/designsystem/src/main/java/in/vertexexam/core/designsystem/VertexTheme.kt; ui/NativeScreens.kt`.
- **A16**: `android/app/src/main/java/in/vertexexam/app/data/Network.kt`.
- **A17**: `android/app/src/main/java/in/vertexexam/app/ui/TestPlayerScreen.kt; ui/SessionWirePolicy.kt; android/verification/`.
- **A18**: `android/app/src/main/java/in/vertexexam/app/ui/AccountScreens.kt; security/UiPreferences.kt`.

## New backend contract mismatch found and fixed

The Laravel OTP challenge API exposes `resend_after_seconds` (see `backend/app/Services/Auth/ChallengeService.php` and `backend/app/Http/Controllers/Api/V1/AuthController.php`). Android previously hard-coded 60 seconds. Registration, login OTP and resend now consume the server-provided seconds with a 30-second fallback. An additional portable regression check covers this mapping.

## Verification actually executed in this environment

| Verification | Observed result |
|---|---|
| Existing Python portable regression suite (`python -m unittest discover -s tests -p test_*.py`) | **159/159 PASS** |
| Native source-policy regression suite (`python -m unittest discover -s tests/native -p test_*.py`) | **51/51 PASS** |
| Kotlin pure JVM `SessionWirePolicyVerification` (`kotlinc` + `java -jar`) | **PASS** |
| Backend PHP `php -l` syntax scans | **290/290 PASS** |
| JavaScript `node --check` scans | **18/18 PASS** |
| Source package checksum and ZIP CRC/integrity | Verified after assembly (see checksum file) |
| Full Android Gradle compile / debug APK | **NOT RUN — Android SDK/Gradle unavailable** |
| Compose instrumentation/emulator interaction tests | **NOT RUN — emulator unavailable** |
| 25 native device screenshots / original PNG pixel parity | **NOT RUN** |
| Live Laravel/MySQL/MSG91 integration testing | **NOT RUN — no staging services** |

### Limits of the audit

This work included automated enumeration and hashing of **each source file** and review of changed Android source and matching Laravel routes/controllers. It is **not** an independent human semantic proof of every individual line in the entire project. Source text assertions do not establish real device behavior or working backend integration.

### Remaining release checklist

1. Install Android SDK 35, Java 17 and trusted Gradle 8.13; generate and commit verified `gradlew`, `gradlew.bat` and `gradle-wrapper.jar`. Do not fabricate executable JARs.
2. Run `:app:assembleDebug`, `:app:testDebugUnitTest`, `:core:adaptive:testDebugUnitTest` and `:app:connectedDebugAndroidTest` and fix compilation/runtime issues.
3. Validate slow response ordering, login/logout/back-stack, process death encrypted draft restore, retry/idempotency, E as DECLINE vs real answer, test expiry and all media auth against staging Laravel.
4. Capture 25 **native device** screenshots matching 25 approved reference PNGs at identical resolutions and review colors/icons/typography/layout with visual-diff tooling.
5. Verify security/auth, real account data and API contract behavior under representative network and data edge cases.
6. Keep billing/GSM payments deferred to Part 15 and release hardening to Part 16.

## Cumulative source integrity

No existing source file from the original Part 14 ZIP is intentionally removed. New tests, encrypted draft storage, UI widgets, release gate documentation and CI workflow are added. The included source does **not** contain a compiled APK.
