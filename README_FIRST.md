# Vertex Exam — Part 17 integrated source release candidate (2026-11-08)

**Production status: NO-GO until required external evidence exists.** This cumulative source restores the official Haryana LGD datasets **and** retains updated public legal pages, GSM billing and all Part 01–16 source modules. Also includes GSM annual-renewal, refund/second annual fee, Student address validation, browser-selection race-condition fixes, automated source preflight and fail-closed release gate. Run `python3 scripts/part17_release_preflight.py --mode source` and inspect `docs/PART17_FINAL_INTEGRATION_RUNBOOK.md` / `reports/PART17_PRODUCTION_GATE.json`. Real MySQL/OTP/Cashfree/Google Play/Gradle/device/security/legacy-production tests are **not certified**.

---

## New: Upgraded Part 15 Player + Free/Premium Policy (2026-11-06)

See **`docs/PART_15_FINAL_PLAYER_PREMIUM_UPGRADE.md`** for approved policy, file map,
new Bookmarks/Report APIs and tests. All legacy Part 15 billing/entitlement/migration source is retained.
**This is a verified SOURCE artifact, not a certified production APK/payment integration.**

# Part 14 — Native Kotlin Android implementation (source delivery)

**Entry:** `android/` is now a 25-route Kotlin/Jetpack Compose student app source project, not the inherited Part 01 showcase. Uses the user's approved logo at `android/app/src/main/res/drawable-nodpi/vertex_brand_logo.jpg`, with the app symbol at `vertex_brand_symbol.png` and original image preserved at `assets/branding/vertexexam-user-approved-original.png`. The original 25 reference PNGs remain under `assets/reference-screens/`.

**Do not describe this as a verified APK or production-ready release.** This offline environment has Kotlin CLI but no Android SDK, Android Gradle Plugin artifacts, Gradle executable or emulator. Real Android compile, native device screenshots, 25/25 visual pixel matching, live Laravel/MySQL OTP, and device lifecycle/security tests remain mandatory. See `docs/PART_14_NATIVE_IMPLEMENTATION.md`, `docs/ANDROID_BUILD_GUIDE.md`, `reports/PART_14_IMPLEMENTATION_AND_GATES.md`.

**Run portable checks:** `python -m unittest discover -s tests -p 'test_*.py' -q` and `python -m unittest discover -s tests/native -q`. To run the platform-independent Kotlin route/sequence check, use `kotlinc android/app/src/main/java/in/vertexexam/app/ui/SessionWirePolicy.kt android/verification/SessionWirePolicyVerification.kt -include-runtime -d /tmp/vertex-wire.jar && java -jar /tmp/vertex-wire.jar`.

---

# Part 13 — Final Wired Student Web + User Official Logo (Revised 2026-11-06)

Use the **user-provided glowing blue book/V** as the official website brand. All 25 website screen categories have connected API-backed states (not production demo data). Confirmed browser/source/syntax results and limitations are recorded at `reports/PART_13_FINAL_WIRING_AND_DESIGN_AUDIT.md`. No claim of per-pixel equality with the reference artwork or authenticated production Laravel/MySQL E2E. Part 15 checkout remains disabled.

---

# Vertex Exam — Parts 01–13 Cumulative Source

## Part 13: Public Website & Student Web (2026-11-06)

**Open:** `web/index.html` for public website and `web/student.html` for authenticated learning. For Laravel staging, serve `backend/public` on the same HTTPS domain as `/api/v1`; `backend/routes/web.php` serves `/` and `/student`. Run `python3 scripts/sync_part13_web.py` after changing `web/`. The former Part 01 static homepage remains at `web/foundation-preview.html`.

Part 13 delivers 10 public pages, private student auth, exam/syllabus, mock/live player, five practice modes, weakness/recovery/revision, results/review, analytics, notifications, support, profile/sessions, and SEO/robots/sitemap. New migration adds student notifications and public contact inbox; support staff can review contact inquiries with permissions. Payments/GSM are **explicitly Part 15**; native Kotlin Android remains **Part 14**.

**Verification:** 133 portable Python regression tests, 290 PHP syntax checks, browser simulated API smoke with 5 screen widths, 60 public page/viewport layout combinations, extended Practice/Recovery/Support/Account Deletion scenario all passed. **Real Laravel/MySQL runtime and MSG91 OTP E2E, staging accounts, 400% browser zoom, final accessibility and security tests were NOT executed. Do not deploy as production-ready without passing the staging gates.**

See `docs/PART_13_WEBSITE_ARCHITECTURE.md`, `docs/PART_13_API_MATRIX.md`, `docs/PART_13_DEPLOYMENT_AND_TESTING.md` and `reports/PART_13_IMPLEMENTATION_REPORT.md`.

## Inherited Part 12 Deep Re-Audit

## Part 12 DEEP RE-AUDIT REVISION (2026-11-06)

The source was independently re-audited against the actual uploaded Part 12 archive. Critical staff-account isolation and paginator rendering bugs were corrected, along with audit-only navigation, read-only content controls, role permission token revocation and atomic audited writes. See `reports/PART_12_DEEP_REAUDIT_FINDINGS.md`, `reports/PART_12_REAUDIT_ALL_FILES.csv` and `reports/PART_12_REAUDIT_SUMMARY.json`. Python/portable-PHP, syntax and simulated-browser tests passed; real Laravel/MySQL E2E remains **NOT VERIFIED**.

## Part 12 Added

**Open:** `web/admin.html` as the unified Advanced Admin Console. This is a Laravel API-backed source implementation, not a live deployment. Serve `/web` as trusted static assets on one HTTPS origin, and configure the separate Laravel backend URL at login. Use a real *active* staff account with a password and server-side role permissions. No default credentials are shipped.

The console uses a single in-memory bearer token for the seven inherited Admin editors, with explicit same-origin bridge checks. Student search/status/session revocation, staff RBAC assignment, support tickets, versioned content publication, internal notices, operations readiness and permission-filtered live statistics are implemented.

## Exact Boundary

15 sections exist in the navigation manifest; Billing and GSM payments are **not implemented before Part 15**. Communications are internal-only, not real MSG91 message delivery. Original 25 Premium PNG references, Part 10 five practice modes and Part 11 unseen Recovery/Recheck are retained. The native Android UI is the subject of Part 14.

## Required Verification

The source passed available static, portable and Chromium-with-mocked-API checks. **Laravel/MySQL migrations, PHPUnit feature tests, real authenticated browser E2E, role-change concurrency, browser 400% zoom and actual production operations remain pending.** Do not deploy without staging verification.

See `docs/PART_12_ADMIN_ARCHITECTURE.md`, `docs/PART_12_API_CONTRACTS.md`, `docs/PART_12_RUNTIME_RETEST.md` and `reports/PART_12_IMPLEMENTATION_AND_VERIFICATION.md`.

## Part 15 central identity closeout (7 Nov 2026)

Start with `docs/PART_15_CLOSEOUT_2026_11_07.md` and `reports/PART_15_CLOSEOUT_SOURCE_AUDIT.md` before enabling question imports or paid billing. This is a cumulative revised **source** archive, not a staging/production release certificate.
