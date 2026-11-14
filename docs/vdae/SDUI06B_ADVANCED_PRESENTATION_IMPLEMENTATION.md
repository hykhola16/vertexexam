# VertexExam VDAE SDUI-06B — Advanced Native Presentation Integration

## Status

**Source integration candidate. NOT production-ready.** The code was not compiled using Android Gradle and Laravel PHPUnit/MySQL integration tests were not executed in this environment. A real Android device preview has NOT been exercised. Source and mocked-browser checks are separately recorded in the accompanying verification report.

## Implemented in the source

- **16 full/hybrid routes** (`CENTER`, `MOCKS`, `RESULT`, `LEADERBOARD`, `HISTORY`, `WEAKNESS`, `CONCEPT`, `PRACTICE`, `RECOVERY`, `REVISION`, `ANALYTICS`, `BOOKMARKS`, `PROFILE`, `PLANS`, `NOTIFICATIONS`, `SETTINGS`): server-published presentation widgets with typed widget IDs, a bounded title/subtitle, order, visibility, approved image metadata, approved native data sources, and limited style tokens (accent, padding, radius, density, alignment, variant). The Compose presentation row is adaptive (compact/expanded) and is placed **before** the existing unchanged native functional screen. Only these new presentation widgets can be reordered; the existing examination cards, charts, filters and forms are not remotely rearranged.
- **11 protected native routes** (`WELCOME`, `LOGIN`, `REGISTER`, `OTP`, `FORGOT`, `ADDRESS`, `ADDRESS_CHANGE`, `INSTRUCTIONS`, `PLAYER`, `REVIEW`, `EDIT_PROFILE`): published values only for approved MaterialTheme primary color and layoutPreset token. OTP fields, exam question body, answer palette, timer, billing, scoring and other compiled user interactions remain untouched; a hardcoded color within an existing native screen is not guaranteed to change with MaterialTheme.
- **28th route `HOME`**: previously existing independent full SDUI Home renderer and publishing channel, unchanged.
- **Laravel V4 bundle**: published snapshot `schemaVersion=4`, `minAppVersionCode=38`, capability `screen_widgets.v2`; immutable release numbers and secure validation. Previously published V3 documents are transformed in-memory on the next V4 publish or rollback. Until a new compatible V4 release exists the Android client must use native fallback.
- **Private media**: only a media descriptor whose ID and SHA-256 match the currently published release can be served by the public asset endpoint. Android downloads from fixed API origin, refuses redirects, bounds bytes and bitmap dimensions, verifies digest, then stores in its offline cache. Draft preview does not load unpublished media from the public endpoint.
- **Data display**: adapters for already loaded exam/mock/attempt/weakness/bookmark/leaderboard counts are supported. Other approved data identifiers show no fabricated values and still need corresponding native repository adapters. Do not treat these cards as a user authorization system.
- **DEBUG Native Preview**: a saved screen draft can receive a short-lived, single-use admin-issued code. The DEBUG Android app redeems the code and parses a V4 bundle into an isolated Compose presentation preview; interactions are disabled. This is a native **presentation preview**, NOT a full interactive functional screen preview and NOT a tested device implementation.
- **Admin**: 27 non-Home routes can save/publish compatible V4 presentation drafts and issue test-preview codes; protected screen editor is intentionally limited to safe theme changes. HOME retains its existing release channel.
- **Release flags**: Android `versionCode=38`; screen presentation feature remains off unless explicitly enabled with `-PvertexSduiScreenShells=true`. HOME feature has its own separate opt-in. New native code requires Play app update.

## What remains before the user-defined Elementor-level goal is fulfilled

1. Actual Compose integration that makes every original functional UI component editable/reorderable (currently only adjunct presentation widgets above the original content).
2. Native coverage for advanced nested grids, charts, input form appearance, persistent themes and finer individual device breakpoints.
3. Screen-by-screen dynamic binding adapters with real repositories and privacy/access-policy review for all declared data sources.
4. Full-screen native preview fidelity, including local draft asset download without public exposure, multilingual scenarios and screenshots.
5. Laravel/MySQL migrations + feature tests, PHP authorization against running backend, actual Android Gradle compilation, emulator/device validation, signing/build-variant proof, offline/rollback and crash testing.
6. Staging rollout, monitoring and production gate after evidence.

## Validation and use

- Run backend schemas: `php backend/tests/vdae06_presentation_contract_smoke.php`, `php backend/tools/vdae_schema_smoke.php`, `php backend/tools/vdae_builder_smoke.php`, `php backend/tools/vdae_builder_completion_smoke.php`.
- Run source contracts: `python scripts/vdae06_source_contract.py`, `python scripts/vdae05_source_verify.py`, `python scripts/vdae_sdui02_static_verify.py`.
- Run PHP lint for all `backend/**/*.php`, and `node --check` on both copies of App Builder admin JS.
- On a development machine with dependencies and DB installed, run `composer install`, database migrations and Laravel PHPUnit features, then Android Gradle tests + instrumentation under real app build conditions. All of those are **pending**.
- Only after full staging/device verification should the explicit native feature flag be enabled. Publishing a V4 bundle in Laravel does not magically activate it on an older Android app.
