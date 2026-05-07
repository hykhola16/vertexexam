# Safe Fixes Summary

Date: 2026-05-07

## Applied

- Added `docs/PRODUCTION_ENV_CHECKLIST.md` for production env and cache command guidance
- Hardened Android release config so cleartext HTTP is disabled in production builds
- Enforced production HTTPS API fallback for Android release builds
- Added throttles to:
  - `POST /api/v1/ai/chat`
  - `POST /student-api/v1/ai/chat`
  - `POST /api/mobile/google-play/verify`
  - `POST /api/mobile/google-play/sync`
  - `POST /register`
  - `POST /forgot-password`
  - `POST /payments/cashfree/orders`
- Replaced raw Cashfree startup error exposure with generic user-safe copy
- Logged raw gateway exceptions server-side only
- Fixed coin balance read consistency by using wallet ledger as source of truth
- Synced cached coin balance snapshots after credit/debit/refund paths
- Added regression coverage in `tests/Feature/CoinWalletConsistencyTest.php`
- Removed clearly safe temp/debug artifacts:
  - `temp_find_harish.php`
  - `artifacts/billing_capture.mjs`
  - `artifacts/landing_capture.mjs`
  - `artifacts/billing-captures/*`
  - `artifacts/landing-captures/*`

## Verification

- `php artisan route:list`: passed
- `php artisan test`: completed, but repo still has unrelated existing failures and Meilisearch dependency failures
- `npm run build`: passed
- Android production config check: passed
  - release profile resolves `usesCleartextTraffic=false`

## Changed Files

- `app/Http/Controllers/BillingController.php`
- `app/Services/Payments/CoinWalletService.php`
- `app/Services/StudentDashboardService.php`
- `app/Services/Vini/CreditService.php`
- `docs/PRODUCTION_AUDIT_REPORT.md`
- `docs/PRODUCTION_ENV_CHECKLIST.md`
- `docs/SAFE_FIXES_SUMMARY.md`
- `mobile-app/app.config.js`
- `mobile-app/src/config/api.js`
- `routes/api.php`
- `routes/auth.php`
- `routes/web.php`
- `tests/Feature/CoinWalletConsistencyTest.php`

## Unresolved Risks

- Production `.env` values still require manual deployment updates
- Broader test suite still has existing failing tests outside this safe-fix scope
- Meilisearch-dependent tests fail without a running local search service
- Old plan/coin records still need a separate approval-based cleanup/deactivation plan
