# VertexExam — Phase 8 Integration Settings (Admin)

## Scope and status
This update starts from the fixed Parts 1–6 source. Phase 7 (overall Admin UI/UX overhaul) was separately planned but **not implemented** in this update; only the new Phase 8 integration workspace was added.

In scope: SMTP, Cashfree Sandbox/Production, MSG91 WhatsApp authentication and approved utility template settings, webhook verification and retry, masked activity/health/audit. No Firebase/FCM, Google Login, ordinary SMS or OneSignal is added.

## Install safely on Windows XAMPP / staging
1. Stop web/queue processes and BACK UP both current project and MySQL database (and stored uploads); do not overwrite the existing `.env` or APP_KEY.
2. Extract the project ZIP to a separate folder. Review and copy source changes into your existing project; never replace the production `.env` with a sample file.
3. From `backend`, install the locked Composer dependencies (`composer install`); then execute `php artisan migrate --force` and `php artisan db:seed --class=RolePermissionSeeder --force` with a controlled administrator maintenance window. These commands change database schema and permissions and must be tested against staging first.
4. Run `php artisan optimize:clear`; restart PHP workers and existing queues (`php artisan queue:restart`). `otp` and `billing` queues must have active workers for email/WhatsApp and event retries. Suggested supervised command in local development: `php artisan queue:work --queue=otp,billing,default --tries=3` (use a process manager in production).
5. Open unified Admin Console (`/admin`) → **Integration Settings**. Only Super Admin has the new `integrations.manage` permission by default; `system_operator` is read-only.
6. All saved secrets use the app's existing encrypted `system_settings` storage. Do not rotate `APP_KEY` without an explicit re-encryption/migration plan. Existing `.env` credentials continue as fallback until managed settings override them.

## SMTP
Set SMTP Enabled, Host, Port, Encryption, Username, Password, Sender Email, Sender Name. Use real, verified provider values. `smtp` uses SMTP with negotiated TLS as supported by server; `smtps` uses implicit TLS. Save each field, then **Send Test Email**, which is restricted to the logged-in Admin's verified email. “Accepted” means Laravel's SMTP send returned successfully—not an inbox delivery receipt. Existing `.env` mail behavior remains until an explicit managed SMTP toggle is saved.

## Cashfree
Set Sandbox credentials first, verify an existing `vx_...` / `gsm_...` test order with a **read-only** provider lookup, then set separate Production Client ID, Secret and Webhook Signature Secret. A switch to Production requires all three and explicit confirmation. Do NOT change to Production before running payment and refund scenarios on staging.

The server's original webhook handler continues to verify `x-webhook-timestamp` and `x-webhook-signature` against `timestamp + raw rawBody`. The public callback is `/api/v1/webhooks/cashfree`. Existing idempotent event storage, provider-order reconciliation and billing queue are retained. The Admin retry control re-queues only failed Cashfree or GSM Cashfree events; it never directly adds Premium access. Do not paste production webhook bodies or secrets into logs.

## MSG91 WhatsApp OTP and utility messages
Connect a WhatsApp Business number, configure `Auth Key`, Integrated Number (with country code), exact approved Template Names for Registration/Login/Password Reset/GSM and the matching language and body component (often `body_1`). You may adjust WhatsApp OTP expiry (120–900 seconds) and resend cooldown (60–600 seconds). Invalid values are blocked by server validation.

For transactional **utility** messages, save an approved Utility Template name and component, then explicitly enable the utility service. The admin test sends only to the logged-in Admin's **phone-verified** phone following explicit opt-in confirmation. The provider utility service requires a caller-supplied opt-in confirmation and an approved template; it does not include an unrestricted mass-messaging UI. Integrate automated notification triggers only after the relevant consent record and event policy are validated.

The provider may accept a request before it is sent/delivered. Recent outbound message request IDs can be checked against MSG91's WhatsApp report endpoint; the report only spans the provider's permitted recent date range (typically 3 days). The integration never claims delivery based solely on an API 200 response. Delivery failures are shown as redacted error categories, without phone number, message text or OTP.

## Provider health, security, and audit
- A “configured” status indicates the server has required credentials; not proof of a successful network connection or template approval.
- Last test activity, failed test/delivery counts in the last 24 hours and alerts (three or more failures) are shown in Health.
- `integration_activity_logs` stores only provider/action/status, a recipient HMAC (not a phone/email), provider request reference, safe error category and timestamp.
- Credentials are version-checked, encrypted at rest, returned to the browser as `null`, and changes are recorded in the existing `audit_logs` table.
- Admin provider tests and failure retries are rate-limited and require the dedicated `integrations.manage` permission.
- Test connection endpoints are permitted to contact external SMTP/MSG91/Cashfree only when explicitly clicked by an authorized Admin.

## Testing and release limitations
Source syntax, pure-PHP registry, Python source regression, and simulated Chromium UI checks are available. Running Laravel Feature tests requires Composer `vendor/`, configured MySQL/SQLite, APP_KEY and queue environment. Live Cashfree credentials, real provider webhooks, MSG91 approved templates and actual WhatsApp deliveries were NOT tested in this artifact environment. Do not label this ZIP production-certified until staging tests pass.

Provider reference docs:
- https://docs.msg91.com/en/whatsapp/template-bulk
- https://docs.msg91.com/en/whatsapp/whatsapp-logs
- https://www.cashfree.com/devstudio/preview/pg/tools/webhookVerification
