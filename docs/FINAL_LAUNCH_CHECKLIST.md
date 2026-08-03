# Final Launch Checklist

Date: 2026-05-07

This checklist is for final production deployment readiness of Vertex Exam website + Android.

No code or data changes are applied by this document.

## 1. Required Production `.env` Values

Set and verify these values manually on the production server:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://vertexexam.in

LOG_CHANNEL=stack
LOG_LEVEL=error

DB_CONNECTION=mysql
# pgsql is also acceptable for a PostgreSQL production stack

SESSION_DRIVER=redis
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax

FILESYSTEM_DISK=local
QUEUE_CONNECTION=redis
CACHE_STORE=redis
REDIS_CLIENT=phpredis

GOOGLE_PLAY_CREDENTIALS_PATH=storage/app/google-play/credentials.json
GOOGLE_PLAY_PACKAGE_NAME=in.vertexexam.app

CASHFREE_ENABLED=true
CASHFREE_ENVIRONMENT=live
CASHFREE_APP_ID=...
CASHFREE_SECRET_KEY=...
CASHFREE_RETURN_URL=https://vertexexam.in/payments/cashfree/return/{payment_order_id}
CASHFREE_NOTIFY_URL=https://vertexexam.in/payments/cashfree/webhook
CASHFREE_WEBHOOK_SECRET=...
```

Android release build env:

```env
EXPO_PUBLIC_API_URL=https://vertexexam.in/student-api
```

Verify:
- no `localhost`
- no `127.0.0.1`
- no `192.168.x.x`
- no `http://` API URL in release
- `APP_URL` is HTTPS
- PHP OPcache is enabled
- persistent queue workers are running

## 2. Deployment Order

Use the safe order from [docs/production/deploy-runbook.md](C:/xampp/htdocs/vertexexamai/docs/production/deploy-runbook.md:1).

Core deploy commands:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
```

If Reverb is used:

```bash
php artisan reverb:restart
```

Post-deploy validation:

```bash
php artisan ops:validate-production --smoke
```

Before EAS production build:

1. Confirm release env uses:
   - `EXPO_PUBLIC_API_URL=https://vertexexam.in/student-api`
2. Confirm release config resolves:
   - `android.usesCleartextTraffic=false`
3. Confirm no release API fallback can resolve to:
   - `localhost`
   - `127.0.0.1`
   - private LAN IPs

Recommended checks:

```bash
cd mobile-app
npx expo config --json
```

Production-profile check:

```bash
EAS_BUILD_PROFILE=production NODE_ENV=production npx expo config --json
```

Verify in output:
- `android.package = in.vertexexam.app`
- `android.versionCode` is higher than last Play Console upload
- `android.usesCleartextTraffic = false`
- billing permission present

## 4. Website Payment Verification

Verify on production website:

1. Billing page opens on:
   - `/upgrade/plans`
2. Only valid website products are visible:
   - Premium ₹99/month
   - Premium ₹269/3 months
   - Premium ₹999/year
   - 30 AI Coins ₹29
   - 100 AI Coins ₹79
3. Checkout creates server-side order only
4. Cashfree return page resolves correctly
5. Cashfree webhook reaches:
   - `/payments/cashfree/webhook`
6. Successful payment updates:
   - `payment_orders`
   - `payment_transactions`
   - `subscriptions` or wallet ledger as applicable
7. Duplicate webhook does not double-credit coins
8. Raw gateway errors are not shown to users
9. Order history reflects final state

Manual website smoke:
- login
- open billing page
- buy one coin pack in test/live-safe mode
- verify history entry
- verify wallet update

## 5. Google Play Billing Verification

Verify before public Android release:

1. Products exist in Play Console:
   - subscription: `premium_monthly` or configured mapped ID
   - consumables: `ai_coin_30`, `ai_coin_100`
2. Service account has Android Publisher API access
3. `storage/app/google-play/credentials.json` exists on server
4. `GOOGLE_PLAY_CREDENTIALS_PATH` points to correct file
5. `GOOGLE_PLAY_PACKAGE_NAME=in.vertexexam.app`
6. Internal testing track build is uploaded
7. Tester account is enrolled in internal testing

Purchase checks:
- premium purchase opens Google Play sheet
- app does not unlock premium locally before backend verification
- backend verifies purchase token
- premium activates only after backend success
- restore purchases works for active subscription
- coin purchase credits only after backend verification
- consumable purchase is acknowledged/consumed after successful verification
- duplicate purchase token cannot double-credit

## 6. Coin Ledger Verification

Verify ledger consistency after a real or staging-safe test purchase:

1. `wallet_transactions` should be the source of truth
2. `ai_coin_balances` should match ledger totals
3. Debits reduce balance server-side only
4. Refunds restore balance only once
5. Balance never goes negative

Read-only verification targets:
- `wallet_transactions`
- `ai_coin_balances`
- `ai_coin_transactions`
- `purchase_transactions`

Expected consistency:
- ledger credits minus debits = displayed coin balance
- coin pack purchase creates one credit ledger row
- AI usage creates debit ledger row
- failed AI usage refund creates matching refund credit row once

## 7. Rollback Steps

If launch issues are detected:

### Website / backend rollback
1. Disable new deploy traffic if your platform supports it
2. Restore previous application release
3. Run:
   - `php artisan config:clear`
   - `php artisan route:clear`
   - `php artisan view:clear`
4. Re-cache using previous known-good env/config
5. Do not delete payment or coin records during rollback

### Android rollback
1. Halt rollout in Play Console
2. Keep previous production version active
3. If needed, submit a hotfix build with:
   - same backend
   - corrected release env
   - incremented versionCode

### Payment rollback
1. Do not disable webhook without a replacement monitoring plan
2. If Google Play verification fails, block Android premium unlocks at UI level and keep backend authoritative
3. If Cashfree issues arise, stop promoting website checkout until return/webhook verification is healthy

## 8. Post-Deploy Smoke Tests

Run immediately after deploy:

### Authentication
- website login
- queued mobile/web registration OTP flow
- password reset request
- mobile login

### Core product
- profile loads
- bootstrap loads
- mock start works
- practice session start works
- mentor locked/unlocked state looks correct

### Payments
- website plan checkout opens
- website coin checkout opens
- payment history page loads
- Google Play purchase flow opens in internal test build
- backend verify endpoint responds successfully

### Coins / premium
- premium user shows active status and valid till date
- free user remains free until verified purchase
- coin balance updates after verified purchase
- restore purchases does not restore consumed coin packs

### Admin / monitoring
- admin login
- pricing page loads
- logs show no payment verification exceptions
- queue workers are healthy
- API latency logs are flowing
- DB slow-query logs are flowing
- alternative billing deadline alerts are quiet

## 9. Shared Hosting Hard Stop

If production cannot run persistent workers, queued OTP delivery is not complete. A once-per-minute cron is not sufficient for acceptable OTP UX.

## Current Test Failure Classification

This classification is based on the latest full `php artisan test` run from 2026-05-07.

### LAUNCH BLOCKER

- `Tests\Feature\GooglePlayBillingTest`
  - Reason: this directly covers Google Play subscription verification and grace-period behavior
  - Action: must be re-run and pass in staging with the real server-side billing config before public Android release

### NON-BLOCKER / Known Local Dependency Issue

- `Tests\Feature\TaxonomyV2StudentFlowTest`
- `Tests\Feature\TrialPlanLimitsTest`
- `Tests\Feature\WeaknessDetectionSystemTest`
  - Observed failure pattern: `CommunicationException` to `http://127.0.0.1:7700`
  - Classification reason: these failures are tied to missing local Meilisearch dependency in test environment, not confirmed production logic regressions
  - Action: verify search-backed flows in staging where Meilisearch is running

### NEEDS STAGING CHECK

- `Tests\Unit\ReadinessServiceTest`
  - Readiness scoring expectations may have drifted from current implementation
- `Tests\Feature\Admin\TaxonomyBulkQuestionImportTest`
  - Admin content import path should be validated on staging if content operations are part of launch workflow
- `Tests\Feature\FreeModeExperienceTest`
  - Free-mode entitlement behavior should be verified against real rules in staging
- `Tests\Feature\StudentProfileUpdateTest`
  - This likely conflicts with the newer OTP-based profile update flow and needs expectation review
- `Tests\Feature\ExampleTest`
  - Basic landing page response test failed and should be checked against the live homepage render path

## Final Launch Gate

Do not mark launch complete until all of these are true:

1. Production env values are correct
2. Laravel caches are rebuilt successfully
3. Website billing flow is verified end-to-end
4. Google Play verification is confirmed in internal testing
5. Coin ledger and displayed balance match
6. `GooglePlayBillingTest` risk is cleared through staging validation
7. Meilisearch-backed flows are validated in staging if production depends on them
