# Part 10 staging retest and release blockers

Source package **not production verified**. Preserve the Parts 01–09 frozen schema & migrations. Work on a backup staging database first.

```bash
cd backend
composer install --no-interaction --prefer-dist
cp .env.example .env # if not already configured; set secure APP_KEY and isolated staging DB
php artisan migrate:status
php artisan migrate --force
php artisan db:seed --class=PracticeRuleSeeder --force
php artisan test --configuration phpunit.mysql.xml --filter PracticePart10Test
php artisan test --configuration phpunit.mysql.xml
php artisan route:list --path=practice
php artisan queue:work --queue=learning,default --tries=3
php artisan schedule:work
php artisan practice:expire
```

Configure MySQL 8+ and independently authenticated student/admin accounts with published syllabus, question pattern, approved question assignments, media storage, Part 09 computed weakness profile. Do not add production secrets to ZIP. Run `bash scripts/verify_part10.sh` from repository root for local portable source/asset checks; `python tests/browser/practice_part10_browser.py` requires Chromium/Playwright and uses mock responses.

**Staging acceptance gates:**
1. Migrations, composite FK, seed, rollback/upgrade. MySQL integration tests on full suite (not just PHP -l).
2. Isolate Police/CET subject pools and approved revision/pattern pinning; ensure E=not-attempted vs genuine E and blank semantics.
3. Run each of the five modes under authenticated student IDs; shortage and stale weakness cases.
4. Repeat cooldown/recovery holdouts, publication vs supersession while session starts, immutable snapshots, private image routes.
5. Concurrent start, idempotency keys, out-of-order autosave, submit vs expiry, server deadlines; retry queue worker and verify scheduler expiration.
6. Payment entitlement in Part 15; do not consider paid test access production-ready before integration.
7. Review security (no pre-submit key), student ownership, admin RBAC, rate limits, CSRF as applicable; UI in zoom 50–400%; mobile physical devices at Part 14.
8. Inspect performance under many concurrent sessions. These environment-dependent checks have **not been run** in this package.
