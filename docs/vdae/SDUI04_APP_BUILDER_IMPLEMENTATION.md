# VertexExam VDAE — SDUI-04 App Builder Pro

## State and scope (12 November 2026)

Implemented as source code on top of SDUI-01/02/03. This is **not** a production-certified Android update. It extends the existing Laravel Admin application and reuses the SDUI-03 HOME release API; no WebView is introduced into Android.

### Delivered

- Dedicated `App Builder Pro` entry in existing permission-filtered Laravel Admin navigation, opened as a same-origin authenticated editor.
- Private standalone editor page `/app-builder-admin` and responsive CSS/vanilla JS workspace, mirrored in `backend/public` and `web`.
- Catalog of exactly **28 real Android Page routes** with 25 design PNG references; `ADDRESS`, `ADDRESS_CHANGE`, and `BOOKMARKS` have no PNG reference.
- Independent per-screen staged design documents for the 27 non-HOME routes. Each has its own localized headings/descriptions, approved layout and color presets, specific toggles, widget order/visibility, revision and audit history.
- HOME native SDUI V1 canvas with nested component layers, selectable properties, bilingual content, approved route dropdown, safe add/duplicate/delete, drag reorder within a parent, move buttons, undo/redo, 3 preview sizes, language toggle, server validation, draft save and publish.
- Revision-history read APIs for staged screens and HOME. Older documents are loaded into the visual editor as **unsaved** changes; publishing remains a separate step.
- Release Center showing published HOME snapshots and permission-checked rollback that creates new immutable versions via the existing SDUI-03 service.
- Staged, server-backed Global Theme and Navigation Studio drafts with independently validated token/route allowlists and revision concurrency. These are **not published** to Android in SDUI-04.
- Strict reject-by-default backend validation for unknown fields, invalid types, unauthorized route injection, removed protected slots, duplicate widgets, and invalid color/layout presets.
- Permission separation: `dynamic_app.read`, `dynamic_app.manage`, `dynamic_app.publish` unchanged. Existing Sanctum admin middleware and audit writer reused.
- `App Builder Pro` iframe session is same-origin only; tokens are held in memory and never embedded into links or local storage.

### Native support constraints

- HOME alone has a publishable SDUI-03 native V1 schema, and **only supported Kotlin components** can be used.
- All 27 other routes have separate **saved design specifications only**; no new native screen renderer was added in this phase.
- HOME backend publish affects only the versioned **server manifest**; Android production builds still do **not** fetch/activate it. SDUI-05 Android sync and SDUI-06 native screen integration are prerequisites for actual in-app changes.
- Web phone/tablet preview is a visual *browser simulation*, not true device/Compose preview.
- New native widgets, chart, grid, asset library/upload, device preview, advanced conditional actions, admin approvals, analytics on rollout and full remote theme application are **not implemented**. These must not be represented as live capabilities.
- Native exam scoring, option E, timer, authentication, OTP, purchases and entitlements remain untouched.

## New/modified routes

All below use existing `/api/v1/admin/dynamic-app/` prefix, Sanctum and permissions.

| Method | Path | Permission | Operation |
|---|---|---|---|
| GET | `builder/catalog` | `dynamic_app.read` | 28-route metadata with screen-specific controls |
| GET | `builder/screens/{screen}` | `dynamic_app.read` | Staged design for a non-HOME route |
| PUT | `builder/screens/{screen}/draft` | `dynamic_app.manage` | Optimistic-save staged design (`expected_revision`, `document`, optional `note`) |
| GET | `builder/screens/{screen}/revisions/{revision}` | `dynamic_app.read` | Historical staged design snapshot |
| GET | `builder/globals/{theme\|navigation}` | `dynamic_app.read` | Staged design tokens/navigation |
| PUT | `builder/globals/{theme\|navigation}/draft` | `dynamic_app.manage` | Optimistic-save global design draft |
| GET | `screens/HOME/revisions/{revision}` | `dynamic_app.read` | Historical HOME draft snapshot |

Existing `screens/HOME`, `screens/HOME/draft`, `validate`, `publish`, `rollback` and `releases` keep their SDUI-03 behavior and authorizations. No endpoint to publish a staged non-HOME/global doc exists.

## Schema & DB

Migration: `backend/database/migrations/2026_11_12_000004_create_app_builder_staging.php`.

- `app_builder_drafts`: latest per-screen or global staged document and lock revision.
- `app_builder_draft_revisions`: append-only staging history with author, note and SHA-256.
- `app_screens`, `app_screen_revisions`, `app_releases` from SDUI-03 are not duplicated.

All 27 non-HOME routes have a registered list of widgets, two screen-specific control flags plus common bilingual titles, layout-density token, and accent token. Required player QUESTION/NAVIGATION and instructions CONSENT widgets cannot be hidden. The UI does not accept arbitrary actions, CSS, remote scripts or executable code.

## Setup on existing staging backend

Back up the project and DB first. From the Laravel `backend` directory:

```powershell
composer install
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan optimize:clear
php artisan route:list --path=api/v1/admin/dynamic-app
php artisan test --filter=DynamicAppBuilderPart04Test
php tools/vdae_schema_smoke.php
php tools/vdae_builder_smoke.php
```

Open the normal `/admin` UI over HTTPS (or an allowed localhost development server), sign in with an authorized staff account, then choose **App Builder Pro** in the sidebar. Save staged changes, verify in the browser preview, and use HOME Validate before any HOME backend publication. Publish permission is deliberately not granted to Content Manager.

## Verifications executed here

- PHP lint: **401/401 files PASS**.
- Standalone builder validator: **26/26 PASS**.
- Existing HOME schema smoke: PASS.
- Existing Part 17 source preflight: `SOURCE_CHECKS_PASS` (includes web/public parity, API route/controller references, hygiene; not a production gate).
- JavaScript syntax (`node --check`) for both Admin and App Builder: PASS.
- Browser automation against **mocked REST responses**: catalog 28, HOME add, draft save and publish dialog, Weakness staged edit/save, Release Center, global theme and navigation staged save: PASS with no page script errors.

**Not executed:** Laravel PHPUnit integration tests (no Composer `vendor` in this container), real MySQL migrations, real API/role integration, native Android Gradle build/device tests, actual remote delivery to installed Android release builds, multi-admin real DB conflict race, full accessibility/performance matrix. Complete these before production deployment.

## Backward compatibility and safety

New migrations are additive. Existing Android code, login, billing, question bank, mocks and website content modules remain unchanged. Admin navigation, website `web`/`backend/public` mirror, Laravel routes and existing SDUI-03 controller/manager were extended. External asset uploads and arbitrary executable actions are not allowed by this Studio.
