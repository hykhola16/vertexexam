# Part 14: Native Android release gates

## State of this ZIP

This ZIP includes Kotlin source, original 25 design PNG references, Gradle configuration,
JVM contract tests, real `app/src/test` and `app/src/androidTest` test sources, plus GitHub
Actions build/emulator jobs. The complete Android application was **NOT compiled here**:
Android SDK, Gradle distribution, and a network-capable build machine were unavailable.
The standard Gradle wrapper executables/JAR are NOT bundled and this remains an open blocker
for a turnkey offline build. Use a trusted installed Gradle 8.13 binary or generate a
verified Gradle wrapper on an online development machine; do not invent a wrapper JAR.

## Commands (Android SDK 35, Build Tools 35.0.0, Java 17, Gradle 8.13)

```bash
cd android
gradle :app:assembleDebug :app:testDebugUnitTest :core:adaptive:testDebugUnitTest
# After connecting a real Android device/emulator:
gradle :app:connectedDebugAndroidTest
```

To create the standard wrapper on a trusted machine:

```bash
cd android
gradle wrapper --gradle-version 8.13 --distribution-type bin
./gradlew :app:assembleDebug
```

## Must-pass acceptance gates before claiming production readiness

- No Gradle dependency resolution or Kotlin compile errors.
- Correct Authentication OTP provider, student ownership, no session/state leak after 401/logout.
- Encrypted unsubmitted local selection restore after process death (must not be treated as
  a server-saved response), same-account/session scoping, cleanup on logout and exam switch.
- Mock save, same-position repeated save, dropped PUT response/idempotency, double-submit,
  deadline/heartbeat, app background/rotation/process death against a real Laravel/MySQL staging API.
- Practice active-session discovery through `student/practice/history`, Recovery through
  `exams/{exam}/recovery/active`, result and review-media ownership, leaderboard/history pages.
- A–D selected, E decline (role=decline_to_attempt), E genuine ANSWER option, untouched blank.
- Real Android screenshot captures for 25 screens at same dimensions as `assets/reference-screens`;
  compare layout/typography/illustrations, fix actual differences. No browser stand-ins.
- Device tests at 320/360/390dp, 1.3x–2x font scaling, 10-inch tablet/landscape, talkback.
- Part 15 Google Play source is present; License Testing, Google RTDN and signed AAB remain NOT VERIFIED. Never show simulated purchase success as a verified entitlement.

## Honesty boundary

Offline tests do not establish production-ready status. Neither mocked API results nor the
compiled source are evidence of a deployed staging server. Keep the known blockers in the
audit rather than labeling these external gates passed.
