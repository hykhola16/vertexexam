# Part 08 — Setup & Runtime QA Gates

## Developer setup (Linux or Windows equivalent)

1. `cd backend && composer install`
2. Copy `.env.example` to `.env`; set a new `APP_KEY`, MySQL credentials, queue/cache/storage. Do not use live credentials in tests.
3. `php artisan migrate --force` on an isolated test/staging database first; then `php artisan db:seed --class=RolePermissionSeeder`.
4. Run `php artisan route:list --path=api/v1` and verify result routes with Sanctum + `permission` middleware.
5. Run `php artisan test --configuration phpunit.mysql.xml --filter TestResultPart08Test` and then the full PHPUnit suite.
6. Run `php artisan results:calculate-pending --limit=100` and check the result rows. Schedule `php artisan schedule:run` every minute with a supervised worker in production.
7. `bash scripts/verify_part8.sh` for syntax, portable domain and browser checks.
8. Use Chrome/Firefox/Safari responsive testing on `web/result-analytics-admin.html`. Test keyboard navigation, 320/360/390/768/1024/1440px, 200–400% zoom and Hindi/English content.

## Mandatory integration cases (not verified in this environment)

- New MySQL database schema, foreign keys, fresh migration, down/rollback, MySQL 8.4 strict mode.
- Part 07 finalization -> Part 08 result -> review. Re-request is idempotent.
- A correct, wrong, E-explicit skip, E-real answer, visited blank, not-visited score exactly once under both Haryana Police and CET policies.
- Attempt option shuffle maps displayed labels to canonical frozen answers, including answer review.
- Corrupted receipt SHA, corrupted frozen paper, cross-exam mismatch abort scoring.
- Concurrent `ensure()` calls produce one `test_results` row and one initial revision per attempt.
- Admin correction requires permission and expected revision; previous revision preserved, stale leaderboard blocks until republished.
- Result release and review release checked independently; live paper cannot expose answers during test.
- Unauthorized student cannot view another user's result or review media.
- Disputes cannot be created for nonexistent question or unreleased answer review.
- 100k+ completed attempts: load-test batch scoring, leaderboard materialization and pagination. Before high-volume rollout, scale snapshot publishing as queued/chunked work and stress-test MySQL concurrency.
- Production backup/restore, rollback rehearsal, security testing, Android/Web integration.

## Runtime dependency gap

The development container contains PHP CLI but **not Composer/vendor or MySQL**. Do not treat a PHP `-l` or portable domain success as a successful Laravel runtime test. CI workflow `.github/workflows/backend-part08.yml` runs the missing tests on a real MySQL service.

## Non-breaking statement

No changes to Android app version, package ID, original 25 PNG assets or older source modules. Android native results UI remains Part 14.
