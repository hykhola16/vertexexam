# Part 10 — Revised source runtime re-test runbook

1. Deploy to a **disposable MySQL 8.4 test database**, not directly to production.
2. `cd backend && composer install --no-interaction --prefer-dist` (PHP 8.3+; PHP extensions, MySQL server required).
3. Set `.env` test credentials, `APP_KEY`, `APP_ENV=testing`; run `php artisan migrate --env=testing --force`.
4. Run `php artisan db:seed --class=RolePermissionSeeder --env=testing` and the Part 09 and Part 10 rule seeders as needed.
5. Run `php artisan test --configuration phpunit.mysql.xml --filter PracticePart10Test` and **the complete** feature test suite.
6. Verify concurrent Start (same student/exam), repeated Save with same UUID across Submit, and parallel deadline + Submit (one receipt/one export). Use at least 2 real concurrent clients.
7. Create two published exams with distinct subject/concept mappings and question patterns (4-answer, 4+E explicit skip, 5-answer E actual). Check all 5 practice modes, repeat cooldown, exposure by first view, no cross-exam mixing, and strict weak-vs-coverage separation.
8. Alter a frozen `practice_session_questions.concept_id` in a test DB and confirm blocked `PRACTICE_FROZEN_PAPER_TAMPERED` from new V2 sessions. Confirm historical V1 session behavior separately; do not auto-upgrade old hashes without trusted original metadata.
9. Disable cron temporarily, expire a session, and request result/review. Confirm server finalization and at-most-one immutable receipt and export.
10. Run `php artisan schedule:run`, exercise media permissions, and check large-pool queries, indices, database deadlocks, and rate limits under concurrent traffic.
11. `bash scripts/verify_part10.sh`; `python tests/browser/practice_part10_browser.py`; confirm desktop/phone browser and verified 25 reference assets.
12. Only after all runtime gates pass, stage signed Android Compose code in the roadmap's Part 14 and repeat device testing. Part 10 does not contain finished native Compose Practice screen.

**Legacy note:** V1 paper hashes do not authenticate the subject/concept/difficulty metadata. Existing old exposure rows included assembled-but-unopened questions. Preserve historical evidence and reconcile with independently trusted records; do not delete/migrate it automatically.
