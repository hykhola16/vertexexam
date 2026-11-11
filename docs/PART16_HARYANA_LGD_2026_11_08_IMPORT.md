# Vertex Exam — Haryana LGD directory snapshot, 8 Nov 2026

## Data provenance

Original user-supplied official LGD ZIP: `downloadDir2026_11_08_14_22_45_955.zip`.
It contains the five official spreadsheet XML `.xls` reports for all districts, all development blocks, all villages, village-to-gram-panchayat mappings, and development-block-to-village mappings. The report-by-report SHA-256 values are in `backend/database/seed-data/gsm/lgd_haryana_2026_11_08/manifest.json`.

### Counts and eligibility safeguards

| Source / derived set | Records |
| --- | ---: |
| District LGD codes | 23 |
| Development Block LGD codes | 143 |
| Unique Village LGD codes | 7,090 |
| Village→Development Block links in export | 6,609 |
| Village→Panchayat mapping rows | 7,594 |
| Distinct nonblank Gram Panchayat codes | 6,230 |
| Villages with uniquely verified block, district, and coded panchayat | **6,124** |
| Distinct (Block, Panchayat) groups represented by verified villages | **5,405** |
| Village records quarantined for manual review | **966** |

**Review-reason counts overlap:** Missing development block: 481; multiple Panchayat links: 394; empty Panchayat code: 557; District mismatch: 1 (Sarsana / LGD village 60918: Hansi vs Hisar block). These flags total more than 966 because one village may have multiple issues. Some villages are linked to multiple Panchayats; forcing them into one group can cause incorrect Premium sponsorship.

LGD place names include census suffixes, e.g. `Alauddin Majra (301)`; the importer preserves full names in canonical Village records and, where unambiguous, hides numeric suffixes only in the joined registration display (`Village A / Village B`). Do not infer a Block from a Tehsil/Sub-district or from a Panchayat name.

## Data files included

All files are UTF-8 CSVs in `backend/database/seed-data/gsm/lgd_haryana_2026_11_08/`.

- `haryana_verified_directory_import.csv` — **only 6,124 safe villages** for registration. Stable LGD code is the identity; GP names are retained in `panchayat_official_name`, and joined village display is generated. Do not append review records to this file.
- `haryana_all_villages_registry.csv` — all **7,090 villages** with review status, including unassigned/multiple mappings; a **reference registry, not registration eligibility**.
- `haryana_needs_admin_review.csv` — 966 unresolved cases, never autoactivated.
- `haryana_village_panchayat_links.csv` — all 7,594 official relations, including many-to-many and missing Panchayat codes.
- `haryana_village_block_links.csv` — all 6,609 covered villages.
- `haryana_districts.csv`, `haryana_blocks.csv` — source code dictionaries.
- `manifest.json` — original SHA-256 provenance and row totals.

## Staging deployment / import commands

**The source ZIP bundles the datasets but does not automatically modify a live database.** Take a backup and validate in staging first. The new migration creates reference tables and adds stable Panchayat official-name/custom-display fields; the migration must precede the commands.

```bash
cd backend
php artisan migrate --force
php artisan db:seed --class=GsmDistrictSeeder --force
DIR=database/seed-data/gsm/lgd_haryana_2026_11_08
php artisan gsm:import-lgd-reference "$DIR/haryana_all_villages_registry.csv" "$DIR/haryana_village_panchayat_links.csv"
php artisan gsm:import-directory "$DIR/haryana_verified_directory_import.csv"
# After validating dry-run totals, reviewing any existing overlapping Admin edits,
# and taking a staging backup:
php artisan gsm:import-lgd-reference "$DIR/haryana_all_villages_registry.csv" "$DIR/haryana_village_panchayat_links.csv" --commit
php artisan gsm:import-directory "$DIR/haryana_verified_directory_import.csv" --commit
```

Expected dry-run: reference 7,090 villages + 7,594 mappings, 6,124 eligible for separate import and 966 review; verified directory 6,124 valid / 0 rejected. Code-first lookup in verified importer supports distinct LGD villages with identical names in a block. Existing Admin-created groups are not silently merged on fuzzy name matching. If DB encounters an existing code/group conflict, **stop, audit, correct and rerun** (prior committed rows are idempotent). No automatic live payments or Premium activation is performed by these commands.

## Admin review and authorization

- Admin panel → **GSM → LGD Review** lists reference records requiring attention. Authorized endpoint: `GET /api/v1/admin/gsm/lgd-review` (permission `gsm.manage`).
- Review based on official updated LGD data or signed local-government verification, retaining prior codes and an audit note. Never default a multiple-Panchayat village to a random Panchayat.
- For 481 without Block mapping: obtain official Development Block-to-Village mapping, then independently validate. Do not use `Sub-District` as `Block`.
- For 557 rows without Panchayat code: obtain verified governing Panchayat code or hold out of automatic coverage.
- For 394 multi-Panchayat cases: determine which coverage applies according to actual mapped habitations; the existing student group-ID data model does not encode village fragments. Add a suitable eligibility model if sub-village coverage is necessary, rather than silently picking one.
- For district mismatch: reconcile Hansi/Hisar in latest LGD export.

## Deployment / verification status

Portable CSV validation and PHP dry-run are executed locally on this package. Real MySQL transactions and migration, Cashfree sandbox purchases, Google Play/Android compile/device testing, legacy data and student residency verification **are not performed** by a source-data import. Gate GSM live paid registration on a verified DB, real provider E2E, controlled approval workflow, and a reviewed fee/tax policy.
