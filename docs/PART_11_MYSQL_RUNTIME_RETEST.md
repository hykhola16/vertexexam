# Part 11 — MySQL/Laravel Runtime Gate (not executed in current artifact environment)

## Prerequisites

PHP 8.2+ (prefer 8.3), Composer 2, MySQL 8.0+ with UTF8MB4, Laravel app env and a writable testing DB. **Never run pending migrations or seeders directly on production without a verified backup and staging rehearsal.**

```bash
cd backend
composer install --no-interaction --prefer-dist
cp .env.example .env
php artisan key:generate
# Edit .env with a private test DB and DB credentials (do not commit).
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder
php artisan db:seed --class=PracticeRuleSeeder
php artisan db:seed --class=WeaknessEngineSeeder
php artisan db:seed --class=RecoveryRuleSeeder
php artisan route:list --path=api/v1
php artisan test --configuration phpunit.mysql.xml --filter=RecoveryPart11Test
php artisan test --configuration phpunit.mysql.xml
php artisan recovery:expire --limit=100
php artisan schedule:run
```

## Required end-to-end test fixtures (MySQL)

1. Seed published Police and Group D exams with **different** subjects, difficulty/pattern versions, at least 40 independent eligible questions per tested concept, and appropriate approved mappings.
2. Run real finished mock and official Released Result/Weakness V2 analysis to reach sufficient-evidence weak concept.
3. Perform at least three *different* correctly answered Practice questions, finalize their independent low-stakes evidence. Advance clock beyond minimum delay.
4. Start recovery; verify paper only uses deterministic holdout never-seen questions, not previously visited Mock/Practice or prior Recovery questions. Assert no answer/explanation leak before submit.
5. Exercise Haryana Police `decline` E=Skip and a five-actual-answer `answer` E; verify Blank and Not Visited separate; 5/6 passes but all E never passes.
6. Concurrent session starts for one user, stale sequential save, repeated UUID save after submission, duplicate submissions; verify one active/one receipt/locked state.
7. Recovery pass -> **provisional**; day 1/3/7 due revision from seen non-holdout practice questions; failed revision -> needs_practice, new practice re-arms a new cycle.
8. Day-15 NEW recovery questions after all revision stages; pass -> verified; fail -> needs_practice. Check historical receipts, question sets and events remain frozen.
9. Publish a corrected official answer key, recalculate Part 08 results and Part 09 weakness report: material result revision change invalidates old verified badge without UTC-day false invalidation.
10. Inspect ACL ownership for student A and B, admin permissions, expired deadline finalized with/without scheduler, and media hash/ownership enforcement.
11. Run 100+ concurrent student attempts and timed expiry under queued workers, profile DB indexes/locks and assess slow `MAX_SCAN` bounds.

## Known limitations

The present container lacks Composer dependencies and a MySQL service; `php artisan test` and real authenticated DB calls have **not** been executed here. Browser interaction checks use stubbed APIs. Completion means source integrated and portable/structural checks passed, **not** production/runtime certified. Native Android recovery/revision screens are Part 14.
