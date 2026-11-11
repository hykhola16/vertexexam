# Part 07 — Setup, audit and remaining release gates

## Source checks (executed in packaging environment)
```bash
bash scripts/verify_part7.sh
```
This runs all inherited Parts 01–06 portable checks, the Part 07 static source checks, the Part 07 pure PHP policies, Node JS syntax and PHP lint.

## Run a real Laravel/MySQL environment (NOT executable in packaging container)
```bash
cd backend
composer install --prefer-dist
cp .env.example .env
php artisan key:generate
# Configure a disposable MySQL database and server credentials in .env
php artisan migrate:fresh --seed
php artisan route:list --path=api/v1
php artisan test --configuration phpunit.mysql.xml --filter TestAttemptPart07Test
php artisan test --configuration phpunit.mysql.xml
php artisan queue:work --queue=otp,default,diagnostics
php artisan schedule:work
```
**Never use `migrate:fresh` on a production database**; it deletes all tables. On production, back up and use `php artisan migrate --force` after testing the migration on staging.

## Test the development player
Serve `web/` on a local test origin (or integrate with the student website in Part 13). Open `attempt-player-dev.html`, set the Laravel API base, use a deliberately created verified student token, select exam and published free mock. The token field is in-memory only. If student and API origins differ, use explicit restricted CORS for the test origin. Avoid exposing bearer tokens in a public/production browser page.

## Required runtime acceptance gates still pending
- Composer/actual Laravel 12 boot and `php artisan route:list`.
- MySQL 8.4 fresh migration, foreign-key enforcement and rollback (including composite exam/version/position keys).
- PHPUnit Feature tests with genuine DB transactions (attempt start/resume, E/blank, 5-answer E, stale saves, expiry, live admission, ownership, paid fail-closed).
- Concurrent workers: multiple Start/Save/Submit requests to check locks and idempotency; high-throughput load test.
- Scheduler background expiry against real MySQL and Redis/queue.
- Authenticated Question Media image/MIME/hash/permission checks with real stored files.
- Browser API interaction (current browser check uses static page DOM, without Laravel live APIs).
- Android Studio compilation, Compose Screen 10 visual fidelity and offline/rotation/insets tests (Part 14).
- Google Play/Cashfree/GSM entitlement integration (Part 15), scoring and leaderboards (Part 08).

Part 07 source is NOT production-certified until all applicable runtime gates pass.
