# Vertex Exam — Part 15 Source Closeout / Staging Acceptance Runbook

**Delivery type:** cumulative Parts 01–15 **source** patch based on `Vertex_Exam_Parts_01_to_15_CENTRAL_IMPORT_REVISED_SOURCE.zip` (7 Nov 2026). **Not** a live production deployment, a signed Android app, a payment-provider certification, or verified semantic migration of production data. Part 16 remains GSM; Part 17 is final release QA.

## Changed behavior in this closeout

1. `CentralQuestionRegistry` is now the canonical content-identity authority, shared by `QuestionManager::create` (manual UI and the original 500-row importer), `QuestionManager::revise`, explicit sharing and `CentralQuestionImportService::processRow`. Under an active DB transaction it locks a unique global SHA-256 ledger row; same content can share **one** `questions` ID across exams, with independent exam-specific **draft** assignments and review. Duplicate identities already attached to different `questions` are blocked for manual reconciliation; contradictory keys/explanations are not merged. The original `QuestionExamAssignment` unique `(question_id, exam_id)` remains enforced.
2. Content revisions are immutable; a revised question cannot claim an identity already owned by another question. Previously approved shared-exam mappings remain pinned to older revisions.
3. `questions:identity-backfill` scans legacy revisions, reports duplicate canonical IDs, bad stored hashes and historical answer/explanation variants. `--commit` fills **missing identity hashes only** and reserves unambiguous ledger IDs; it does not auto-merge/delete historical questions. Any NULL legacy identity **blocks new canonical creation until backfilled**. This is deliberately fail-closed.
4. Central staging uses a per-row DB savepoint when resolving the taxonomy; a failed row does not leave partially created parent/child nodes. Generated-code collisions now require review rather than silently aliasing two distinct taxonomy names.
5. Corrected row-edit duplicate detection against other ready rows. Staged 500–5,000-row processing now saves question changes and row outcome in **the same row transaction** with `lockForUpdate`; repeat workers skip already processed rows. Large queued batches may be explicitly re-submitted to recover a lost dispatch; there is no automatic silent replay of failed batches.
6. Each XLSX/CSV row may set `target_exam_codes` or `exclude_exam_codes` with comma-separated exam slugs (also accepts `share_with_exam_codes`, numeric IDs). Targets must already be in the batch admin selection; unknown exam codes are invalid, not silently shared. The source exam is not forced into a row-specific selection. This supports blocked subjects/questions for Police while retaining eligible Group D sharing.
7. XLSX embedded drawings are **rejected explicitly** rather than silently lost; question-media XLSX support still requires an authorized media-asset upload workflow. Existing `*_media_asset_id` columns are supported.
8. Added `scripts/legacy_question_review_export.py` to prepare a restricted-permission CSV from old **plaintext** JSONL snapshot records (not from the encrypted billing archive). It deliberately marks rows `NEEDS_EDITOR_REVIEW`, leaves micro concept unmapped and must not be treated as approved/import-ready. Legacy taxonomy hierarchy entities are now accepted for encrypted archival too.

## Staging order — do NOT run unreviewed against production

1. Back up old database, new database and private media outside the web root. Use a disposable staging MySQL instance and restore a sanitized copy. Stop question-writing jobs during reconciliation. Do not upload database dumps to public web directories.
2. `cd backend && composer install --no-interaction && php artisan migrate --force` — verify the base Part 01–15 migrations and the `central_question_identities` primary-key ledger exist. This ZIP does not bundle `vendor/`.
3. **Identity dry-run:** `php artisan questions:identity-backfill --report=/safe/private/identity-dry-run.json`. Review all exceptions. The output path must be new; never overwrite the original report.
4. After reviewing counts/conflicts and DB backup: `php artisan questions:identity-backfill --commit --report=/safe/private/identity-committed.json`. If any cross-canonical conflict remains, STOP. This command does not repair contradictory records.
5. Publish **officially verified** marking-pattern versions for HSSC/Haryana Police and publish weighted approved syllabus versions. New taxonomy nodes are draft/weight 0 until reviewed, and content assignments are draft until independently approved.
6. Start durable workers, e.g. `php artisan queue:work --queue=billing,default,learning --tries=3 --timeout=1200` with supervisor-managed retries, worker restart/dead-letter monitoring and queue visibility timeout **greater than** job runtime. Use independent high-capacity MySQL/Redis configuration appropriate to staging.
7. Create synthetic 500-row Group D XLSX; stage/edit/commit/approve. Upload exact content for Haryana Police: verify no second canonical question, new Police **draft** assignments only. Reupload for Police: verify idempotent skip. Try (a) changed correct answer, (b) changed explanation, (c) repeated taxonomy names, (d) different concept mapping: all must require review where appropriate.
8. Stage 501–5,000 corrected synthetic rows with `partial_import=true` and run **two** queue workers concurrently in MySQL; verify one canonical ID per identity, one outcome per row, retries resume correctly, row count and source lineage are accurate.
9. Confirm policy E-as-skip vs E-as-answer, incorrect/blank/explicit-skip scoring at 3 decimals, separate subject/weakness/coverage practice, Free 10/day (admin editable) and Premium gating via real backend. Do not infer live validity from offline domain checks.
10. Independently verify Android Gradle/Compose build on an SDK-equipped machine, all reference screens on devices, Google Play license-testing purchases/RTDN, Cashfree sandbox callbacks/refunds, historical purchases and live account reconciliation before a real release.

### Reviewed legacy question workflow

If exporting old DB rows, include JSONL records with `entity`, `id`, `data` for `taxonomy_questions`, `question_options`, plus `taxonomy_exams`, `taxonomy_subjects`, `taxonomy_master_topics`, `taxonomy_category_topics` (and/or `questions`, `exams`, `subjects`, `topics`). For example:

```bash
python scripts/legacy_question_review_export.py /safe/private/legacy-export.jsonl /safe/private/questions-to-review.csv
```

This is a **review queue**, not automatic migration. Teacher/editor must correct errors, explanations, official sources, all taxonomy levels, E/skip semantics and exam eligibility. Do not upload directly until review is complete. The old `billing:legacy-import` command only archives and maps supported records; archived old attempts/results are **not** reconstructed automatically into new attempt/result tables.

## Verifications performed in the build environment

- `python -m pytest -q --import-mode=importlib tests/test_*.py`: **225 passed, 85 subtests passed** (portable source contracts and one synthetic converter end-to-end; **not** MySQL/Laravel runtime tests).
- PHP `php -l`: **323/323 syntax files passed**.
- Node `node --check`: **36/36 JavaScript files passed**.
- Standalone `tests/portable_part15_row_targets.php` (8 execution checks), `tests/portable_central_import_rules.php` and Part 05 PHP contracts passed.
- `web/assets/{exam-admin,question-bank}.js` and their `backend/public/assets` copies byte-identical.

## Still open — production sign-off blockers

- No Composer `vendor/`, actual configured MySQL server, provider accounts, secret keys, or Android SDK/Gradle in this environment: **no real migrations, concurrent SQL workers, API E2E, Google Play or Cashfree transactions or signed AAB builds were executed**.
- No real 53,174-question production data, attempt/result history or payment ledger were supplied: **actual migration not performed**, only source tooling and a safe review-first export pathway.
- Embedded XLSX drawings not auto-extracted or uploaded; instead rejected rather than lost.
- Optional per-mock marking override is not implemented; exam/version-specific policy remains authoritative.
- Billing onboarding and refund/RTDN reconciliations, security/accessibility, pixel-level Native UI parity, load testing and production cutover must be completed in staging/Part 17.

**Verdict:** source changes and portable checks pass. **Staging release gate OPEN; production-ready claim prohibited until the above evidence is obtained.**
