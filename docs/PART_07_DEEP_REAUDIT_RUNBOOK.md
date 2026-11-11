# Part 07 deep re-audit runbook

## Execute portable checks
From project root: `bash scripts/verify_part7_reaudited.sh`. It reruns all inherited Parts 01–06 checks, Part 07 portable test contracts, static PNG verifications and browser checks when Chromium+Playwright are available.

## Mandatory MySQL staging gates (NOT run in packaging environment)
1. Install PHP 8.3+, extensions `mbstring pdo_mysql xml curl fileinfo zip`, Composer 2 and MySQL 8.4.
2. `cd backend && composer install && cp .env.example .env && php artisan key:generate`.
3. Set staging `DB_*` credentials in `.env`, configure cache/queue, and run `php artisan migrate --force` on an empty staging database first.
4. `php artisan db:seed --class=RolePermissionSeeder`.
5. `php artisan test --configuration phpunit.mysql.xml --filter TestAttemptPart07Test`.
6. `php artisan test --configuration phpunit.mysql.xml` for all inherited features.
7. Perform actual HTTP concurrency: two starts against the same student/mock, racing saves (client_sequence 1 and 2), simultaneous submission, submit at server deadline, schedule cancellation/expiry, reconnect, 100+ parallel students. Assert single receipt, idempotency and no answer leakage.
8. Assert E explicit skip, E genuine answer, blank and never-visited scoring evidence from V2 receipt; compare against TestResponses and FrozenPaper verifier.
9. Test 5 MB question images, invalid hash, unauthorized student, read after submission, admin-only audit. Test scheduler with queue worker process running.
10. Configure live MSG91/entitlements only in their respective later stages. Nonfree Mocks intentionally fail closed until Part 15.

## Browser
`python -m pip install playwright`, `python -m playwright install chromium`; `python tests/browser/part07_player_interaction.py`. This uses mocks and exercises responsive layout plus UI controls, not a live Laravel server.

## AAB/Android
This is an API/backend development stage. The 25 full native Kotlin Compose Screens are scheduled for Part 14 and are NOT complete here. Build/Gradle verification remains a release-blocking gate.

## Incident recovery
Do not edit published paper or receipt in-place. Use a versioned correction/regrade workflow (Part 08). Preserve `answers_sha256`, `responses_snapshot`, `mock_test_version_id`, event log and database backup for forensic review.
