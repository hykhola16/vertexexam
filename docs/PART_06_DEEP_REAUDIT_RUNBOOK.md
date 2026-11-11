# Part 06 deep-audited version — setup and verification

## Install / migrate

1. Extract the entire cumulative ZIP. Keep Parts 01–05 and **25/25** original PNGs intact.
2. `cd backend && composer install --no-interaction --prefer-dist` (PHP >=8.2; Composer 2; MySQL 8.0+/8.4; extensions pdo_mysql, intl, mbstring, curl, xml, fileinfo, zip).
3. Copy `.env.example` to `.env`; set APP_KEY and an isolated test DB. Never insert API secrets into the ZIP.
4. Apply all migrations in filename order on a cloned/test database. **New to this revision:** `2026_11_05_000015_add_mock_publication_integrity.php`. Existing historical versions may have NULL `publication_sha256`; new published versions must have 64 hex digits. Do not backfill an unverifiable checksum.
5. Seed `RolePermissionSeeder` and provision a privileged Admin only through trusted CLI.

## Local offline checks (run from project root)

```bash
bash scripts/verify_part6.sh
php backend/tests/contract_mocks_deep_audit.php
python3 scripts/audit_part06_deep.py
```

## Laravel/MySQL gates (must run before production)

```bash
cd backend
php artisan migrate:status
php artisan migrate --force
php artisan test --configuration phpunit.mysql.xml --filter=MockBuilderPart06Test
php artisan test --configuration phpunit.mysql.xml
```

Test independently on fresh and upgraded databases. Exercise: two exams' different difficulty distributions; quota and shortage failures; media file missing/changed SHA; wrong/explicit-E/blank frozen policy; repeated and concurrent publish; stale revision 409; manually ordered questions; Live schedule reschedule/cancel; permission denied to student; bad published paper integrity blocked; public answer-key leakage regression.

## Admin UI & API

Serve `web/` over HTTP and run the authorized Laravel API. Open `web/mock-builder-admin.html` and select a published Exam, then Create Mock. For `full` tests, use **Generate from Published Syllabus**, review subject/difficulty quotas and confirm the exact approved pool before publishing. In Versions & Audit, click **Verify Integrity**; it must return the paper hash and publication hash without revealing it to student endpoints.

`GET /api/v1/admin/exams/{exam:slug}/mocks/{mock}/versions/{version}/integrity` requires `auth:sanctum`, admin ability, active account and `tests.read` permission. The same verifier is **required** at Part 07 attempt creation; do not trust client-side timers or a mutable question assignment during attempts.

## Known boundaries

The Part 06 ZIP is source-implemented and portable/static-tested, **not** certified production-ready. Part 07 builds attempt state, server-authoritative timer, autosave, E-vs-blank responses and secure media delivery. Full native Kotlin screen implementations are scheduled for Part 14.
