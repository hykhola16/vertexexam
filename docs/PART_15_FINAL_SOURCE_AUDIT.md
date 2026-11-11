# Vertex Exam — Upgraded Part 15 Independent Source Re-Audit

Date: 2026-11-06. Baseline: `Vertex_Exam_Parts_01_to_15_BILLING_LEGACY_REAUDITED_SOURCE.zip`.

## Scope and code inventory

- **872 source/artifact files scanned** and individually SHA-256 inventoried. Base ZIP had 852 files; **32 existing files changed, 20 added, 0 removed**. Per-file manifest: `VertexExam_Part15_Upgraded_File_Inventory.csv`; diff list: `VertexExam_Part15_Upgraded_Changed_Files.txt`.
- PHP syntax: 314/314; JavaScript Node syntax: 36/36; portable source-policy unit tests: 208/208; Kotlin JVM SessionWirePolicy verification: PASS.
- Seven offline Chromium **fixture** layouts (active Mock and answered Practice, 320px–1366px and landscape) passed visible footer, scroll content, no page-wide overflow, bilingual options and active Mock no-answer-leak assertions. Not live E2E or original screenshot pixel parity.

## Key confirmed source improvements

1. **Mock/Live pre-submission secrecy**: saved selection/marking + server deadline, no answer key or report in active Mock. Released review renders correct green/selected wrong red and explanation where authorized. Backend `TestResultController` guards review release and Free allowed wrong-question subset.
2. **Practice immutable feedback**: server refuses changing accepted answer; correct response/explanation only through feedback endpoint after accepted answered state; frontend shows green/red only after accepted save and then animated language explanations.
3. **Bilingual data**: each question/option renders English and Hindi together when populated, otherwise one; duplicate strings deduplicated, fallback escaped; executable JS behavior covers HTML escaping.
4. **Bookmarks and reporting**: new DB table and session-scoped APIs; Free bookmark toggling, Premium listing; old assignment-only report route removed. Practice reports only visited own questions; Mock reports only positions authorized for released review; no recovery report.
5. **Free/paid**: Expert Mock visible but server-blocked to Free, India-midnight shared Free practice quota, free regular Mock interval, top scored weakness subject and limited wrong-question review. Access tier captured at session creation to avoid counting historical Premium sessions as Free when a plan expires. Scheduled Live Access remains separate and cannot consume regular Mock quota.
6. **Old-style visual controls and interaction**: fixed header and footer, horizontal numbers, one palette action, report/bookmark, read-only released review, ring+typing and auto-scroll. Repeated Android Explain clicks now restart animation (nonce fix). Admin editing UI and policy default seeder include weakness-preview and Free review settings.
7. **Deployment**: `web/student.html` and all changed `web/assets` files synced to corresponding Laravel `backend/public` output; preexisting Part 15 Google Play (Android only), Cashfree (Web only), RTDN, legacy migration tooling retained; GSM excluded.

## Outstanding runtime and quality gates

- **Android build/Compose compilation not run:** no Android SDK/Gradle in this environment; Native screenshot parity with old App not proven.
- **Laravel/MySQL real migrations and E2E not run:** no production/sandbox database/SDK credentials; PHP lint and source tests do not prove runtime correctness or concurrency behavior.
- **Google Play and Cashfree sandbox not run:** provider signatures, billing cycle, RTDN and refunds must be tested in authorized accounts before any production activation.
- **Legacy actual data NOT migrated:** old source/migration toolkit included; production DB export and paid account evidence are still needed for real reconciliation.
- **Pixel-identical old UI NOT verified:** seven offline Chromium fixtures show responsive structure only, not comparison to 25 reference screenshots and not native Android screenshots.
- **Historical unknown subscription tier:** pre-upgrade attempts have `access_tier_at_start=NULL`; no unverified tier is invented. Review historical quota accounting under staging data migration as needed.
- Source-file inventory and signature/hash checks are not equivalent to human line-by-line logic verification across every bundled archived asset. Production security, accessibility, device screens, concurrency and stress testing remain mandatory (Part 17).

**Status: Upgraded Part 15 cumulative SOURCE implementation delivered, with known external verification gates OPEN. Not a signed APK or production-ready certificate.**
