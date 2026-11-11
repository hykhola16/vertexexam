# Vertex Exam — Home and Student Address deployment notes

Use `web/index.html` and `web/assets/home/*` as the frontend source of truth. The Laravel served copies are `backend/public/index.html` and `backend/public/assets/home/*`. Other web pages and GSM `/gsm` source were not restyled by this patch.

`web/assets/student-address.js` and `.css` are shared copies of the authenticated Student Address workflow, synchronized to `backend/public/assets`. The backend API already provides `GET /api/v1/gsm/districts`, `GET /api/v1/gsm/blocks?district_id=…`, `GET /api/v1/gsm/villages?block_id=…`, `GET/POST /api/v1/auth/address`; `POST` creates an Admin-reviewed request if an address already exists. The new native profile workflow uses the same contracts. The response statuses checked by Android are `saved` (first address) and `pending_admin_approval` (change request).

All location selections must use verified backend-issued numeric IDs for Haryana; free-text Other State uses State and District. Admin-approved changes should reset address verification, never auto-grant GSM entitlements merely based on a selected village. Original app package ID and native build numbering remain unchanged.

**Do not treat source-only checks as production approval.** Run Android Gradle + device tests, Laravel/MySQL/queue E2E, and payment-provider sandbox tests in staging. The dashboard art and score are a clearly labeled illustration, not a user metric.
