# UI-03 — Approved Native Exam UI

Source basis: `VertexExam_Android_UI01_UI02_Approved_Home_Source.zip`.

Only these three routes are redesigned: `CENTER` (`screen07.png`), `MOCKS` (`screen08.png`), and `INSTRUCTIONS` (`screen09.png`).

Protected screens `PLAYER`, `PRACTICE`, `RESULT`, and `REVIEW` are explicitly excluded. No Kotlin file implementing their business logic was modified. See `UI03_Protected_Baseline_Hashes.json` and run the 51-contract static test.

Design images in `reference/` are official provided PNGs, not APK assets. The APK includes only selected cropped illustration/logo images; the form/cards/text/actions are native Compose.

API-driven counts, marks, durations and test availability override illustrative screenshot numbers. A smaller real catalog can show fewer rows than the reference; no synthetic exams, tests, scores or timers are manufactured.

## Windows QA

1. Run `tools/Test_VertexExam_UI03_Debug.ps1` from the extracted Android folder, optionally with `-DebugApiBaseUrl`.
2. Install the resulting debug APK, sign in, choose an exam, and open Test Center, Mock Listing, Instructions.
3. Verify `Full`, `Subject`, `Topic`, `PYQ`, `Expert`, `Live` filters, search, API loading, premium locks, open instructions, required consent, and existing player launch.
4. Run `-ConnectedDevice` for connected UI tests.
5. Compare real device screenshots against `reference/UI03_Approved_TestCenter_screen07.png`, `UI03_Approved_MockListing_screen08.png`, `UI03_Approved_Instructions_screen09.png` at matched display scale, including Hindi and English, small phones and large font sizes.

Build and device tests require Gradle, SDK and a connected test device. Static verification alone does not prove visual fidelity or wiring.
