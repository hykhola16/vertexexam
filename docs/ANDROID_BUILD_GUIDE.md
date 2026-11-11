# Android Part 14 — Native Kotlin build, integration and deployment guide

This repository contains **source** for the Part 14 native Android application, not a prebuilt APK/AAB. It is NOT a WebView or React Native packaging task.

## Setup

- Import `android/` into Android Studio with JDK 17+, Android SDK 35 and network access to the Gradle Plugin Portal, Google Maven and Maven Central (or verified offline dependency mirrors).
- Project build versions currently declared: AGP 8.11.1, Kotlin 2.2.21, Compose BOM 2025.08.00 and Gradle 8.13; target SDK 35; min SDK 26; app ID `in.vertexexam.app`, versionName `2.0.15`, versionCode `36`. **Verify plugin/SDK compatibility against a working build before release.**
- The distribution intentionally does not contain an unverified Gradle wrapper JAR; generate a wrapper with an installed Gradle 8.13 via `android/prepare-gradle-wrapper.sh` or `.ps1`, then commit the verified wrapper outputs to your secured build pipeline.
- Set HTTPS backend origin with `-PvertexApiBaseUrl=https://staging.example.com/api/v1/` (must end in `/`). For production the default is `https://vertexexam.in/api/v1/`. No admin secret, OTP provider key or service credential belongs in the APK.

## Build and automated checks

```bash
cd android
gradle :app:assembleDebug -PvertexApiBaseUrl=https://staging.example.com/api/v1/
gradle :app:testDebugUnitTest
gradle :app:connectedDebugAndroidTest
```

Run Python source/regression tests from the repository root, and use the independent Kotlin route-policy test in `android/verification/`.

## Required real staging scenarios

1. Student register/login/OTP/password reset with provider configured; logout, restart, sessions, and revocation.
2. Select published exam; update exam preference; syllabus subject and published category topic ID mapping.
3. Published mock eligibility, test instructions, start, resume, timeout, monotonic server deadline, response save and revision/sequence conflict and idempotency. Validate answer A–D, E-role Not Attempted, true fifth answer E, and untouched blank under the selected exam marking rule.
4. Background and restore Android process while an attempt is active, airplane-mode and intermittent network, multiple retry clicks, double submit and backend ownership denial.
5. Result pending release (HTTP 423), published result + breakdown, answer review, published/embargoed leaderboard, history.
6. Five separate practice modes, topic ID and subject ID, weak concept, recovery verification, revision queue and analytics.
7. Notifications/read, support ticket creation/listing, profile editing, privacy controls, session revocation and password-confirmed account deletion.
8. Check 25 native Compose screenshots against `assets/reference-screens` at 320dp+, font scale 1.0–2.0, portrait/landscape, tablet/foldable, dark/light, accessibility, screen reader, and system interruption.
9. Keep payment purchase controls unavailable until Part 15, including billing entitlement reconciliation.

## Security and compliance

- Bearer tokens are encrypted in Android Keystore, no backup. Only the public exam catalog is cached through Room and WorkManager.
- Never trust app-side scoring, attempt deadline, question options, or payment entitlement. Laravel is authoritative. Do not auto-resubmit unanswered items from a background worker.
- Never upload source ZIP/keystore credentials to a public location. Run static security analysis, dependency audit, server authorization E2E and Play Console signing/version requirements before release.

## Delivery disclaimer

`gradle`, Android SDK/emulator and Android build dependencies were unavailable in the isolated packaging environment. A runnable APK, real device screenshots and live backend integration PASS were therefore **NOT VERIFIED**. See detailed gate report.
