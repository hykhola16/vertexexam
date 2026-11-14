# VertexExam VDAE — SDUI-01 mapping & SDUI-02 implementation report

**Baseline:** uploaded `VertexExam.zip` (the `VertexExam_Source_Parts01-06_Phase08` root). 2026-11-12.

## SDUI-01: Screen mapping

- 28 `Page` routes parsed from `NativeState.kt`; 25 PNG designs inspected from `assets/reference-screens/`.
- The deterministic matching list is in `screen_route_reference_mapping.csv`.
- Three routes have no corresponding design PNG: **ADDRESS, ADDRESS_CHANGE, BOOKMARKS**. This is not a code bug; design screenshots are missing.
- Source visual comparisons are visual-functional mappings, not measured pixel-perfect screenshot parity.
- Pilot: HOME matches reference `screen06.png`; Test Center `screen07.png`; Player `screen10.png` remains native.
- Existing protected business state lives in `NativeViewModel`, `TestPlayerScreen`, and backend APIs. Dynamic document cannot start a test attempt, submit an answer, set marks, read billing credentials or bypass auth.

## SDUI-02 implemented source (reviewable pilot; not release-certified)

- Added `android/core/sdui/`: typed Kotlin component and navigation models (`UiSchema.kt`) and fully native Compose renderer (`ComposeRenderer.kt`).
- Schema V1 supported components: `vertical_list`, `section`, `hero`, `text`, `exam_card`, `native_slot`, `divider`, `spacer`. Supported action: **navigate** to a short explicit allowlist of existing `Page` routes.
- Parser rejects unexpected screen/version, unknown schema/type/capability/action, unsafe routes, duplicate IDs, invalid labels, invalid spacers, oversized payloads (>128 KiB), too many nodes (>96) and excessive nesting (>7).
- Added `android/app/src/main/assets/vdae/home_pilot.json`: deterministic bundled UI contract. This is not a Laravel-published revision.
- `SduiHomeHost.kt` dispatches HOME to the parser/renderer under a **debug-build AND opt-in** gate. If disabled or invalid, old `HomeScreen` renders. Native slots preserve the existing exam picker, resume active mock, learning links and their `NativeViewModel` actions. Other routes still dispatch to the original native implementations.
- Added 10 source unit-test cases in `SduiSchemaTest.kt` for accepted schema and rejected hostile/unsupported inputs.

## Opt-in debug pilot instructions

From a machine with working **Android SDK, Gradle 8.13, JDK 17 and dependencies**:

```powershell
cd android
.\gradlew.bat :core:sdui:testDebugUnitTest
.\gradlew.bat :app:assembleDebug -PvertexSduiHomePilot=true
```

Install that **debug** build on a test device; sign in; open HOME. Cards and native slots render from `home_pilot.json`; navigation still goes through existing `NativeApp.go` authorization/address rules. For comparison compile without `-PvertexSduiHomePilot=true` (default is **false**) and see the original HOME. Release builds never use the pilot, even if property is accidentally supplied.

**Android source currently has `versionCode=36`; SDUI-02 does not publish external configurations to that build.** Increment version only when the first tested, approved SDUI-enabled AAB is shipped, then set the real compatibility floor in the backend manifest.

## Tested here versus not verified

Tested locally: file existence and route parity, pilot JSON syntax/capabilities/actions, opt-in and release guard, source preflight, SHA-256 archive manifest, regression-independent file comparisons, safe route restrictions. Tests executed are recorded in `VDAE_SDUI02_STATIC_VERIFICATION.json`.

**NOT verified here:** Android Gradle compilation/unit tests, Compose UI/device screenshots, backend integration, MySQL, Play Billing, Remote Config, admin publishing and real device offline/rollback behavior. Attempt to run the Gradle unit tests failed because the Gradle 8.13 distribution was not present and the environment could not reach `services.gradle.org` (`UnknownHostException`). Do not label this project production-ready based on static checks.

## What is NOT implemented (future phases)

1. **SDUI-03**: Versioned Laravel API + schema compatibility/authorization/publishing and database revisions.
2. **SDUI-04**: Admin visual drag-drop builder and publish/preview approvals.
3. **SDUI-05**: Network syncing, secure immutable release manifest, checksum, offline last-known-good cache, and one-click config rollback.
4. **SDUI-06 onward**: Other screens, screenshots, real-device regression, security, Play release operations.

This increment is explicitly a **single debug-only HOME pilot**, not the whole VDAE architecture or an admin-controlled live update system.
