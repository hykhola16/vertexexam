# Part 04 local build, verification, testing and risks

## 0 — Source and 25 screen preservation

The cumulative ZIP carries Parts 01–03 + all 25 approved PNG reference files at `assets/reference-screens/screen01.png` … `screen25.png`; the original nested archive is excluded from the clean Part 17 package. PNG files are **references**, not implemented native Android UI. Android visual implementation is scheduled for Part 14.

## 1 — Local requirements

PHP 8.2+, Composer v2, MySQL 8+ or SQLite for unit tests, extensions `mbstring`, `pdo_mysql`/`pdo_sqlite`, `xml`, `fileinfo`, `openssl`, `curl`, `zip`. A Node.js runtime is recommended to verify JS syntax, not required by Laravel.

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
# configure your own MySQL credentials in .env (no live secrets in ZIP)
php artisan migrate
php artisan db:seed --class=RolePermissionSeeder
php artisan route:list --path=api/v1
php artisan serve --host=127.0.0.1 --port=8000
```

**Admin account:** Register and verify your own mobile number via Part 03 first. Then from your **trusted server shell**, grant the Content Manager role to that existing verified account:

```bash
php artisan vertex:admin:grant-exam-role 9876543210
# confirmation prompt is required; no default admin credentials are created
```

Log in again in the Exam Admin UI to receive a role-aware `admin` token. There is **no hardcoded admin password**, no web signup that creates an Admin automatically, and no API bypass. The CLI command requires a verified active user and an explicit confirmation (or `--yes` for trusted automation), and audits the change.

Optional local/test DEMO ONLY (not official exam syllabus):

```bash
php artisan db:seed --class=DemoExamIsolationSeeder
```

This creates two independent **draft** exam records with separate Mathematics difficulty profiles, not official Police/CET data. Preview and publish manually; the seeder refuses to run outside local/testing. Never deploy demo values as a real question difficulty policy.

Serve UI (second terminal):

```bash
cd web
python -m http.server 8080
# open http://localhost:8080/exam-syllabus-admin.html
```

`WEB_ALLOWED_ORIGINS` in Laravel `.env` must list the UI origin. Avoid using `file://`. Login uses memory-only Bearer tokens; sign out after management.

## 2 — Create exams and distinct subjects

1. Create draft Haryana Police and CET Group D exams, distinct slugs.
2. Create one `maths` Subject row in EACH exam with its own difficulty mix, weight and seconds.
3. Create master topic → category topic → micro concept under each correct exam-specific parent.
4. Repeat for other subjects until every active sibling group sums to 10000 weight basis points and each subject's difficulty sums to 100%.
5. Publish each exam separately. Public Android/Website APIs see only published snapshots.
6. Edit the working draft; public content stays unchanged until a new publish.
7. Try linking Police concept to Group D concept: API rejects it; direct database FK should reject too.

## 3 — Automated checks

```bash
# dependency-free actual domain assertions:
php backend/tools/taxonomy_contract_smoke.php

# PHP lint all source:
find backend -name '*.php' -not -path '*/vendor/*' -print0 | xargs -0 -n1 php -l
node --check web/assets/exam-admin.js
python3 scripts/verify_part4.py
python3 -m unittest discover -s tests -v

# Laravel/PHPUnit (when Composer installed):
cd backend
php artisan test --filter=Exam
php artisan test
php artisan migrate:fresh --env=testing
```

CI runs SQLite PHP feature tests and MySQL 8.4 migration/integration tests; verify both before production. The current execution environment lacks Composer and PDO drivers and therefore cannot give a verified runtime pass.

## 4 — Migration of old content

Do not import old Subjects by name alone. `scripts/legacy_exam_taxonomy_dry_run.py` accepts a cleaned CSV export and checks duplicates/orphans; it does **not** modify the database. Full migration with reliable source DB IDs and question mappings is deferred until original DB is supplied and Part 15. Source ZIP alone is not proof of production DB consistency.

## 5 — Release blocking conditions

- No cross-exam parents, prerequisites, visible concepts or unauthorized access.
- Independent subject difficulty profiles and versioned snapshots verified in real MySQL + SQLite.
- No actual production admin usage before token/session hardening and roles audit in Part 12.
- 25 PNG checksum/integrity preserved.
- Android Gradle build and original screenshots visual regression remain open from Part 01/14, and do not become falsely marked complete.
