# MSG91 WhatsApp OTP Integration — Verified Reference

Provider docs as of 2026-11-05: https://docs.msg91.com/en/whatsapp/template-bulk

Endpoint: `POST https://control.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/`.
Authorization: `authkey` HTTP header; `accept: application/json`.
Payload: `integrated_number`, `content_type=template`, `payload.type=template`, template name/language and `to_and_components`. This is **not** MSG91 SMS SendOTP API.

Vertex Exam supports the account-specific template schema supplied for the approved OTP templates:

- namespace via `MSG91_TEMPLATE_NAMESPACE` / encrypted Admin Integration Settings;
- OTP body variable via `MSG91_OTP_COMPONENT` (normally `body_1`);
- optional dynamic URL button via `MSG91_OTP_BUTTON_ENABLED` and `MSG91_OTP_BUTTON_COMPONENT` (normally `button_1`);
- separate Registration, Login, Password Reset and GSM Verification template names.

The payload includes `messaging_product=whatsapp`. When the URL button is enabled, the same six-digit code is supplied to the body and URL-button variables. Disable the button setting for an approved template family that has no dynamic URL button.

No real key or live delivery response is included in source. Admin → Integrations → WhatsApp OTP can save masked credentials/settings and send a controlled, non-login test code to the verified Admin mobile for each of the four templates. Production acceptance still requires provider delivery-report verification.

Security: set keys in server `.env` or encrypted Admin Settings. Never expose in Android Kotlin, browser JS, source control, client logs, web errors or test fixtures shipped as live configuration. `accepted` only means API queued the request.
