# Vertex Exam — Part 15 Verified Billing and Legacy Migration

> Source implementation and portable tests, **NOT a production billing sign-off**. The user confirmed all three Play products active, but no Play Console connection, purchase credentials, Cashfree credentials or production database is bundled.

## Scope (approved 6 November 2026)

Android **only** Google Play Subscriptions; Website **only** Cashfree PG Checkout. Unified Laravel Premium Entitlements for same authenticated Student. No ads or trial, no GSM. Part 16 = GSM; Part 17 = final QA / signing / release.

## Existing Subscription Product IDs (keep stable)

| Slug | Play product | Base plan | Historic website price (not a verified Play price) |
| --- | --- | --- | --- |
| monthly | `premium_monthly_129` | `monthly-auto` | INR 99 |
| half_yearly | `premium_half_yearly` | `half-yearly-auto` | INR 399 |
| yearly | `premium_yearly` | `yearly-auto` | INR 599 |

Old aliases `premium_monthly`, `premium_half_yearly_899`, `premium_yearly_1499` are retained for historical identification, **not offered for new purchases**. Actual Google Play prices and eligible base-plan offers are loaded dynamically by the Play Billing 9.1.0 client.

## Backend paths

- `backend/app/Services/Billing/{BillingCatalog,GooglePlayGateway,GoogleSubscriptions,CashfreeGateway,CashfreeCheckout,Entitlements,FreePremiumPolicy,BillingEventReceiver}.php`
- `backend/app/Jobs/Billing/ProcessBillingEvent.php`
- `backend/app/Http/Controllers/Api/V1/Billing/`
- `backend/database/migrations/2026_11_05_000026*` and `*000027*`
- `backend/database/seeders/BillingPlanSeeder.php` (website only price defaults).
- `android/app/src/main/java/in/vertexexam/app/ui/PlayBillingScreens.kt`
- `web/assets/student-app.js`, `web/assets/admin-panel.js` copied into `backend/public/assets/`.

## Runtime configuration (no credentials shipped)

Populate `backend/.env` for staging (sample keys in `.env.example`):

```env
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://staging.vertexexam.in
GOOGLE_PLAY_SERVICE_ACCOUNT_FILE=/absolute/private/path/google-play-service-account.json
GOOGLE_PLAY_RTDN_AUDIENCE=https://staging.vertexexam.in/api/v1/webhooks/google-play
GOOGLE_PLAY_RTDN_SERVICE_ACCOUNT_EMAIL=vertexexam-pubsub-push@your-project.iam.gserviceaccount.com
CASHFREE_ENV=sandbox
CASHFREE_APP_ID=
CASHFREE_SECRET_KEY=
CASHFREE_WEBHOOK_SECRET=
BILLING_WEB_ORIGIN=https://staging.vertexexam.in
QUEUE_CONNECTION=database
```

Set the audience/email to actual **configured** Pub/Sub authenticated push endpoint credentials; do not use the example identity. Google Play service account requires Play Developer API access to this specific application. Keep credentials and private production DB dumps outside source ZIP. Configure Google Cloud Pub/Sub, Google Play RTDN topic, and push subscription to `/api/v1/webhooks/google-play`. Register Cashfree Webhook `/api/v1/webhooks/cashfree`. Enforce HTTPS, correct provider credentials, cloud monitoring and queue workers.

## Install / run (staging only)

```sh
cd backend
composer install --no-interaction
php artisan key:generate # on a fresh staging app ONLY; never rotate an existing production APP_KEY
php artisan migrate --force
php artisan db:seed --class=BillingPlanSeeder --force
php artisan queue:work --queue=billing,default,learning --tries=7
# separate cron: * * * * * php /path/to/backend/artisan schedule:run
php artisan billing:reconcile --limit=50
php artisan billing:replay-events --limit=50
```

**Before real purchasing:** Google License Testing installed from authorized Play track, purchase acknowledgement, renew/cancel/refund test, Cashfree sandbox order+webhook and server requery, duplicate/out-of-order notification tests, signed/invalid webhook attempts, MySQL rollback tests. Admin can alter Website price and Free quotas; **Play price is controlled only in Play Console**.

## API

Authenticated student: `GET /api/v1/billing/plans`, `/entitlement`, `/history`; `POST /api/v1/billing/google/verify`; Website `POST /api/v1/billing/cashfree/orders`, `GET /api/v1/billing/cashfree/orders/{id}`. Both clients load the same `/entitlement`; neither client grants Premium by itself. Admin: `GET /api/v1/admin/billing/{overview,plans,policy,purchases,events}`, `PATCH /api/v1/admin/billing/{plans/{slug},policy}` (see actual route group). Provider callback routes are public only at HTTP layer and cryptographically validated.

Google Subscriptions V2 is the sole authority; RTDN is only a signal. Verify package, product, token, account, entitlement time. Server acknowledges purchased non-pending subscriptions. For replacement tokens, use the verified `linkedPurchaseToken` owned by the same account. Expired/revoked Google and refunded Cashfree purchases do not grant access. Distinct Google/Cashfree active purchases may coexist; one refund does not revoke the other. Repeated Cashfree webhooks never extend expiry. Failed provider confirmation leaves purchase pending/unknown rather than falsely paid.

## Free / Premium rules

Free defaults: admin-controlled **10 Practice Questions/day**, and up to **1 explicitly free published Mock in 7 days**, subject to per-paper max attempts. Subject/Topic Practice available under quota. Detailed Weakness and adaptive Weakness/Coverage/Mixed Practice require Premium. No advertisements or trial. Premium bypasses free-tier quotas but not exam eligibility, published-pool and max-attempt scoring rules. These defaults are editable in admin and require product approval before live deployment.

## Legacy migration — crucial distinction

The legacy ZIP includes **source schema**, NOT a production database. The safe migration implemented here is an encrypted source archive with audit mappings plus provider-verified Play purchase restoration. **Full semantic transformation of legacy questions, mock attempts and historic results into modern canonical tables is not proven**; such records remain encrypted, review-required, available for later audited adapters. Do not represent the archive as completed data migration.

1. Make read-only, complete, encrypted Legacy DB backup outside web root.
2. Export a reviewed **JSONL** snapshot; one `{"entity":"users","id":"123","data":{"phone":"...","name":"..."}}` per line. Omit passwords and private secrets at export. Use supported entity names in `ImportLegacyVertexExam::ENTITIES` and preserve original IDs. No sample records are shipped as real user data.
3. `php artisan billing:legacy-import /secure/legacy.jsonl` — dry-run report, no DB changes.
4. `php artisan billing:legacy-import /secure/legacy.jsonl --commit` — encrypted archive, idempotent mapping; unmapped rows are labeled `archived_for_review`, **not migrated**.
5. The legacy `users` schema has no `phone_verified_at` proof. After verified V2 OTP/account and independent identity review, explicitly link with `php artisan billing:legacy-link-user OLD_ID NEW_ID --review="CASE-ID plus independent identity review"`. The command requires matching phone and authenticated/verified new account; it queues old Google tokens but grants **no** Premium.
6. `php artisan billing:legacy-verify --limit=100` rechecks mapped tokens via Google before entitlements are granted. If Google API cannot verify old expired tokens, preserve archived records and move to manual reconciliation; **do not fabricate Premium**.
7. Reconcile mapping row count by entity, distinct student identities, plan expiries, provider ledger and refund disputes. Repeat dry-run and rollback on staging before cutover.

**Limitations:** Legacy purchase tokens may not be verifiable after expiry; production data, invoices, tax evidence and a verified human identity migration policy are required to complete real-user cutover. Archive code is an auditable staging foundation, not a guarantee every old attempt/question is in the V2 active tables.

## Verifiable code-level tests and external gates

- `python -m unittest discover -s tests -p 'test_*.py'` (all legacy regressions plus Part15 static source contracts).
- `find backend/app backend/database backend/routes backend/config -name '*.php' -print0 | xargs -0 -n1 php -l`
- `find web/assets -name '*.js' -print0 | xargs -0 -n1 node --check`
- Kotlin policy standalone verifier in `android/verification` can be compiled with `kotlinc` without Android SDK, but **does not compile** the native Play Billing screen.
- **Not verifiable in this environment:** Android Gradle build / license purchase; PHP Laravel/MySQL integration; Google RTDN Pub/Sub authenticated callback; Cashfree sandbox checkout/refund; production legacy DB migration; 25 native screenshot parity.

## Required production sign-off

A real build with Android SDK and Gradle, Play track license test purchase and restore, Cashfree sandbox checkout and refund, provider webhook hardening, queue worker observability, a full backup/export + rollback rehearsal, identity mapping review and canonical historical data migration reconciliation. Part 17 handles full release verification, but Part 15 billing cannot be released without these earlier integration gates.
