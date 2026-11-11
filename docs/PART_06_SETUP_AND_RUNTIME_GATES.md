# Part 06 — Setup, Migration and Runtime Verification

## Prerequisites
- PHP 8.2+, Composer 2, MySQL 8.0+ (prefer 8.4), Redis/queue as needed; PHP extensions PDO MySQL, mbstring, curl, xml, fileinfo, zip.
- Install dependencies (requires internet access): `cd backend && composer install --no-interaction --prefer-dist`.
- Copy `backend/.env.example` to `backend/.env`, configure `APP_KEY`, `DB_*`, `WEB_ALLOWED_ORIGINS=http://localhost:8080,http://127.0.0.1:8080`. No MSG91/Cashfree secrets should be copied into the source ZIP.
- Check **Part 01–05 existing migrations on a cloned database**; this revised cumulative package contains `2026_11_05_000014_create_mock_builder.php` AND `2026_11_05_000015_add_mock_publication_integrity.php`. Do not apply it directly on live production data without backup/testing.
- `php artisan migrate --force`, `php artisan db:seed --class=RolePermissionSeeder`.
- Initial admin bootstrap only via trusted CLI and verified phone possession, see `backend/routes/console.php`.
- Run API `php artisan serve --host=127.0.0.1 --port=8000`; from the `web/` folder run `python3 -m http.server 8080`; open `http://127.0.0.1:8080/mock-builder-admin.html` (never access by `file://` for API calls).

## End-to-end manual walkthrough
1. Sign in as authorized content/test manager; choose an exam with a **published syllabus** and **published fifth-option policy**.
2. Ensure Part 05 Question Bank has independently reviewed and approved questions mapped to that exam and exact syllabus/pattern.
3. Create Draft Mock. Configure exact blueprint allocations (must sum to question count). Choose manual, auto or hybrid question picking.
4. Validate. For insufficient approved pool, expect HTTP 422 and shortage rows. For cross-exam manual assignment, expect rejection.
5. Publish using expected revision: HTTP 201 with frozen paper version and SHA-256. Confirm `mock_test_questions` contains the expected number of rows and frozen JSON.
6. Change an approved source question/assignment; ensure old published mock version remains unchanged. Publish again to create a new version only when current approved pool is compatible.
7. For Live test, Schedule using ISO8601 with explicit offset, e.g. `2027-01-15T10:00:00+05:30`; join close must leave enough time for full attempt duration before test end. Reschedule before starting, or Cancel with audited reason.
8. Access `GET /api/v1/exams/{exam_slug}/mocks` and instructions; verify answers, explanation, `question_snapshot`, `correct_label` are not present. Unscheduled Live tests must not be publicly listed.
9. Run `php artisan test --filter=MockBuilderPart06Test`, plus entire `php artisan test --configuration phpunit.mysql.xml` in the MySQL test environment.
10. For deployment, test worker/scheduler, roles, backup/restore, concurrent publishing with two admins and live join/release policies. Do not declare production-ready until these pass.

## Automated local source checks
`bash scripts/verify_part6.sh` runs static schema/source/assets checks, PHP syntax, JS syntax, portable domain assertions, Python regressions and Part 05 checks. It **does not** run Laravel, MySQL, Composer, PHPUnit, Google Play or Native Android tests in this environment.

## API authorization
- Admin `GET` mock/version metadata requires `tests.read`; authoring/publishing/scheduling requires `tests.manage` and an admin-enabled Sanctum token.
- Student/Public mock catalog is intentionally **metadata-only** and is not an attempt API. Access eligibility/entitlements are enforced in Part 07, not claimed complete here.
