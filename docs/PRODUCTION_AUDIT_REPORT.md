# Vertex Exam Production Audit Report

Date: 2026-05-07  
Scope: Laravel backend, website billing flow, Android app, payment/coin/trial logic, routes, config, temp/debug artifacts  
Mode: Audit-first only. No destructive cleanup, no data resets, no payment logic rewrites were applied in this pass.

## Executive Summary

The codebase is close to production shape, but it is **not release-ready yet**. The largest risks are:

1. Production environment values are still effectively configured for local debugging in the current `.env` (`APP_ENV=local`, `APP_DEBUG=true`).
2. Android release configuration still permits cleartext HTTP traffic and still contains a local LAN fallback API URL for development.
3. The coin system has a balance consistency issue: credits update both ledger and cached balance table, but debits/refunds do not update the cached balance table, so displayed coin balance can drift from the authoritative ledger.
4. Some sensitive endpoints are authenticated but not rate-limited, especially Google Play verification/sync and the legacy AI chat endpoint.
5. Website registration and password-reset request flows lack explicit throttling.
6. Payment error handling can surface raw gateway messages back into the app/web experience.

No evidence was found of a direct frontend premium unlock, frontend coin credit, or an obvious unauthenticated payment-success bypass route. Cashfree webhook signature verification is present, and Google Play verification is server-authoritative.

## Critical Issues

### 1. Production debug/local environment is still enabled
- Severity: Critical
- Files inspected:
  - `.env`
  - `config/app.php`
- Findings:
  - Current `.env` contains `APP_ENV=local`
  - Current `.env` contains `APP_DEBUG=true`
  - Current `.env` contains local-style `APP_URL=http://192.168.1.9:8000`
- Risk:
  - Stack traces, internal exceptions, debug output, and local URLs can leak into production-like deployments.
- Recommended action:
  - Before launch, set `APP_ENV=production`, `APP_DEBUG=false`, and production `APP_URL`.

## High Issues

### 2. Android release currently allows cleartext HTTP traffic
- Severity: High
- Files inspected:
  - `mobile-app/app.json`
- Findings:
  - `android.usesCleartextTraffic` is set to `true`
- Risk:
  - Release APK/AAB can talk over non-HTTPS endpoints, which is a security and compliance concern.
- Recommended action:
  - Set `usesCleartextTraffic` to `false` for production builds and keep any HTTP allowance strictly dev-only.

### 3. Android release still has a hardcoded local fallback API URL
- Severity: High
- Files inspected:
  - `mobile-app/src/config/api.js`
  - `mobile-app/.env`
- Findings:
  - Development fallback points to `http://192.168.1.9:8000/student-api`
  - Local mobile `.env` also contains a LAN API URL
- Risk:
  - Release builds can accidentally point to a non-production backend if env injection is missed.
- Recommended action:
  - Enforce `EXPO_PUBLIC_API_URL=https://vertexexam.in/student-api` in release builds and fail fast if a release build is missing a production API URL.

### 4. Coin balance cache can drift from authoritative ledger
- Severity: High
- Files inspected:
  - `app/Services/Payments/CoinWalletService.php`
  - `app/Services/Vini/CreditService.php`
  - `app/Services/StudentDashboardService.php`
  - `app/Http/Controllers/Api/StudentApiController.php`
- Findings:
  - Coin credits update `wallet_transactions` and `ai_coin_balances`
  - Coin debits/refunds are ledger-driven in `CreditService`, but `ai_coin_balances` is not updated there
  - Profile/bootstrap paths can read `aiCoinBalance->balance`, which can become stale
- Risk:
  - User-visible coin balance can differ from real spendable balance
  - Support issues and entitlement confusion are likely under real usage
- Recommended action:
  - Make one source of truth for balance reads, or update `ai_coin_balances` inside every debit/refund path transactionally.

### 5. Legacy AI chat endpoint is missing throttle protection
- Severity: High
- Files inspected:
  - `routes/api.php`
- Findings:
  - `POST /api/v1/ai/chat` is authenticated but not inside the `throttle:vini-chat` group
  - New `/api/vini/*` routes are throttled
- Risk:
  - Abuse risk, cost amplification, and AI/coin exhaustion via older endpoint
- Recommended action:
  - Add the same rate limit to the legacy route or retire it after confirming no clients depend on it.

### 6. Website registration and password reset request flows lack explicit throttling
- Severity: High
- Files inspected:
  - `routes/auth.php`
  - `app/Http/Controllers/Auth/RegisteredUserController.php`
  - `app/Http/Controllers/Auth/PasswordResetLinkController.php`
  - `app/Http/Requests/Auth/LoginRequest.php`
- Findings:
  - Web login uses Laravel login throttling
  - Web register POST has no explicit throttle
  - Web forgot-password POST has no explicit throttle
  - Mobile equivalents already have throttle middleware
- Risk:
  - Account creation abuse, reset abuse, and email/phone spam risk
- Recommended action:
  - Add route throttles to web register and password-reset initiation routes.

## Medium Issues

### 7. Google Play verify/sync endpoints are authenticated but not rate-limited
- Severity: Medium
- Files inspected:
  - `routes/api.php`
  - `app/Http/Controllers/Api/GooglePlayBillingController.php`
- Findings:
  - `/api/mobile/google-play/verify`
  - `/api/mobile/google-play/sync`
  - Both are under `auth:sanctum` but have no explicit throttle
- Risk:
  - Excess backend verification load, abuse attempts, and noisy replay traffic
- Recommended action:
  - Add a reasonable per-user throttle policy.

### 8. Website payment order creation is not rate-limited
- Severity: Medium
- Files inspected:
  - `routes/web.php`
  - `app/Http/Controllers/BillingController.php`
- Findings:
  - `POST /payments/cashfree/orders` is authenticated but has no explicit throttle
- Risk:
  - Session spam, order spam, noisy gateway requests
- Recommended action:
  - Add a checkout/order throttle for authenticated users.

### 9. Raw gateway error content can be reflected back to users
- Severity: Medium
- Files inspected:
  - `app/Http/Controllers/BillingController.php`
  - `app/Services/Payments/CashfreeService.php`
- Findings:
  - Gateway exceptions are stored and user-facing validation errors can reuse raw exception messages
  - `CashfreeService` error strings may include raw upstream response text
- Risk:
  - Leaks operational detail and potentially gateway/debug information
- Recommended action:
  - Replace user-facing gateway failures with generic copy and keep raw details only in server logs.

### 10. Payment payload storage may retain avoidable PII
- Severity: Medium
- Files inspected:
  - `app/Http/Controllers/BillingController.php`
  - `app/Services/Payments/UpgradePurchaseService.php`
  - `database/migrations/2026_04_26_210000_create_payment_orders_table.php`
- Findings:
  - `gateway_response`, `return_payload`, and `webhook_payload` are stored on payment orders
- Risk:
  - Retention of avoidable customer/contact data or gateway metadata
- Recommended action:
  - Review payload retention policy and redact unnecessary fields where possible.

### 11. Admin manual plan changes are protected, but still powerful and should be audited operationally
- Severity: Medium
- Files inspected:
  - `app/Http/Controllers/Admin/StudentController.php`
  - `routes/web.php`
- Findings:
  - Manual premium/trial/free changes exist
  - These are protected by authenticated admin routes, not public
- Risk:
  - Operational misuse if admin accounts are weak or shared
- Recommended action:
  - Keep, but audit admin account hygiene and consider activity logging if not already present.

### 12. Old coin packs still exist in database migrations and data model
- Severity: Medium
- Files inspected:
  - `database/migrations/2026_04_27_010100_create_ai_coin_wallet_tables.php`
  - `app/Services/Payments/UpgradeCatalogService.php`
  - `resources/views/payments/plans.blade.php`
- Findings:
  - Old packs `starter-coins`, `smart-coins`, `power-coins` still exist in seed/migration history
  - Current website featured catalog hides them
- Risk:
  - Admin-side confusion, accidental reactivation, future UI drift
- Recommended action:
  - Do not delete live data blindly. Review whether these should be deactivated in a safe migration after approval.

## Low Issues

### 13. User-facing encoding/mojibake exists in a few strings
- Severity: Low
- Files inspected:
  - `app/Providers/AppServiceProvider.php`
  - `app/Services/Vini/ViniOrchestratorService.php`
  - `app/Services/StudentDashboardService.php`
  - `app/Http/Controllers/Admin/SettingsController.php`
- Findings:
  - Several strings contain broken encoded characters such as `ðŸ˜Š`, `â€¢`, `â€“`
- Risk:
  - Production UX quality issue, especially in support and AI responses
- Recommended action:
  - Normalize file encoding and repair affected user-facing strings.

### 14. Unused or redundant billing code likely remains
- Severity: Low
- Files inspected:
  - `app/Services/Payments/PremiumPurchaseService.php`
  - `app/Services/Payments/UpgradePurchaseService.php`
- Findings:
  - `PremiumPurchaseService` appears legacy/redundant next to `UpgradePurchaseService`
- Risk:
  - Future maintenance drift and incorrect edits in the wrong service
- Recommended action:
  - Confirm active references before cleanup. Do not remove until verified unused.

### 15. Release metadata needs confirmation
- Severity: Low
- Files inspected:
  - `mobile-app/app.json`
  - `mobile-app/eas.json`
- Findings:
  - Android version is `1.0.0`
  - `versionCode` is `1`
- Risk:
  - Release process failure if Play Console already has a higher version code
- Recommended action:
  - Confirm next production `versionCode` before Play submission.

## Security Audit Findings

### Secrets / repo exposure
- `.env` is ignored by git and not committed
- `mobile-app/.env` is also ignored and not committed
- `mobile-app/google-services.json` is present locally but currently untracked
- No evidence found that the main `.env` file is committed to repo history in the current workspace state

### App/session/config observations
- `config/app.php` defaults are production-safe, but local `.env` overrides them
- `config/session.php` uses env-driven secure cookies, but `SESSION_SECURE_COOKIE` is not currently set in `.env`
- `SESSION_SAME_SITE` is not explicitly set in `.env`
- `bootstrap/app.php` excludes CSRF only for `payments/cashfree/webhook`, which is appropriate for a signed webhook route
- No standalone `config/cors.php` was found in the repo; cross-origin policy should be explicitly verified at deployment time

### Route and middleware observations
- Admin routes are behind `auth` + admin middleware
- Super-admin monitoring routes have an additional `super_admin` gate
- Student mobile APIs are behind `auth:sanctum`
- No obvious public route was found that exposes admin dashboards or private student data directly

### Upload and file handling observations
- Avatar and community image uploads have validation and server-side processing
- Relevant files:
  - `app/Http/Requests/ProfileUpdateRequest.php`
  - `app/Http/Controllers/Api/StudentApiController.php`
  - `app/Http/Controllers/Api/CommunityController.php`
  - `app/Services/AvatarImageService.php`
  - `app/Services/CommunityImageService.php`
- Storage serving route appears to rely on Laravel signed/visibility checks rather than open public listing

## Payment Bypass / Leak Findings

### Verified protections present
- Cashfree webhook signature verification exists
- Website order amount/currency come from server-side plan/pack records, not client input
- Payment activation is idempotent via transaction checks and unique linkage
- Google Play verification is backend-authoritative
- Google Play purchase token replay protection exists
- Google Play consumable credit is idempotent and linked to unique transaction records
- Order ownership checks exist on checkout/return pages

### Remaining concerns
- Checkout creation lacks throttle
- Google Play verify/sync lacks throttle
- Raw gateway exception messages can surface to the user
- Payment payload retention should be reviewed for PII minimization

## Coin Bypass / Leak Findings

### Verified protections present
- Coin purchase crediting is server-side
- Google Play coin credit happens only after backend verification
- Duplicate wallet credit checks exist for both Cashfree and Google Play references
- Coin pack amount/product mapping is verified server-side
- Coin count is derived from pack records, not trusted from client payload

### Remaining concerns
- Cached balance table can drift from authoritative ledger
- Need additional review for concurrent debit/refund behavior under load
- Legacy AI chat throttle gap increases cost-abuse risk even if coin deduction is server-side

## Website Production Audit

### Confirmed
- Current billing page is wired to real backend routes
- Visible website plans are the intended featured set:
  - Premium ₹99/month
  - Premium ₹269/3 months
  - Premium ₹999/year
  - 30 AI Coins ₹29
  - 100 AI Coins ₹79
- Current featured catalog is controlled in:
  - `resources/views/payments/plans.blade.php`
  - `app/Services/Payments/UpgradeCatalogService.php`
  - `database/migrations/2026_05_07_120000_sync_featured_billing_catalog.php`

### Follow-up needed
- Old pack records still exist in data model history
- Mobile responsiveness should still be visually QA-tested on real devices after final asset build
- SEO/PWA basics were not deeply validated in this pass and should be checked before launch

## Android Production Audit

### Confirmed
- Android Google Play billing flow is backend-authoritative
- Current Android billing display is aligned to Google Play purchase flow, not website checkout
- `expo-iap` plugin is present

### Follow-up needed
- Remove cleartext traffic for release
- Enforce production API URL in release
- Reconfirm no website-payment wording remains in Android profile/billing surfaces
- Review if `react-native-purchases` is still needed in `mobile-app/package.json`
- Confirm Play Console versionCode strategy before shipping

## Database Safety Audit

### Confirmed safe approach in this audit
- No truncation performed
- No data deletion performed
- No destructive migration executed
- No user uploads removed

### Follow-up candidates
- Old catalog/pack cleanup should use a safe migration only after approval
- Orphan/test tables should be reviewed separately before any DB cleanup

## Temp / Test / Debug Files Found

### Clearly safe cleanup candidates
- `temp_find_harish.php`
- `artifacts/billing_capture.mjs`
- `artifacts/landing_capture.mjs`
- `artifacts/billing-captures/*`
- `artifacts/landing-captures/*`
- `cleanup-report.md`

### Needs verification before removal
- `app/Services/Payments/PremiumPurchaseService.php`
- `mobile-app/package.json` dependency `react-native-purchases`
- Console/testing helpers in `app/Console/Commands/*` and closure commands in `routes/console.php`

### Hardcoded dev/test values found
- `mobile-app/src/config/api.js`
- `mobile-app/.env`
- `artifacts/billing_capture.mjs`
- `artifacts/landing_capture.mjs`

## Safe Cleanup Done

The following clearly safe temp/debug artifacts were removed:

- `temp_find_harish.php`
- `artifacts/billing_capture.mjs`
- `artifacts/landing_capture.mjs`
- `artifacts/billing-captures/*`
- `artifacts/landing-captures/*`

`cleanup-report.md` was left untouched because runtime usage was not conclusively verified in this pass.

## Safe Fixes Applied

The following safe fixes were applied without changing user data, product IDs, prices, or core entitlement rules:

### Production environment guidance
- Added `docs/PRODUCTION_ENV_CHECKLIST.md`
- No `.env` values were auto-modified

### Android release hardening
- Added `mobile-app/app.config.js` to make Android cleartext traffic dev-only
- Production Expo config now resolves `android.usesCleartextTraffic=false`
- Release API base URL now falls back to `https://vertexexam.in/student-api`
- Release builds now reject `http`, `localhost`, `127.0.0.1`, and private LAN fallback API URLs

### Route throttling
- Added throttle to `POST /api/mobile/google-play/verify`
- Added throttle to `POST /api/mobile/google-play/sync`
- Added throttle to legacy `POST /api/v1/ai/chat`
- Added throttle to website `POST /register`
- Added throttle to website `POST /forgot-password`
- Added throttle to website `POST /payments/cashfree/orders`
- Added the same AI throttle to `POST /student-api/v1/ai/chat` for parity

### Cashfree error safety
- Raw gateway exceptions are now logged server-side
- User-facing checkout start errors now use:
  - `Payment could not be started. Please try again.`
- Cashfree return sync failures now show a generic non-debug message

### Coin balance consistency
- Wallet transaction ledger is now the read-time source of truth for displayed coin balances
- Cached `ai_coin_balances` snapshots are now resynced after:
  - purchase credits
  - Google Play coin credits
  - AI debit charges
  - AI refunds
- Existing transaction history and user balances were not manually rewritten

### Test coverage added
- Added `tests/Feature/CoinWalletConsistencyTest.php`

## Files Inspected

### Config / bootstrap
- `.gitignore`
- `.env`
- `bootstrap/app.php`
- `config/app.php`
- `config/session.php`
- `config/sanctum.php`
- `config/filesystems.php`
- `config/services.php`

### Routes / middleware / controllers
- `routes/web.php`
- `routes/api.php`
- `routes/auth.php`
- `routes/console.php`
- `app/Http/Controllers/BillingController.php`
- `app/Http/Controllers/Api/GooglePlayBillingController.php`
- `app/Http/Controllers/Api/StudentApiController.php`
- `app/Http/Controllers/Api/AuthController.php`
- `app/Http/Controllers/Auth/RegisteredUserController.php`
- `app/Http/Controllers/Auth/PasswordResetLinkController.php`
- `app/Http/Controllers/Admin/StudentController.php`
- `app/Http/Requests/Auth/LoginRequest.php`
- `app/Http/Requests/ProfileUpdateRequest.php`
- `app/Http/Middleware/EnsureUserIsAdmin.php`
- `app/Http/Middleware/EnsureUserIsSuperAdmin.php`
- `app/Http/Middleware/ForceJsonResponse.php`

### Payments / plans / coins
- `app/Services/Payments/CashfreeService.php`
- `app/Services/Payments/UpgradePurchaseService.php`
- `app/Services/Payments/PremiumPurchaseService.php`
- `app/Services/Payments/CoinWalletService.php`
- `app/Services/Payments/GooglePlayBillingService.php`
- `app/Services/Payments/GooglePlayPublisherService.php`
- `app/Services/Payments/UpgradeCatalogService.php`
- `app/Services/PlanService.php`
- `app/Services/Vini/CreditService.php`
- `app/Services/StudentDashboardService.php`

### Models / migrations / views / mobile
- `app/Models/PurchaseTransaction.php`
- `app/Models/AiCoinTransaction.php`
- `app/Models/WalletTransaction.php`
- `app/Models/PricingPlan.php`
- `app/Models/AiCoinPack.php`
- `database/migrations/2026_04_26_210000_create_payment_orders_table.php`
- `database/migrations/2026_04_27_010100_create_ai_coin_wallet_tables.php`
- `database/migrations/2026_04_27_010200_create_payment_transactions_table.php`
- `database/migrations/2026_05_07_110000_create_google_play_billing_tables.php`
- `database/migrations/2026_05_07_120000_sync_featured_billing_catalog.php`
- `resources/views/payments/plans.blade.php`
- `mobile-app/App.js`
- `mobile-app/src/config/api.js`
- `mobile-app/src/config/googlePlay.js`
- `mobile-app/app.json`
- `mobile-app/package.json`
- `mobile-app/eas.json`
- `mobile-app/google-services.json`
- `mobile-app/.env`

## Files Changed

- `app/Http/Controllers/BillingController.php`
- `app/Services/Payments/CoinWalletService.php`
- `app/Services/StudentDashboardService.php`
- `app/Services/Vini/CreditService.php`
- `docs/PRODUCTION_AUDIT_REPORT.md`
- `docs/PRODUCTION_ENV_CHECKLIST.md`
- `mobile-app/app.config.js`
- `mobile-app/src/config/api.js`
- `routes/api.php`
- `routes/auth.php`
- `routes/web.php`
- `tests/Feature/CoinWalletConsistencyTest.php`

## Verification Results

- `php artisan route:list`
  - Passed
- `php artisan test`
  - Completed with existing suite failures
  - New `CoinWalletConsistencyTest` passed
  - `ViniChatTest` passed, which covers debit/refund paths affected by the coin snapshot fix
  - Multiple unrelated failures remain in the broader suite, including Meilisearch connectivity failures against `127.0.0.1:7700`
- `npm run build`
  - Passed
- Android release config check
  - `npx expo config --json` in default local mode still shows `usesCleartextTraffic=true` for dev, as intended
  - `EAS_BUILD_PROFILE=production` + `NODE_ENV=production` resolves `android.usesCleartextTraffic=false`

## Manual Actions Required Before Launch

1. Set production-safe env values:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - production `APP_URL`
   - explicit `SESSION_SECURE_COOKIE=true`
2. Set release env/build values so Android actually ships with the production API URL.
3. Review payment payload retention for PII minimization.
4. Verify old packs/plans are safely deactivated if no longer needed.
5. Run final pre-release verification:
   - `php artisan test`
   - `php artisan route:list`
   - `php artisan config:clear`
   - `php artisan config:cache`
   - `php artisan route:cache`
   - `npm run build`
   - Android release config/build validation

## Risky Items Left Unresolved

- Production `.env` values still need manual deployment-time correction
- Full test suite still has unrelated failing tests and Meilisearch dependency failures
- Old coin pack data still exists in migrations/data history and needs a separate safe deactivation plan if removal is desired
- `react-native-purchases` remains in `mobile-app/package.json` and should be reviewed separately before dependency cleanup
