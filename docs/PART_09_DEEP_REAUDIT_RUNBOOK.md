# Part 09 deep re-audit — developer setup, migration, runtime gates

1. Extract this cumulative ZIP to a NEW working directory, keeping Parts 01–08 and `assets/reference-screens` unchanged.
2. Run portable regression checks:
   ```bash
   bash scripts/verify_part9.sh
   ```
   This scans PHP syntax, tests result E/Blank handling, exercises Part 09 portable assertions, Python regression checks and Playwright mocked-API UI viewports.
3. Staging Laravel 12 + PHP 8.2+ + MySQL 8.4:
   ```bash
   cd backend
   composer install --no-interaction --prefer-dist
   php artisan migrate --force
   php artisan db:seed --class=RolePermissionSeeder --force
   php artisan db:seed --class=WeaknessEngineSeeder --force
   php artisan test --configuration phpunit.mysql.xml --filter WeaknessPart09Test
   php artisan test --configuration phpunit.mysql.xml
   ```
   **Use an isolated test database. Do not run these commands against production without a migration and backup review.**
4. For queue/scheduler smoke-test with real Redis or the configured production queue:
   ```bash
   php artisan queue:work --queue=learning,default --tries=20
   php artisan schedule:work
   php artisan weakness:recompute <student_id> <exam_id>
   ```
5. End-to-end scenarios still required before release:
   - Haryana Police and CET Group D independent test/result/weakness profiles, including distinct difficulties.
   - 201+ released results: only newest 200 eligible are used, `sample_truncated=true`.
   - Many unreleased live results before released historical results: hidden results MUST NOT evict eligible samples (within the bounded 2000 scan).
   - Correct-key correction running concurrently: analysis returns hold; reconciliation replays and triggers a new source fingerprint.
   - Duplicate queued recomputes: only one current immutable run and no cross-exam publishing.
   - Recompute twice in the same UTC day with unchanged inputs returns identical report checksum; UTC rollover produces a refresh.
   - Direct DB tampering of the stored report is blocked on student read.
   - Correct vs wrong vs explicit E skip vs blank vs not visited under actual exam-specific frozen policies.
   - MySQL composite FKs, attempts/results deletion safety, permission and route validation.
6. Part 10 must validate its own approved question pool, exam-scoped concept mappings, difficulty, unseen-question freshness and syllabus versions; Part 09 recommendations are **not** question selection authorizations.

## Migration and operational notes

No existing migration was modified by this re-audit. Domain estimator schema increments to `2`; the source fingerprint includes schema + rules + published syllabus + daily anchor, so formerly generated reports become stale and require queued recomputation. Historical runs remain untouched. Workloads beyond 200 released results use a bounded snapshot; implement incremental aggregation in a later scale milestone and calibrate heuristic mastery/confidence on real student outcomes before any high-stakes claim.
