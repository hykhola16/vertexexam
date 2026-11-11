# Part 08 — Deep-Reaudit Runtime Runbook

## Purpose
This package supersedes the first Part 08 ZIP and preserves Parts 01–07 and all 25 original PNGs. Changes are source-reviewed and have portable/static/browser coverage. It is **NOT certified for production** without the gates below.

## Baseline commands (no database required)
```bash
bash scripts/verify_part8_reaudited.sh
```
This runs PHP syntax, Part 08 domain/portable checks, inherited Part 01–07 regressions, six responsive Chromium mocked-API scenarios, new source audit assertions and 25 PNG checks.

## Fresh MySQL runtime verification (release blocker)
Run only on **throwaway** test MySQL 8.4, never on live data:
```bash
cd backend
composer install --no-interaction --prefer-dist
php artisan migrate:fresh --env=testing
php artisan db:seed --class=RolePermissionSeeder --env=testing
php artisan test --configuration phpunit.mysql.xml --filter TestResultPart08Test
php artisan test --configuration phpunit.mysql.xml
```
`phpunit.mysql.xml` deliberately configures a separate `vertexexam_v2_test` database and test-only credentials for local/CI. Customize privately if needed; never copy test settings to production.

## Correction pipeline
Authorized admin POST `/api/v1/admin/result-papers/{version}/correct-key` with `{ "reason":"verified answer key source ...", "corrections":{"1":"B"} }`. The correction is **published-paper-wide**. The server immediately processes a bounded batch. For larger papers, results and review/leaderboard are held until all finalized attempts are reconciled.

Poll `GET /api/v1/admin/result-papers/{version}/correction-status`, then schedule or run:
```bash
php artisan results:reconcile-paper-keys --limit=100
php artisan results:calculate-pending --limit=100
php artisan attempts:finalize-expired --batch=100
php artisan schedule:run
```
Production cron must invoke `php artisan schedule:run` every minute and queue workers must run. Retry errors remain visible via correction status and server log; **do not manually mark a failed batch completed**.

## Manual cases required before any release
1. Two independent students taking the same mock: correct its key; verify both records revise, old evidence remains, and no mixed scores are publicly accessible during processing.
2. A third student finalizing after correction: ensure uses the latest paper-wide key.
3. Exactly simultaneous correction submission, result fetch, scheduler reconciliation, and leaderboard publishing on MySQL; ensure optimistic conflict or proper serialization.
4. A published *live* mock rescheduled before start and later superseded: old version's result release window persists and historical leaderboard endpoint remains scoped.
5. Both fifth-option patterns: E=explicit-skip versus E=actual-answer; blank/never-visited charged once with 0.945/0.970 point rules.
6. Tamper a test result item/receipt/paper hash in a disposable database; student result, review and admin integrity endpoint must refuse the corrupted evidence.
7. Test result preview/release/response to key corrections on actual Android/web clients, not just mock-browser network.
8. Large leaderboard performance/concurrency and memory profile on intended dataset; do not claim million-student load capacity from these source tests.
9. Security check: only `results.correct` can submit paper-key corrections; only `results.release` can change policies/leaderboards; nonowners cannot read review/media/history.
10. Full ZIP deployment staging, migrations, backup/rollback, version-pinned existing data and signed AAB/app build (future Parts 14–16).

## Scope boundary
Part 08 supplies backend results, admin web and API contracts. Native Kotlin functional result screens are scheduled for Part 14; reliable question-active-time capture remains unavailable until instrumented and verified. Billing entitlements belong to Part 15. Historical data may require reconciliation after migration; `migrate:fresh` is never acceptable on a production database.
