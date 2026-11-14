# UI-04 — Premium Learning & Performance (7 screens)

Source baseline: UI-01 + UI-02 + UI-03 Android ZIP.

Approved references, unmodified, are stored at `verification/reference/UI04_Approved_screen{13,14,15,16,18,19,20}.png`.

**Redesigned:** LEADERBOARD (13), HISTORY (14), WEAKNESS (15), CONCEPT (16), RECOVERY (18), REVISION (19), ANALYTICS (20).

**Intentionally unchanged:** PLAYER (Mock/Live/Practice), PRACTICE screen, RESULT, REVIEW, login/billing, NativeViewModel, Network, original LearningScreens.kt and ResultScreens.kt. UI-04 adds a standalone file and routes only seven pages to it.

All existing `NativeFunctionalSections` slot IDs are preserved, so SDUI presentation widgets can still be reordered without changing action code. No screenshot is shown as a full-page background, and no demo test results are hardcoded.

## Quality gates

- Source-only tests: `python verification/test_ui04_premium_wiring.py` alongside existing UI-01/02/03 tests.
- Build + unit tests on Windows: `powershell -NoProfile -ExecutionPolicy Bypass -File tools/Test_VertexExam_UI04_Debug.ps1 -ProjectPath .`.
- UI tests: runner optional `-ConnectedDevice`. Must have emulator/device and appropriate SDK.
- Compare the seven screenshots taken from a real device at matching viewport/density with approved reference PNGs.
- Test history Resume/View Result, leaderboard pagination, weakness concept selection, recovery/revision start and empty/locked states.
- Backend may not supply demo-like accuracy, readiness, time management, region filtering, or ranking metrics. UI shows only actual available data and explicit unavailable states.

**Source implementation candidate only, NOT device-verified / pixel-perfect.**
