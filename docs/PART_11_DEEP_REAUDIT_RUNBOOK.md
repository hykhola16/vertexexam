# Part 11 deep audit — staging/runtime retest gate

**Important:** A complete source review is not proof of a production-safe deployment. Do **not** apply the migration to a live database without an independently restorable backup and a successful dry run on a clone.

## Requirements

PHP 8.3+ with mbstring, XML, PDO MySQL and zip; Composer 2; Laravel 12 dependencies (`backend/composer.json`); a disposable MySQL 8.4 database; Node 22; Python 3.12 with Playwright for browser harness. The supplied source does **not** include `vendor/` or a Composer lockfile, so validate dependency resolution separately.

## Source/portable checks

From project root:

```sh
bash scripts/verify_part11.sh
php backend/tests/contract_recovery_deep_audit.php
php backend/tests/contract_recovery_revision_audit.php
python tests/browser/recovery_part11_browser.py
```

## MySQL migration dry run

1. Copy the existing database to a **test/staging clone**. Confirm that all prior migrations through `2026_11_05_000022_create_recovery_revision.php` are installed.
2. `cd backend && composer install --no-interaction`.
3. Configure a disposable `.env` DB connection. `php artisan migrate:status` then `php artisan migrate --force` on the **clone only**. Check `000023_harden_recovery_integrity` specifically.
4. Verify existing historical Recovery states retained their correct prior status. The new migration converts only old exam-wide hashes matching the exact original run; stale or modified historical evidence remains flagged rather than silently repaired.
5. Verify the new MySQL composite FKs reject cross-session response/save receipts and schedules belonging to another recovery state.
6. Run: `php artisan test --configuration phpunit.mysql.xml --filter='Recovery.*Part11Test'` followed by `php artisan test --configuration phpunit.mysql.xml`. The MySQL testing XML uses isolated test credentials; replace these with your disposable database environment as needed.
7. Run concurrent scenarios (at least two workers/requests per student): start/duplicate start, autosave/stale replay, final submit/expiry, delayed recheck admission, and queue retry. Assert one finalized receipt and no mixed state.
8. Confirm a change in **unrelated** concept B does not invalidate concept A; change in A does invalidate A. Confirm day rollover alone triggers a legitimate weak-analysis refresh rather than revoking recovery.
9. Confirm failing a recovery and repeating **old** practice questions does not rearm; newly answered different question fingerprints after the specified delay do.
10. Test real authenticated media access and all 25 original PNG references; validate Android/UI later in Part 14.

## Deployment notes

The migration modifies evidence signatures in place **only when the old stored signature matches recomputed evidence exactly**. Its `down()` removes newly added indexes/FKs but cannot safely reconstruct older global lineage; use your pre-deployment backup for database rollback. MySQL ALTER TABLE can commit DDL independently; ensure a tested backup and maintenance/rollback plan. Ensure the hourly/daily queue and server `schedule:run` are configured. Do not report passing Laravel integration tests unless they were actually executed.
