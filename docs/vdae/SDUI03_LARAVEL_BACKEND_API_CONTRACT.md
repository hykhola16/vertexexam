# VertexExam VDAE — SDUI-03 Laravel Backend API & Operations

**Scope:** HOME-only declarative UI V1. This backend module extends existing Laravel 12/Sanctum and **does not** make Android release builds fetch remote layouts (that belongs to SDUI-05). The Android SDUI-02 pilot is debug-build gated.

## 1. Admin operations (authenticated Sanctum admin)

All routes below require the existing `auth:sanctum`, `abilities:admin`, `account.active`, and `throttle:admin-api` middleware, plus the listed *new*, distinct permissions. Content Manager may edit drafts, but **only holders of `dynamic_app.publish`** may publish or roll back (by default, superadmin).

| Method | Endpoint (prefix `/api/v1/admin`) | Permission | What it does |
|---|---|---|---|
| GET | `/dynamic-app/screens` | `dynamic_app.read` | List compatible screens and draft revisions (only HOME currently) |
| GET | `/dynamic-app/screens/HOME` | `dynamic_app.read` | Default or saved draft, saved revision, release version, 20 recent edits |
| POST | `/dynamic-app/validate` | `dynamic_app.manage` | Validate a proposed JSON document without saving or publishing |
| PUT | `/dynamic-app/screens/HOME/draft` | `dynamic_app.manage` | Save an audited draft via optimistic revision control |
| GET | `/dynamic-app/releases` | `dynamic_app.read` | View last 30 publication records, reason, author and checksum |
| POST | `/dynamic-app/publish` | `dynamic_app.publish` | Publish immutable snapshot with new globally increasing version |
| POST | `/dynamic-app/rollback` | `dynamic_app.publish` | Restore a *prior* published snapshot as a new release |

### Save Draft

`PUT /api/v1/admin/dynamic-app/screens/HOME/draft`

```json
{
  "expected_revision": 0,
  "note": "Reviewed HOME card arrangement",
  "document": {
    "schemaVersion": 1,
    "screenId": "HOME",
    "revision": 1,
    "minAppVersionCode": 36,
    "requiredCapabilities": ["vertical_list.v1", "hero.v1", "native_slot.v1"],
    "layout": {"type":"vertical_list", "id":"home_root", "children": []}
  }
}
```

The **shape above is illustrative, not a publishable payload** because required native slots are omitted. For a valid full document, start with `backend/resources/vdae/home_default.json` or the `GET .../screens/HOME` response. The server overwrites `revision` on save and publish; admins must not use it to set release versions. `expected_revision` is the draft revision provided by the GET endpoint. A conflict returns HTTP **422**, not a silent overwrite.

### Publish

`POST /api/v1/admin/dynamic-app/publish`

```json
{
  "expected_revision": 1,
  "expected_active_version": 0,
  "reason": "HOME layout reviewed on supported Android test devices"
}
```

- **`expected_revision`:** the saved draft number; prevents publishing another admin's later edit.
- **`expected_active_version`:** current live version; prevents overwriting another admin's recent release.
- **`reason`:** mandatory meaningful audit note (8–250 chars).
- **`minAppVersionCode`:** at least `36` for the HOME pilot; it describes *renderer compatibility*, not whether a release app is currently fetching configs.
- **`requiredCapabilities`:** only precompiled Compose component/action capabilities; Kotlin or executable commands are never accepted.

### Rollback

`POST /api/v1/admin/dynamic-app/rollback`

```json
{
  "source_version": 1,
  "expected_active_version": 2,
  "reason": "Restore approved HOME layout after a design regression"
}
```

A rollback does **not** overwrite history. Version 3 is created with the source layout and `revision` set to 3. The saved draft is deliberately unchanged; it can later be reviewed and republished. Authorization is checked server-side even if Admin UI hides the button.

## 2. Public (anonymous) APIs

The following endpoints are under `/api/v2/app` and return **no user-specific details, entitlement status, exam scores, API keys or admin drafts**.

| Endpoint | Query / Behavior |
|---|---|
| `GET /bootstrap` | `app_version_code=36&capabilities=...`; manifest + current fixed safe theme |
| `GET /manifest` | same; immutable snapshot metadata only, no draft JSON |
| `GET /screens/HOME` | same + `release=<version>`; raw immutable JSON document; checksum in `ETag` and `X-VDAE-SHA256` |
| `GET /themes/current` | fixed native-theme tokens only (not yet admin-editable) |

`capabilities` is the comma-separated set **actually implemented** in the installed native app, e.g. the `requiredCapabilities` list in the bundled HOME JSON. Do not confuse native capabilities with premium subscriptions. Public API routes use the existing `student-api` throttling policy.

**Compatibility rules:** If there is no published release, the app is too old, or the client lacks a required capability, the manifest responds `available:false` with `fallback:bundled_native`. Screen requests for an outdated or incompatible release return **409** with instructions to refresh/fallback. A release request never exposes the admin draft or old overwritten config.

**Integrity:** `screens/HOME` sends the exact stored JSON bytes. `sha256` in the manifest and response header is computed from those exact bytes. Apps must check it before activating a remote layout; SDUI-05 will implement this Android-side.

**Cache and CDN:** responses are public with a short 30-second revalidation policy. Configure CDN caching by the **full URL including app version, capabilities and release query parameters**; never strip the query string. A release rollback does not instantly invalidate already-cached configurations, and the Android sync system must revalidate at safe navigation points. If immediate revocation is required, also purge the relevant CDN objects.

## 3. Schema safety (HOME V1 only)

The server validator mirrors `android/core/sdui/SduiSchema`:

- `schemaVersion=1`, `screenId=HOME`; `revision` is server-owned.
- Typed registered components: `vertical_list`, `section`, `hero`, `text`, `exam_card`, `native_slot`, `divider`, `spacer`.
- Only `navigate` actions to the approved route allowlist; no arbitrary URLs, HTTP calls, scripts, payment/scoring commands, DEX/JAR/Kotlin downloads, or dynamic executable code.
- Maximum 128 KiB UTF-8 JSON, 96 components, depth 7, 20 declared capabilities, unique node IDs and validated UTF-16 text lengths.
- `home_exam_picker` and `home_active_mocks` are mandatory native slots, protecting exam picker and resume flow. The remaining supported HOME slots are `home_continue_learning`, `home_learning_tools`.
- Unknown properties and unsupported components fail validation. Android independently validates the downloaded document.

## 4. Database

Migration `2026_11_12_000003_create_dynamic_app_releases.php` adds:

- `app_screens` — latest draft JSON and optimistic revision counter.
- `app_screen_revisions` — append-only saves for draft history.
- `app_releases` — immutable published snapshots, SHA-256, capability/version constraints, rollback provenance.
- `app_config_state` — single serialized current-release pointer and globally increasing release sequence.

Existing `audit_logs`, `users`, `roles`, `permissions` are reused. No copy of the student/payment/entitlement database is created. Admin permissions are seeded in `RolePermissionSeeder`:

- `dynamic_app.read`: inspect saved drafts and releases. Recommended for authorized preview/review staff.
- `dynamic_app.manage`: edit and validate draft only. Recommended for designers/content managers.
- `dynamic_app.publish`: publish or rollback live layouts. **High-risk; recommended for superadmin or explicitly approved release operator only.**

No asset manager, feature flags, rollout cohorts or editable theme revision table is claimed yet. Those require the builder and distribution design in later phases.

## 5. Staging setup & tests (Windows PowerShell)

First back up the existing database and project. Run commands in the **`backend`** directory on a machine with PHP 8.2+, Composer dependencies, and a staging DB configured:

```powershell
composer install
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan test --filter=DynamicAppPart03Test
php tools/vdae_schema_smoke.php
php artisan route:list --path=api/v2/app
php artisan route:list --path=api/v1/admin/dynamic-app
```

Do not publish a remote layout to production until SDUI-05 Android sync, SDUI-06 screen integration, Android/DB E2E and rollback drills have passed. A backend publish alone does not change the installed Android UI.

## 6. Out of scope for SDUI-03

The Admin drag-and-drop interface and approvals (SDUI-04), Android remote manifest fetch/last-known-good cache/CDN invalidation (SDUI-05), wider screen integration (SDUI-06), full device QA/security audit (SDUI-07), and signed production rollout (SDUI-08) are **not** implemented by this backend ZIP.
