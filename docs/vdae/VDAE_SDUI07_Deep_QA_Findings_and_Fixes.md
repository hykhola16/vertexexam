# VertexExam 2.0 — VDAE SDUI-07 Deep QA, Findings and Fixes

**Baseline:** `VertexExam_VDAE_SDUI01_to_SDUI06C_Deep_Functional_Widgets_Source.zip` (Android versionCode 39, V4 presentation bundle, `screen_widgets.v3`).  
**Result:** **SOURCE-LEVEL QA CANDIDATE; PRODUCTION NO-GO**. This package includes concrete bug fixes and reproducible test evidence, **not** a successful Android Gradle build, Laravel/MySQL integration test, signed AAB or physical-device acceptance.

## Corrected defects and failure modes

| Severity | Area | Source defect/risk | Implemented change |
|---|---|---|---|
| High | Laravel public presentation API | `bundle` download did not repeat the V4 compatibility gate used by `manifest`, allowing a historic V3 document to be served directly to V4-capability clients | Reject historic/mismatched V3 bundle at download with HTTP 409; add Laravel Feature Test (requires staging Composer/MySQL to execute) |
| Medium | Laravel release validation | Zero-screen bundle was accepted by PHP but rejected by the Kotlin parser | Reject zero-screen releases before publishing |
| Medium | Published images | PHP projection could accept image descriptor width/height above Kotlin parser limits when pixel product was small | Limit both dimensions individually to 4096, matching Native Schema |
| Medium | Release/preview admin errors | Schema/media validation exceptions in a release or preview issue could surface as HTTP 500 | Convert expected invalid document/media conditions to actionable Laravel 422 validation errors |
| High | Android screen cache | Presentation channel had only one AtomicFile; a corrupted cache lost the last-known-good release | Add separate verified previous-good AtomicFile and fallback on corrupt current |
| Medium | ETag recovery | Conditional manifest requests could allow an obsolete backup to be considered current if the live file was corrupted | Do not send stored ETag when only a previous-good backup is usable; recheck current manifest and redownload as necessary |
| Medium | Android Native Draft Preview | A delayed preview redemption could reopen the preview after the user pressed Exit or started a different request | Cancel the earlier Job, increment generation, check coroutine activity and response generation before applying any preview |
| Low/Medium | Dynamic data labels | Unfetched page content could be rendered as a verified "0 items loaded" count | Only show loaded page summaries after an actual page response; avoid false zeros for missing exam catalog |
| Medium | Published image caching | Local cache read used an unbounded `readBytes()` call | Bound cached image input to 2 MiB before validation/decode |
| QA/CI | Linux Gradle wrapper | Extracted wrapper lacked executable permission | Mark `android/gradlew` executable in package |
| QA/CI | Source gate scripts | `run_part17_source_checks.sh` assumed `reports/` existed even in a clean extracted ZIP | Create `reports/` before writing reports |
| QA/CI | Legacy unit-test version pins | Part03/04 source tests expected intentionally superseded app versionCode 36 / versionName 2.0.15 | Replace obsolete pins with explicit Android/Backend V4 compatibility checks for current code 39 / versionName 2.0.17 |

> Security boundary preserved: no remotely executable Kotlin/DEX/JavaScript, no arbitrary API action, and no backend-controlled mock scoring, authentication or Play Billing behavior. The `-PvertexSduiRemoteHome=true` and `-PvertexSduiScreenShells=true` flags remain explicit opt-ins rather than becoming production defaults.

## Tests actually executed in the current environment

| Check | Observed result | Evidence |
|---|---|---|
| Python source regression suite | **341 tests PASSED** (2 obsolete version pins were updated to the V4 compatibility contract) | `VDAE_SDUI07_Part17_Source_Test_Log.txt` |
| PHP files | **421/421 PHP syntax checks PASS** | `reports/PART17_PHP_SYNTAX.txt` in ZIP |
| Android Kotlin syntax PSI parser | **45/45 files; 0 PSI syntax errors** | `VDAE_SDUI07_Kotlin_PSI_Results.txt` |
| JavaScript syntax | **60 JS files checked** by Node in Part17 script, no syntax errors | Part17 run log |
| Existing V4 PHP contract | **154/154 checks PASS** | `backend/tests/vdae06_presentation_contract_smoke.php` |
| New SDUI-07 PHP release/media contract | **10/10 checks PASS** | `backend/tests/vdae07_recovery_contract_smoke.php` |
| SDUI-07 cross-layer source checks | **22/22 PASS** | `VDAE_SDUI07_Source_Contract_Results.json` |
| Admin browser workflow | **12/12 mock-API checks PASS** | `VDAE_SDUI07_Browser_Regression_Log.txt` |
| Part17 Source Preflight | **SOURCE_CHECKS_PASS** | `reports/PART17_SOURCE_PREFLIGHT.json` |
| Part17 production evidence gate | **NO_GO** (correct: missing independent evidence) | `reports/PART17_PRODUCTION_GATE.json` |
| Android Gradle 8.13 Debug Compile | **BLOCKED**: `UnknownHostException: services.gradle.org` downloading distribution | `VDAE_SDUI07_Gradle_Attempt.log` |
| Laravel PHPUnit / MySQL migrations | **BLOCKED**: `backend/vendor/autoload.php` absent, no configured DB | `VDAE_SDUI07_Laravel_Attempt.log` |
| Physical Android Preview, Offline/Restore, Billing, OTP, all 28 screens | **NOT RUN**: no suitable emulator or connected test device | `VDAE_SDUI07_28_Screen_QA_Matrix.csv` |

**Important:** PSI syntax checks do not perform Kotlin type-checking/Compose compilation. Mock-API browser tests do not prove real Laravel roles, actual published delivery, Android touch behavior, large fonts or TalkBack accessibility. Tests written for Laravel feature coverage are not claimed to have run.

## Remaining release-blocking gates

1. On a **staging machine** with Java 17, Android SDK/Gradle distribution, Composer dependencies, a staging MySQL database, run the debug Gradle build, Kotlin tests and actual Laravel Feature Tests/migrations.
2. Run native Draft Preview on a physical phone and tablet; compare approved screenshot references and test large draft images separately. Preview is not a verified live screenshot parity capability until this passes.
3. For all 28 routes verify navigation, Hindi and English, accessibility, Free/Premium presentation, loading/error/empty states. The attached matrix lists every route; all device fields are explicitly NOT VERIFIED.
4. Exercise a real Admin Publish → Manifest → Android Apply → Offline → Rollback cycle using staging data. Verify published changes never interrupt an active Mock/Practice attempt.
5. Test Login/OTP, decimal scoring, Option E semantics, bookmarks, reporting, and Google Play Billing **in safe test mode**. Never run billing acceptance with real purchases or students' payment data.
6. Complete Play Billing PLANS presentation parity and arbitrary advanced nested controls as separate feature work; testing alone does not implement them.
7. Before production release: no Critical/High unresolved issues, approved rollback drill, device crash/performance baseline, release audit and signed AAB acceptance.

## Staging test commands

A safe PowerShell helper is included as `tools/Run_VertexExam_SDUI07_Staging_QA.ps1`. It **does not migrate or deploy anything**. It checks independent PHP contracts and attempts Laravel tests only when `vendor/autoload.php` is available; Android build requires an explicit staging API URL.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tools\Run_VertexExam_SDUI07_Staging_QA.ps1 -ProjectPath 'C:\staging\vertexexam'

powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tools\Run_VertexExam_SDUI07_Staging_QA.ps1 -ProjectPath 'C:\staging\vertexexam' -BuildAndroid -StagingApiBaseUrl 'https://staging.example.com/api/v1/'
```

For Laravel, install exact locked dependencies **on staging** and configure staging `.env` before running migrations. Back up any database and uploads before applying migrations. Never point the supplied debug command at production API or production database. The PowerShell script will write `staging-qa/VDAE_SDUI07_STAGING_RESULTS.json` alongside per-check logs.

## Screen coverage

The `VDAE_SDUI07_28_Screen_QA_Matrix.csv` identifies each of the 28 Native routes and distinguishes code integrated from real-device verified. Current source scope is HOME Full SDUI, 15 compiled-section integrations, PLANS billing-safe presentation, and 11 protected native themes. **Nothing in this report claims full 28-screen Elementor-level dynamic redesign.**

**Release recommendation: NO-GO until the independent Android and Laravel/MySQL gates pass.**
