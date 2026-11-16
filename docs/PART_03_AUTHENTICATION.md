# Vertex Exam — Part 03 Authentication

## Status
Source implementation and PHP syntax checks present. Laravel Runtime/Composer/Database tests MUST still be run in real environment. **Do not call the module production-ready from this ZIP alone.**

## Flows
- Registration: `POST /api/v1/auth/register/start` with name, mobile, optional email, password+confirmation, accepted_terms, optional exam_slug. User is created **only after OTP verification**; encrypted pending payload is retained in a 10-minute challenge.
- Registration verify: `POST /api/v1/auth/register/verify` with challenge_id, otp, optional device_name. Issues scoped Sanctum student access token.
- Password login: `POST /api/v1/auth/login/password` with identifier (mobile or email) + password. Phone must have been verified.
- Login OTP: `POST /api/v1/auth/login/otp/start`, then `/otp/verify`; only registered active verified mobiles receive OTP. Fake IDs for unknown mobiles mitigate account enumeration.
- Password reset: `/auth/password/forgot` -> `/auth/password/verify` (one-time 5-minute grant) -> `/auth/password/reset` (grant + new password and confirmation). All previous tokens revoked.
- `/api/v1/auth/otp/resend` rotates the OTP on a live challenge, max two resends; `/auth/otp/status` is a limited diagnostic for recipient clients.
- `/api/v1/auth/me`, `/auth/sessions`, `/auth/logout`, `/auth/exam-preferences` are protected by Sanctum and active-account middleware.

## Storage and secrets
`otp_challenges` stores HMAC digest (APP_KEY keyed), encrypted pending registration payload and expiration. OTP itself is never stored in plaintext. Delivery jobs include encrypted temporary code, not plaintext, and queue backend must be private/encrypted at rest. `otp_delivery_attempts` stores metadata only. `password_reset_grants` only stores SHA-256 digest of 32 random bytes. `auth_device_sessions` stores token IDs not bearer token values.

## Security policy
- Phone E.164, India +91 default. OTP 6 digits, 600s, resend 30s, same number/purpose new request 120s, 5 failed attempts, 12 challenges/24h. All configurable via server configuration under security review.
- Auth endpoints have IP + identifier rate limits; no OTP bypass/dummy token/OTP in API responses.
- Unverified registration email is NOT a fallback for WhatsApp ownership verification. Verified existing email may be used only if enabled and verified; default disabled.
- API registration account-exists response provides limited enumeration; login-OTP/forgot-password start responses use fake challenge IDs for unknown numbers.
- **Known gap:** credentials/passwords should be reconciled with previously registered legacy users via migration; legacy verification status cannot be assumed.
- **Known gap:** webhook-based MSG91 delivered/read/failed receipt reconciliation is future integration pending verified webhook contract and signatures. `accepted` means MSG91 accepted API call, NOT user delivery.
- Four purpose-specific MSG91 AUTHENTICATION template mappings are implemented, including configurable namespace, body variable and optional URL-button variable. Live approval/delivery must still be verified from the provider logs.
- **Known gap:** `User` account activation occurs on OTP verify; email is optional/unverified, so email-changing later needs separate verification (not implemented here).
- Admin OTP log is masked and permission-gated, and secret read is masked in Part02 settings catalog.

## Setup
1. Set APP_KEY, DB_* and QUEUE_CONNECTION; run `composer install`, `php artisan migrate --seed`.
2. In Admin → Integrations save the sender, auth key, namespace, language, four approved templates, `body_1` and optional `button_1`. Test each template to the verified Admin phone, verify provider delivery, then enable MSG91. The server refuses enablement while any required mapping is missing.
3. Run `php artisan queue:work --queue=otp,default --tries=3` and scheduler.
4. `php artisan test --filter=AuthenticationFlowTest`, `--filter=OtpDeliveryTest`, then full suite.
5. Set HTTPS and secure cookie/CORS/TLS in production; never expose .env or raw OTP. Verify Google Play app identity separately.

## Source files
- `app/Services/Auth/{ChallengeService,SessionIssuer,Msg91WhatsAppProvider}.php`
- `app/Http/Controllers/Api/V1/AuthController.php`
- `app/Jobs/DeliverAuthOtp.php`
- `app/Models/{OtpChallenge,OtpDeliveryAttempt,PasswordResetGrant,AuthDeviceSession,UserExamPreference}.php`
- `database/migrations/2026_11_05_000005_create_authentication_flows.php`
- `routes/api.php`, `config/auth_flows.php`, `config/services.php`

### Admin student APIs
`GET /api/v1/admin/students`, `GET /api/v1/admin/students/{user}`, `PATCH /api/v1/admin/students/{user}/status`, `POST /api/v1/admin/students/{user}/revoke-sessions` with role checks and audit logs.

### Account deletion request and consent
`POST /api/v1/auth/account/deletion-request` requires fresh password and explicit confirmation, records request and immediately revokes sessions. Back-office physical deletion/legally mandatory retention is not implemented until account lifecycle policies are approved. The user's `terms_and_privacy` acceptance is persisted with document version.
