# Part 09 — Weakness Detection V2 (implementation architecture)

## Source and trust model

* Only `test_results.current_revision_id` and immutable `test_result_items` for the authenticated learner, selected `exam_id`, and the exam's **currently published `syllabus_version_id`** are ingested. Results must be released to the learner. Any paper-wide correction still processing blocks an analysis of that syllabus; an unreconciled current revision blocks it too.
* `ResultEngine::verifyResult` checks every included result's frozen response receipt, paper, marking and calculated-item integrity **before publication**. Read-path freshness rechecks source revision IDs and signatures without the expensive full verification; the published report itself has an immutable SHA-256 payload.
* Syllabus names, concepts and prerequisite edges are read from the **published, hash-checked JSON snapshot**—never from subsequently edited authoring taxonomy.
* `student_exam_weakness_profiles` is uniquely scoped to `(user_id,exam_id,syllabus_version_id)`; `current_run_id` has a composite foreign key to an identically scoped `weakness_analysis_runs` row. Historical immutable runs are retained.
* The current run is updated only after all evidence, concept scores, report JSON and report checksum have committed atomically.

## Statistical approach — transparent heuristic, NOT trained ML

* Group evidence per exam-specific micro concept. *Correct* and *wrong* provide learning evidence; explicit E skip, visited blank and not visited are tracked as behavior but **do not automatically indicate misunderstanding**.
* Deduplicate by frozen `question_sha256` **per concept**; only the newest valid answered occurrence counts as an independent question. Repetition is counted separately and does not inflate sample size/confidence.
* Minimum 6 distinct questions across 2 tests (default) is required for a severity diagnosis. Otherwise severity is `unknown` and recommendation is `assessment`.
* Bayesian-smoothed descriptive mastery estimate: `(2 + weighted_correct)/(4 + weighted_correct + weighted_wrong)`, expressed as basis points. Weight depends on published question difficulty and elapsed age with a 90-day half-life. These estimates are **not probability-calibrated mastery** and must not be represented as a scientifically validated psychometric measure.
* Confidence score = `N/(N+12) × min(1, distinct_tests/2)`, basis points. It is a **heuristic strength-of-evidence indicator**, not the probability a diagnosis is true.
* Default severity thresholds: critical below 35%, high below 55%, moderate below 75%, strong at or above 75%, **only with sufficient evidence**. Thresholds and minimums are immutable after publishing the corresponding versioned ruleset.
* Snapshot `prerequisites` only suggest *candidate* underlying gaps. They are not proof of causation. Circular and cross-syllabus prerequisites reject analysis.
* Concept coverage is the percentage with at least one independent answered item; assessed coverage requires minimum evidence. `unmapped_result_items` are counted as data-quality exclusions, not imputed.
* If active question-time evidence is not verified by the attempt engine, all timing inferences are explicitly `unavailable`. No invented speed/guessing judgement.
* Each job processes at most **200 newest released, eligible results** from a bounded scan of up to **2,000** candidate results; `sample_truncated` is prominently reported. An empty result set produces `unknown` profiles rather than fabricated deficiencies.

## Snapshot lifecycle

1. Part 08 finalises a result revision and schedules `RecomputeStudentWeakness` after DB commit.
2. The worker checks the active published ruleset and selected exam's current published syllabus.
3. Correction reconciliation and release policy gates are applied. Each eligible result is verified.
4. The pure estimator computes a complete, deterministic report and per-concept priority.
5. Source fingerprint includes student, exam, syllabus hash and ID, rules hash and ID, deterministic UTC day-end anchor, estimator schema, sample bounds, truncation flag and included current result revision checksums. Published report JSON and SHA-256 are stored atomically. This ensures a changed result, ruleset or UTC day is stale on read.
6. Student GET endpoints return HTTP 202 `refresh_required` and queue work if the report is stale. They **never return stale scores** as current. Paper-correction pending returns HTTP 423.
7. The Part 09 manual CLI and 5-minute recovery scan recover from queue loss; distinct jobs are debounced. Workers must process the `learning` queue.

## Part 10 integration contract

`GET /api/v1/exams/{exam_slug}/weakness/practice-input` returns a versioned, source-hashed recommendation input containing `weakness_run_id`, `exam_id`, `syllabus_version_id`, concept priorities, severity, evidence strength, prerequisite candidates and a **suggested 20-question** budget (13 targeted, 7 coverage/revision). Part 10 **must separately validate approved exam-specific question pools, unseen-question freshness and difficulty/recency rules**. Part 09 never supplies question answer keys and never auto-shares Haryana Police questions with CET Group D.

## Runtime setup (Laravel 12 / PHP 8.2+ / MySQL 8)

```bash
cd backend
composer install
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan db:seed --class=WeaknessEngineSeeder --force
php artisan queue:work --queue=learning,default --tries=3
php artisan schedule:work
php artisan weakness:recompute <student_id> <exam_id>
php artisan test --configuration phpunit.mysql.xml --filter WeaknessPart09Test
php artisan test --configuration phpunit.mysql.xml
```

Use a dedicated staging DB for migration and tests; don't run migrations on production unreviewed. CI workflow `.github/workflows/backend-part09.yml` provisions MySQL 8.4.

## Limitations and outstanding gates

* This deliverable has **source + portable/backend-contract/browser verification**, but **live MySQL migrations, Laravel vendor-dependent PHPUnit and high-concurrency queued recompute were not executed** in the artifact environment. They are required before a production rollout.
* The default evidence cap is 200 eligible released results scanned from up to 2,000 candidates, not unlimited lifetime analysis; data-quality metadata tells the caller when truncation happened. For 1M+ users, implement per-student incremental aggregation, partitioning and worker capacity planning based on measured loads.
* Algorithm quality has not been statistically calibrated on real exam outcomes; thresholds are deliberately explainable heuristics, suitable for beta validation, not factual clinical or aptitude assessment.
* Complete native Kotlin screen parity for reference PNG Screens 15–16 and actual adaptive practice are deliberately in Parts 14 and 10 respectively. Part 09 includes authenticated, responsive web admin and student API contracts.
* New/changed rules require publishing a new engine version and recomputing the affected students; immutable historical runs remain as evidence.
