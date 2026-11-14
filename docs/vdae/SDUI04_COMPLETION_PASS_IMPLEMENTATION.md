# VertexExam VDAE SDUI-04 — Completion Pass (12 November 2026)

## Status — source implementation, not production certified

This is an **incremental completion of SDUI-04 Admin Builder** on top of SDUI-01 through SDUI-04. This pass improves all **27 staged non-HOME screens**, adds per-widget visual settings, a private media and reusable style library, and stronger source/test coverage. Existing HOME pilot and existing Kotlin/API publishing rules are unchanged. **The 27 future screens cannot publish to Android.** Browser preview is a simulation using sample data. Full SDUI-05 sync, SDUI-06 native integrations, Laravel/MySQL integration and real Android tests remain pending.

### Working additions

1. **Staged Screen Design Schema V2 (27 screens)**: localized content per widget, bounded style tokens, radius/padding, responsive density/align, allowlisted sample-data reference, audience/device/language preview rules and optional private image ID. Screen-wide options and independent ordering remain. All 28 real screens remain in the catalog. Every protected player/consent slot is forced visible to all sample personas.
2. **V1 compatibility**: server can read and validate stored legacy V1 staged drafts; it upgrades an old draft into V2 for visual editing and only writes a new V2 document after explicit Save. History remains unchanged. HOME is still the separate original Native V1 schema.
3. **Screen-aware inspector**: Content, Design, Data/Visibility, Compare, Layers, History. Visual cards are draggable in supported staged design preview; HOME remains an unchanged safe Native V1 layout editor. Undo/redo, keyboard shortcuts and unsaved-change warning added.
4. **Preview scenarios**: existing small/phone/tablet and Hindi/English plus sample audience controls; copied per-widget theme/padding/variant/radius and source labels render in browser. Targeting does **not** enforce user access or change backend entitlement.
5. **Reusable Style Templates**: create/list/archive server-backed style presets via `/api/v1/admin/dynamic-app/builder/templates`; also four local presets. Only safe properties are stored and copied between staged widgets. No executable JS/CSS allowed.
6. **Private Media Studio**: admin-only PNG/JPEG/WebP upload with <=2 MiB file size, <=4096px sides, <=16 megapixels, server MIME and dimension verification, private `local` Storage disk, authenticated media preview, audit logging and archiving. An approved `mediaId` may be referenced in a **design-only** widget. Media bytes are not public Android assets or CDN content. Archived assets cannot be saved in new staged drafts.
7. **Help**: settings include Hindi explanations and recommended values, including screen-specific toggles. The rendered studio still contains older English descriptive text in some areas.
8. **No arbitrary remote actions**: unknown fields, user-provided CSS/script, URL data sources, unknown widgets, unsafe enums and removed protected sections rejected. Existing `dynamic_app.read`, `.manage`, `.publish` permissions preserved; media/templates use read/manage only.

### API endpoints added

Under `/api/v1/admin/dynamic-app/` (existing Sanctum staff authorization):

| Method | Path | Permission | Operation |
|---|---|---|---|
| GET | `builder/templates` | `dynamic_app.read` | List active reusable styles |
| POST | `builder/templates` | `dynamic_app.manage` | Save approved style |
| DELETE | `builder/templates/{template}` | `dynamic_app.manage` | Archive a style |
| GET | `builder/media` | `dynamic_app.read` | Private media list |
| POST | `builder/media` | `dynamic_app.manage` | Multipart image upload (`image`, optional `name`) |
| GET | `builder/media/{asset}/image` | `dynamic_app.read` | Authenticated private image bytes |
| DELETE | `builder/media/{asset}` | `dynamic_app.manage` | Archive image metadata |

### Database migrations (additive)

- `2026_11_12_000005_create_app_builder_style_templates.php`
- `2026_11_12_000006_create_app_builder_private_media.php`

Existing SDUI-03 release schema and SDUI-04 draft/history schema remain intact.

### Staging setup (Windows / PowerShell)

Back up source and MySQL database. Extract the full ZIP on a test/staging environment. From `backend`:

```powershell
composer install
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan optimize:clear
php artisan route:list --path=api/v1/admin/dynamic-app
php artisan test --filter=DynamicAppBuilderPart04Test
php artisan test --filter=DynamicAppBuilderCompletionTest
php tools/vdae_schema_smoke.php
php tools/vdae_builder_smoke.php
php tools/vdae_builder_completion_smoke.php
```

Open `/admin`, authenticate with a staff account with `dynamic_app.read` and `dynamic_app.manage`, select **App Builder Pro**. Open any non-HOME screen. In the right Inspector choose a preview widget; use the Content, Design and Data tabs, try visual drag/drop, then Save Draft. For reusable styles, choose **Style Templates**; for private images, use **Media Studio**, then choose the image in a staged widget's Data tab. The **HOME** branch uses only the prior native HOME validator and back-end release pipeline; data/UI changes to other screens remain unpublished.

### Required before production / remaining scope

- Run real MySQL migrations and Laravel PHPUnit, including `DynamicAppBuilderCompletionTest`; use an isolated staging database and verify archiving, image uploads and permissions.
- Test real Laravel Admin sign-in, cross-origin/HTTPS configurations, two-admin revision conflicts, repeated image uploads, upload quotas and storage cleanup.
- Finish full design features: arbitrary nested grid/columns, user-defined widgets/components, global template linking and changes, multi-select/alignment guides, richer property states, full theme/navigation Android integration, advanced data binding, assets CDN/cleanup and performance budgets.
- Reviewer approval, rollout targeting, scheduled releases, full release diff, screenshot regression comparison and real-device draft preview are pending. Existing server HOME publish remains permission controlled but is not reviewer-gated.
- **SDUI-05:** manifest sync, offline cache/rollback, preview-on-device; **SDUI-06:** native integration of the 27 other screens; original Player/Billing/OTP/scoring remains isolated.

### Safety notes

- `source checks PASS` is **not** a declaration of a working release build.
- Browser test APIs are mocks; no actual MySQL/production endpoint was contacted here.
- Never use media staged here as an externally accessible CDN URL until separately approved, scanned and published through a dedicated native-safe asset pipeline.
- Screen-specific preview targeting is illustrative and is **not** premium authorization.
