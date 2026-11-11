# MSG91 WhatsApp OTP Integration — Verified Reference

Provider docs as of 2026-11-05: https://docs.msg91.com/en/whatsapp/template-bulk

Endpoint: `POST https://control.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk`.
Authorization: `authkey` HTTP header; `accept: application/json`.
Payload: `integrated_number`, `content_type=template`, `payload.type=template`, template name/language and `to_and_components`. This is **not** MSG91 SMS SendOTP API.

`MSG91_OTP_COMPONENT=body_1` assumes an approved AUTHENTICATION template with exactly one BODY variable. If provider's approved template has a URL verification/Copy Code button or a different component structure, update adapter only after obtaining its actual Template schema. Do **not** invent a `button_1` URL parameter.

No real key, integrated number, template ID or live delivery response is included in this source. Integration can be tested with Laravel Http::fake but production acceptance requires live approved template tests and provider delivery-report verification.

Security: set keys in server `.env` or encrypted Admin Settings. Never expose in Android Kotlin, browser JS, source control, client logs, web errors or test fixtures shipped as live configuration. `accepted` only means API queued the request.
