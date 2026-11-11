# Vertex Exam — Part 16 / GSM Website and Student Address

## Delivery classification
**Part 16 SOURCE implementation, not production certification.** Parts 01–15 are retained. GSM landing & contribution registration are WEB-ONLY at `/gsm` and `/gsm/register`. Android contains only a Student Address completion gate; no GSM checkout/registration.

## Implemented
- Reference-guided Haryana hero, exam category strip, three challenges, solutions, Gram Shiksha Gaurav digital recognition, four steps, FAQ and contacts; responsive Desktop / Mobile HTML/CSS.
- Public supporter registration with **unlimited supporters** per verified combined Village group; same underlying Gram Panchayat LGD code shares one coverage group, village records remain independent. Server-side validated District → Block → Village selection.
- Cashfree via **existing `CashfreeGateway`**, deterministic provider order ID, customer-bound access secret hash, requery of order/payment/refund, authenticated signature webhook handled by existing billing event worker; no browser-only confirmation.
- Administrative sections: District, Block, Village Group, Village create/edit/archive, CSV import dry-run/commit, contact/paid supporter ledger, configurable fee and activation, campaign selection, student address changes, initial residency verification, paid coverage.
- Digital SVG certificate and banner after verified payment, with contributor's name and selected village group. These are **digital-only** files, not physical printed copies. SVG download is not a PDF conversion.
- Student initial Address mandatory on WEB and NATIVE: default Haryana Village; Haryana Urban City/Town/Sector; Other State + District. Backend `address.complete` gate on learning APIs; repeated login routes to address screen until completed.
- Subsequent address change only through Admin approval. Sponsor entitlement based on verified Haryana Village address + paid active coverage + group eligibility; retains existing personally purchased Google Play or Cashfree premium entitlement.
- Part 16 has a `gsm:import-directory` safe importer for official LGD-mapped District/Block/Panchayat/Village CSV and permissions `gsm.manage`.

## Critical incomplete deployment inputs
1. **Full verified Haryana Block/Village/Gram Panchayat mapping is NOT bundled.** The ZIP seeds 23 Haryana district names only. Because Block is not always Tehsil/Subdistrict and a Panchayat can include multiple villages, do not fabricate mapping. Import verified LGD data, inspect discrepancies, and approve group naming before opening paid public registration.
2. **No Laravel + MySQL migration / API E2E** was run in this portable environment: Laravel vendor and real staging MySQL were not provided. Production migration, FK checks, charge/rollback testing and concurrency under live DB remain mandatory.
3. **No real Cashfree Sandbox transactions** or webhook signature/retry/refund drills were run. Configure authorized merchant credentials and test complete lifecycle in staging.
4. **No Android SDK/Gradle build** or real device QA here. Native Compose address gate requires a real build, login/profile/OTP test and device UI parity check.
5. GST/tax calculation, exact annual service fee, cancellation/renewal policy and personal-data verification procedure must be approved by operator before payments are activated. Seeder default ₹1,000 is a placeholder, NOT a confirmed fee. Public source also has no production SMS verification of GSM *supporter* phone ownership; student auth has its own OTP flow.
6. Developer generated DOM/CSS screenshots are *offline HTML previews*, not evidence of live website or provider E2E.

## Directory import
Obtain actual official records from https://lgdirectory.gov.in/ (LGD code based). Format per `docs/templates/gsm_haryana_lgd_import_template.csv`:
`district_name,district_lgd_code,block_name,block_lgd_code,village_name,village_lgd_code,panchayat_display_name,panchayat_lgd_code`.
All four code columns are optional by schema but **strongly advised for safe multi-village mapping**. If same Panchayat LGD code exists, importer combines actual village names (for example `Village A / Village B`) unless a verified explicit preferred display name was supplied. Do not treat a Tehsil as Block. Dry-run validates rows, full commit may fail on conflict and preserve already committed rows; review audit and rerun corrected input. Do not use fake place names in production.

```bash
cd backend
composer install --no-dev --prefer-dist --optimize-autoloader
php artisan migrate --force
php artisan db:seed --class=GsmDistrictSeeder --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan gsm:import-directory /secure/verified-haryana.csv
php artisan gsm:import-directory /secure/verified-haryana.csv --commit
# queue supervisor: php artisan queue:work --queue=billing,default --tries=5
```

## Production rollout checklist
- Production `.env`: `BILLING_WEB_ORIGIN=https://vertexexam.in`, `CASHFREE_ENV=production`, `CASHFREE_APP_ID`, `CASHFREE_SECRET_KEY`, webhook verification secret. Set *sandbox* during staging. Never place gateway secret in JavaScript, client ZIP or Git.
- Serve Laravel `backend/public` on actual host, ensure `/gsm`, `/gsm/register` and `/api/v1/gsm/*` resolve from same origin; enable HTTPS, rate limits and CSP tuned for Cashfree SDK.
- Review admin permissions and import verified District/Block/Village mapping. **Block registration until mapping is verified**.
- Configure fee and effective activation mode. Default scheduled start is `2027-01-01 00:00:00` IST as local wall-clock in `gsm_settings`. Existing coverage retains original activation/expiry upon unrelated settings updates.
- Test first annual fee for Village Group with multiple actual Villages, second voluntary supporter contribution, repeated webhook, cancellation, refund, retry, and digital recognition access; no duplicate Premium memberships.
- Test student born/verified address, locked screen on new and returning login, invalid group selection, address change request and admin approve/reject, urban and other state always Free/paid only unless separately entitled.
- Confirm expiry and cancellation of personally paid Premium is not changed by GSM coverage.
- Store audit logs and backups, define privacy retention for addresses and contributor phone/email.

## Critical facts about source verification
Run `python -m unittest discover -s tests -p 'test_*.py'`, `php -l` on each PHP file, `node --check` on each JS file. These verify portable source contracts, **not** real MySQL, payment, Android device, complete data imports or production readiness.
