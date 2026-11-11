# WhatsApp mobile authentication + MSG91 security contract

## Legacy source evidence, ZIP (8)

- `app/Services/RegistrationVerificationService.php`: default six-digit OTP; 10-minute TTL; resend 30 seconds; contact 120 seconds; max five wrong attempts; `startQueued()` with idempotency key and queue dispatch.
- `app/Services/WhatsApp/WhatsAppManager.php`: provider selection MSG91 or Meta.
- `app/Services/WhatsApp/Providers/Msg91WhatsAppProvider.php`: MSG91 endpoint and template name mapping. Legacy code sets `button_1.subtype='url'` for `vertex_otp_register` — requires validating against current approved template and may be incorrect.
- `app/Jobs/DeliverRegistrationOtp.php`: queued OTP send.
- `app/Http/Controllers/Api/AuthController.php`: registration/login/reset; old password login with mobile/email. Dedicated WhatsApp OTP **login** not established.
- `app/Services/PlatformSettingsService.php`: Admin-managed sender/template settings.
- `.env`/production keys and live approvals were NOT present; do not infer live config.

## Proposed V2 lifecycle

**Register:** submit full name, WhatsApp mobile (required), email optional, password and preferred exam; create pending registration (not active user), normalize number as E.164, create unique purpose-scoped OTP challenge, queue approved MSG91 WhatsApp Authentication template; provider accepted/delivered tracked separately; email fallback only when an adequately verified email exists or an explicitly safe verified delivery policy is satisfied; on successful verify create account once (idempotent).

**Login:** support number+password and WhatsApp OTP. OTP can only authenticate an existing verified mobile account. Never auto-register existing unknown number through OTP login. New device can require additional risk checks if indicated.

**Password reset:** purpose-specific challenge and approved reset template; do not reuse registration template, revoke existing sessions when policy requires and log password change.

## Immutable security invariants

- Generate OTP with secure CSPRNG; store salted one-way hash, never store/log plaintext OTP; raw challenge secret in short-lived protected transport only.
- Link challenge to intended account/pending registration, normalized phone, device/risk context, one purpose, TTL, counter and attempt limits; verify atomically and consume once.
- Rate-limit by user/mobile/device/network/IP with abuse-safe lockouts, resend count/max per day, backoff, no contact enumeration, CSRF where applicable and strict HTTPS.
- No API keys or MSG91 payload auth tokens in Android/mobile/web assets. Admin displays masked secrets and tracks rotation, not secret values.
- Per-request idempotency key, unique operation ID, status transitions `queued→accepted→delivered/failed`, and provider receipt timestamps; **accepted != delivered**.
- Require original verified number when changing mobile, never silently replace account owner on an unverified OTP request.
- Resend may invalidate previous OTP; document deterministic policy to prevent dual-valid codes. Email fallback must never make an unverified email a takeover route.
- Avoid broadcasting OTP in push logs, crash reports, database raw JSON and third-party analytics. Retain only purpose/status/truncated phone and correlation IDs.
- MSG91 template ID, language, variable mapping and URL/Copy Code/Autofill button definitions require integration tests with actual approved sender/template. No production sends in Part 01.

## Default policy / configurable constraints

OTP length 6, TTL 600 seconds, resend 30s, contact cooldown 120s, 5 wrong attempts. These mirror source defaults; Part 03 will add stricter daily/global rate limits and lockouts. Store in versioned policy config with safe server bounds; no mobile-controlled overrides.

## API contract (Part 03 implementation)

- `POST /api/v1/auth/register/start` -> 202 + `challenge_id`, `expires_in`, `delivery_status=queued`; never OTP.
- `GET /api/v1/auth/register/{challenge_id}/status` -> coarse delivery status, no secrets, scoped to owner.
- `POST /api/v1/auth/register/verify` -> user + session token after verified challenge.
- `POST /api/v1/auth/register/resend` -> 202 or safe rate-limit error.
- `POST /api/v1/auth/login/password` -> session on valid credentials.
- `POST /api/v1/auth/login/otp/start` -> generic response to avoid user enumeration.
- `POST /api/v1/auth/login/otp/verify` -> session on valid proof.
- `POST /api/v1/auth/password/forgot`, `/verify`, `/reset` -> purpose-scoped reset.
- `POST /api/v1/auth/logout`, `GET /api/v1/auth/me`, `GET /api/v1/auth/sessions`.

The only currently implemented backend route is `/api/v1/system/health`; this list is a contract, not fabricated functionality.

## Part 03 test matrix

Known/unknown number; duplicate concurrent requests; wrong/expired/reused OTP; spam/resend limits; missed message; MSG91 HTTP timeout; asynchronous queue retries; contact cooldown; provider accept vs receipt; safe email fallback; optional email; multiple sessions; change number; malformed template; secret masking; auth callback replay; password hashing and secure account recovery.
