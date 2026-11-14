# VertexExam Dynamic App Engine — SDUI-03 Implementation Report

**Date:** 12 November 2026  
**Base source:** `VertexExam_VDAE_SDUI01_SDUI02_Source_Pilot.zip`  
**Scope:** Laravel versioned UI distribution and publishing backend for **HOME only**. Native Android renderer remains the same debug-only SDUI-02 pilot, pending SDUI-05 sync integration.

## Implemented and integrated

1. `app_screens`, `app_screen_revisions`, `app_releases`, `app_config_state` database migration. Serialized singleton active-release pointer, immutable snapshots, per-screen draft history and publish/rollback provenance.
2. Strict **server validator** synchronized with `SduiSchema` V1. Recognized component/action/capability and route allowlists, size/depth/node/label limits, required exam picker and resume native slots, fail-closed on extra fields.
3. Laravel service for default HOME document, draft save and optimistic revision checks, validation, release publishing, live version check and audited immutable rollback.
4. Seven admin endpoints under existing authorized `/api/v1/admin/dynamic-app/*` route group (Sanctum admin ability, account active, throttled and separate per-operation permissions).
5. Four anonymous read-only public configuration endpoints under `/api/v2/app`: bootstrap, manifest, compatible HOME snapshot and fixed theme tokens. No user/payment/entitlement fields. Cache controls, ETag/checksum and stale-release guard included.
6. Three new permissions: `dynamic_app.read`, `dynamic_app.manage`, `dynamic_app.publish`. Default content managers may draft but cannot publish. Superadmins have existing active-account override.
7. Five Laravel Feature test methods (auth/permission, draft isolation, immutable releases, malicious document rejection, rollback/version handling).
8. Twenty-one executable independent PHP schema smoke tests, working without Composer; checked against bundled native fixture.
9. Detailed API contract and staging/rollback operator guide in `docs/vdae/`.

## Verification performed locally

| Verification | Result |
|---|---|
| PHP Syntax Check of all Backend PHP files | **PASS**, 394 files |
| Standalone strict schema smoke cases | **PASS**, 21/21 |
| SDUI-03 Source Contract Checks | **PASS**, 12/12 |
| Existing Part 17 source preflight | **SOURCE_CHECKS_PASS** |
| Native HOME fixture byte parity | **PASS**, backend and Android identical |
| Existing files preserved | **PASS**, only 2 existing files modified; 0 deleted |
| Backend migration on MySQL | **NOT RUN**; MySQL staging unavailable |
| Laravel PHPUnit Feature Tests | **NOT RUN**; `backend/vendor/autoload.php` unavailable |
| Native Android build/device tests | **NOT RUN**; same Gradle/network limitation as SDUI-02 |
| Actual CDN publication/rollout/rollback drill | **NOT RUN**; no deployed staging |

**IMPORTANT:** This ZIP is an integrated source increment, NOT production certification. Backend publish does **not** enable layout updates in installed Android releases. Full UI Admin builder, feature flags, rollout cohorts, theme editing, Android sync/cache and E2E testing are deliberately left for SDUI-04 through SDUI-08.

## Recommended staging deployment

1. Back up source and DB; deploy code on **staging**, not production.
2. `cd backend; composer install; php artisan migrate --force; php artisan db:seed --class=RolePermissionSeeder --force`.
3. Run `php artisan test --filter=DynamicAppPart03Test` and `php tools/vdae_schema_smoke.php` with configured DB.
4. Test Admin Role Permission matrix, stale revision conflicts, manifest checksums, and publish/rollback on a populated staging DB.
5. Continue to SDUI-04 (Visual Builder), SDUI-05 (real Android fetch/cache/sync) and end-to-end QA before production enabling.

## Changed existing files

- `backend/routes/api.php` — integrated new Admin V1 and Public V2 route groups.
- `backend/database/seeders/RolePermissionSeeder.php` — added three dedicated permissions and least-privilege default grants.

## New files

- `backend/database/migrations/2026_11_12_000003_create_dynamic_app_releases.php`
- `backend/resources/vdae/home_default.json`
- `backend/app/Services/DynamicApp/ScreenSchema.php`
- `backend/app/Services/DynamicApp/ReleaseManager.php`
- `backend/app/Http/Controllers/Api/V1/Admin/DynamicAppController.php`
- `backend/app/Http/Controllers/Api/V2/DynamicAppPublicController.php`
- `backend/tests/Feature/DynamicAppPart03Test.php`
- `backend/tools/vdae_schema_smoke.php`
- `scripts/vdae03_source_contract_check.py`
- `docs/vdae/SDUI03_LARAVEL_BACKEND_API_CONTRACT.md`
- `docs/vdae/SDUI03_IMPLEMENTATION_REPORT.md`
