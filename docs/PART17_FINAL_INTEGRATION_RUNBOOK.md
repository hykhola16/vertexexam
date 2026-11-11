# Vertex Exam — Part 17 Integrated Source & Release Runbook

**Status:** Integrated source release candidate; **production GO is NOT granted**. Never enable payments or issue a production-ready certificate from the ZIP alone.

## 1. Source baseline / important branch collision

Two independently updated Part 16 archives existed:

- `Vertex_Exam_Parts_01_to_16_HARYANA_LGD_DIRECTORY_UPDATED.zip`: 23 districts, 143 Development Blocks, 7,090 LGD villages, 7,594 GP associations, 6,124 safe import rows, 966 review records; special importer, migration and admin review.
- `Vertex_Exam_Parts_01_to_16_LEGAL_RELEASE_GATED_UPDATED.zip`: unified public footer, Privacy, Terms, Refunds, Cancellation, Delivery, Data Rights, Grievance, consent audit and legal publishing gate.

The legal ZIP **did not include** the LGD datasets or reference migration. This Part 17 integrates both branches and retains the latest consent-aware GSM public APIs. After merging, dedicated automated tests check that both sets coexist in the same archive.

## 2. Improvements in this Part 17

- Merge data, safe importer, full LGD registry, reference tables, Admin LGD Review endpoint/UI into the legal-source baseline.
- Annual village sponsorship now considers a verified funded **unexpired or future scheduled** period, and distinguishes expired periods from additional voluntary donations. A paid unreconciled contribution blocks accidental duplicate annual charge.
- GSM coverage reconciliation no longer extends a paid annual membership using stale payments from the prior year; new annual payment after expiry is required for renewed coverage. Campaign mode remains independently controlled by Admin.
- Partial GSM provider refund is routed to explicit reconciliation instead of silently cancelling the entire village coverage. Full refunds revoke their funding, subject to alternative verified annual funding. Previously opened annual checkouts refuse new charge after a different supporter sponsors the group; a simultaneous second paid annual transaction is flagged for financial reconciliation without duplicating Premium.
- Student address validation and sponsored eligibility require an active District/Block, active group **and at least one active mapped village**; archived/empty groups cannot grant Premium.
- Campaign activation only applies to paid **pending_campaign** coverage, not expired historical annual payments; a past scheduled start is clamped to activation time. Web GSM dependent dropdowns and group status now ignore stale AJAX responses when District/Block/Village changes rapidly.
- Guard optional `mbstring` use to avoid an uncontrolled PHP fatal in SettingsRegistry and Hindi fallback slugs on an incomplete PHP environment.
- Introduce portable release preflight and fail-closed production evidence gate, API route-method audit, Web ↔ Laravel public static asset parity checks, public footer/link checks, GitHub source-integrity CI and responsive mocked browser tests.

## 3. Official Haryana LGD import — staging only first

The same source archive contains `backend/database/seed-data/gsm/lgd_haryana_2026_11_08/` and the source LGD export. Never treat the 966 quarantined cases as automatically eligible.

```bash
cd backend
composer install --no-dev --prefer-dist --optimize-autoloader
# Configure your secure .env; production DB credentials MUST NOT go into the ZIP.
php artisan migrate --force
php artisan db:seed --class=GsmDistrictSeeder --force
DIR=database/seed-data/gsm/lgd_haryana_2026_11_08
php artisan gsm:import-lgd-reference "$DIR/haryana_all_villages_registry.csv" "$DIR/haryana_village_panchayat_links.csv"
php artisan gsm:import-directory "$DIR/haryana_verified_directory_import.csv"
# STOP and inspect staging DB, conflicts, backups before committing:
php artisan gsm:import-lgd-reference "$DIR/haryana_all_villages_registry.csv" "$DIR/haryana_village_panchayat_links.csv" --commit
php artisan gsm:import-directory "$DIR/haryana_verified_directory_import.csv" --commit
```

Expected dry-run: 7,090 village reference rows, 7,594 Panchayat links, 6,124 distinct safely-mapped villages and 966 quarantine records. **Source validation is not an actual MySQL import.** Use real MySQL staging to check uniqueness, foreign keys, idempotency, parent selection, retry, rollback and conflict handling before any live activation. An unresolved village must not get an invented block or Panchayat code.

## 4. Student and Admin verification

- Web user signup/OTP, registration, address modal on first login and repeat login, Haryana village/urban/other flows, change request, Admin approval, verified residency checks and entitlement calculations.
- Android native API and navigation, session lifecycle, offline recovery, activity restart, font scaling and Compose build on 320/360/390dp + tablet.
- Exams & Syllabus hierarchy, mock/practice/weakness/recovery/result review, Option E (skip versus real answer), three-decimal score, no answer leak before release, Bilingual text and media.
- Admin and role permissions, audit logs, question bank import, uniqueness under concurrent workers and correct per-exam exclusions.

## 5. Website Cashfree & Android Google Play

- **Website:** Cashfree sandbox, order create, payment requery, amount/currency match, signed webhook, duplication, retries, full/partial refund and GSM supporter reporting.
- **Android:** Google Play only. License tester, price display, restore, renew, cancel, refund, RTDN and entitlement sync.
- Server-origin verification is required; a client success message or mock test is not payment proof. Protect provider secrets and signing keys in environment-backed secrets, never in this archive.

## 6. Legal and consumer-rights publication

Keep policies in `noindex`/not approved state until verified legal entity, registered address, real support/grievance officer, GST/invoice facts, approved retention/erasure schedules, product delivery details and legal sign-off are supplied. The policy publisher fails closed; a source archive is NOT legal approval.

## 7. Automated checks

```bash
cd <extracted-project>
python3 -m unittest discover -s tests -p 'test_*.py' -q
find backend -type f -name '*.php' -print0 | xargs -0 -n1 php -l
find web -type f -name '*.js' -print0 | xargs -0 -n1 node --check
python3 scripts/part17_release_preflight.py --mode source --json reports/PART17_SOURCE_PREFLIGHT.json
python3 scripts/part17_release_preflight.py --mode production --json reports/PART17_PRODUCTION_GATE.json
# Production mode exits nonzero if any required external evidence is missing.
python3 tests/browser/part17_gsm_registration_browser.py  # Chromium + Playwright
```

Kotlin portable SessionWirePolicy can be compiled with `kotlinc` plus JDK, but this is NOT Android Gradle/Compose compilation. Backend `/vendor` and Android Gradle wrapper were not shipped; run trusted dependency installation and real builds on an approved staging/CI machine.

## 8. Required manual GO / NO-GO sign-off

Before live purchases, student data or app-store deployment require: (1) no unresolved P0/P1 code/security problems, (2) MySQL migration + LGD imports, (3) external auth & provider transactions, (4) Android signed build/device/E2E, (5) correctness of 53,174 historical records if migrating them, (6) legal entity/grievance data approval, (7) backups, recovery, queue monitoring and rollback drill. Store evidence paths in a separate reviewed manifest; do not put secrets inside it.

**Decision for this source-only session: NO-GO for production.** Source is a working release candidate and this is an honest integration handoff, not evidence of live service operation.
