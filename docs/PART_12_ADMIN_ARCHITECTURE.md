# Part 12 — Unified Admin Console

## Status

The unified admin source is implemented in `web/admin.html` and `web/assets/admin-panel.{css,js}`; its Laravel APIs are in `backend/app/Http/Controllers/Api/V1/Admin/`. The seven earlier functional editors remain present and are reached through the new single-window shell without re-entering the password. This source is **not** a runtime-certified production deployment.

## 15 management sections

1. Dashboard — real, permission-filtered account, question, mock and learning counts, limited audit activity.
2. Students — search, inspect, suspend/reactivate, revoke sessions; no direct answer mutation.
3. Exams & Syllabus — existing published version editor.
4. Question Bank — existing exam-specific import, policy, revision and independent review editor.
5. Mock & Live Tests — existing versioned mock builder and schedule editor.
6. Weakness Intelligence — Part 09 rules and recomputation.
7. Smart Practice — all five independent modes and Part 10 rule manager.
8. Recovery & Revision — Part 11 independent recovery and 1/3/7/15 day engine.
9. Results & Analytics — Part 08 result correction/release controls.
10. Plans & Billing — disabled pending Part 15 actual payment/entitlement API.
11. GSM Villages — disabled pending Part 15 registration/payment.
12. Communications — **internal-only staff notices**; no WhatsApp/SMS/email send implied.
13. Website & Content — editable content and immutable published versions; public `/api/v1/content/{slug}`.
14. Support & Security — tickets, staff-role changes (restricted), audit log.
15. System Operations — readiness, queue counts, non-sensitive failed-job identifiers; backup status explicitly unverified.

## Security design

- Laravel Sanctum `auth:sanctum` + `abilities:admin` + `account.active` + `throttle:admin-api` + per-action `permission:*` middleware. Navigation is *not* an authorization boundary.
- Privileged role assignment cannot grant `super_admin`, change the user's own roles, or alter a super-admin account. Reassignments revoke all target sessions and are audited; role management requires `staff.manage` (seeded only through super-admin bypass by default).
- Privileged backend returns only fields appropriate for the endpoint; no raw failed-job stack traces or credentials in the UI.
- Trusted iframe editors share the **same origin** as the Admin shell. `postMessage` checks both exact parent window and exact origin. Authentication token is transient/in-memory, never passed as URL query string, localStorage or sessionStorage. **Host only trusted static editor assets on that origin** and enforce a strong Content Security Policy on deployment.
- Existing standalone editor login pages remain functional for controlled migration. The primary route is the unified `web/admin.html` entrypoint.
- Content is serialized to immutable publication snapshots with SHA-256; draft edits cannot silently replace or unpublish the current public version. Display content as text or sanitize on rich-text render, never trust raw HTML.
- No payment collection, invoices, subscriptions or outbound messaging has been falsely marked live.

## Deployment

Serve `/web` over the same HTTPS origin for all admin assets. Configure Laravel API CORS to allow only the intended Admin website origin; cookie-based auth requires CSRF protection, but the current Admin uses bearer tokens with `credentials:omit`. Seed `RolePermissionSeeder` after the new migration, and use only an approved existing super-admin for initial operator access. Do **not** add default admin passwords.

## Responsive goal

Viewport 320–1440px tested with a browser and simulated API. A 400% browser zoom on a 1280px viewport approximates ~320 CSS px, but native browser zoom with real integrated data still requires device verification.
