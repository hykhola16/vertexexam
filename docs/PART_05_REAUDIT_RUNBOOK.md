# Vertex Exam Part 05 — audited source build and retest

**Baseline:** Parts 01–05 cumulative package. This is source code; **NOT** a production-ready release.

## What the revised package protects

- All exam/question assignments are explicitly exam-scoped; question sharing creates a new draft in the target exam and requires review.
- New drafts pin the current syllabus and marking-pattern IDs. An import batch likewise pins both versions. If those versions change before submit/review/commit, the workflow must be revalidated/restaged.
- Immutable question revisions, options, attached media, review events, and published marking-policy content are guarded against normal Eloquent edits. Direct SQL, bulk builder updates and privileged DB access need separate operational controls.
- Question identity hashes recognize *exactly equivalent stem + answer options* even when explanations or answer-key metadata differ; this is **not** semantic fuzzy matching.
- The fifth E option can be a genuine answer or a distinct explicit skip according to the exam's versioned pattern. Blank remains a different response state.
- Students may submit an exam-scoped question report (authenticated API) without receiving answer keys; administrators can review and resolve reports.
- Admin editor includes private-media uploads, report queue, server-filtered review queue, pagination, and validated import preview.

## Installation and verification on a suitable local machine

1. Unzip into a fresh folder. Back up any existing deployment database and storage separately; **never point test scripts at production**.
2. Check PHP 8.2+, Composer 2, required extensions (`pdo_mysql` or `pdo_sqlite`, `mbstring`, `xml`, `zip`, `gd`, `fileinfo`, etc.), and MySQL 8 / compatible test DB.
3. From `backend/`: `composer install --no-interaction`, copy `.env.example` to `.env` and configure a **test database**, then `php artisan key:generate`.
4. `php artisan migrate --env=testing` (with correctly configured testing env), and `php artisan db:seed --class=RolePermissionSeeder --env=testing`.
5. `php artisan test --configuration phpunit.xml` and `php artisan test --configuration phpunit.mysql.xml` (correct MySQL test config required).
6. From root: `python3 scripts/verify_part5.py && python3 scripts/audit_part05_revised.py && python3 -m unittest discover -s tests -v`.
7. `php backend/tests/contract_questionbank.php && php backend/tests/contract_questionbank_hardening.php && node --check web/assets/question-bank.js`.
8. Test CSV, JSON and XLSX import with valid, invalid, mixed-language, image and duplicate samples. Verify atomic rollback on commit failure; ensure stale staged patterns cannot be committed.
9. Run two concurrent admin sessions: edit the exam syllabus or mark pattern between stage/submit and commit/approve; expect a safe validation conflict.
10. Verify 320 / 390 / 768 / 1440 CSS px, plus browser zoom 100–400%, screen readers, keyboard focus, real images, HTTPS and real admin sign-in. A fixture-based headless browser test does **not** prove real backend functionality.

## Existing data / migration caveats

- New migrations `000012` and `000013` add pinned context IDs and composite foreign keys. **These migrations have not been executed here** against a real database. Test on a cloned database and validate MySQL FK behavior before deployment.
- Pre-existing staged batches from before the patch have no pinned version IDs. They must be re-staged; old draft question mappings must be revalidated under the current syllabus/pattern.
- Old question revision `identity_sha256` values are null. New revisions always generate the fingerprint; old exact duplicates remain protected by the old full-body hash. Consider a controlled backfill before importing large legacy banks.
- DB backups, student data migration and historical/mock-result pinning are separate release gates. Native Compose screens 10 and 17 remain Part 14.

## Production blockers (not claimed verified)

- Composer/Laravel app boot; complete MySQL/SQLite migrations; PHPUnit Feature suite.
- Real permission authorization, transactions and concurrent locking on a running database.
- Real PhpSpreadsheet XLSX parsing and private media upload/serving.
- Native Android Gradle build and UI pixel-fidelity of 25 reference PNGs.

Documentation: `reports/PART_05_REAUDIT_FINDINGS.md`, `reports/PART_05_FILE_AUDIT_REVISED.csv`, `reports/PART_05_LINE_SCAN_REVISED.csv`.
