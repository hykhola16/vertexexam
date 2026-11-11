# Security, environments, deployment & privacy

## Environments

- Local: developer-specific `.env`, no production credentials.
- CI: ephemeral database, dummy OTP/MSG91 transport, blocked outbound messages.
- Staging: isolated API domain and test credentials, reversible migrations, load tests.
- Production: TLS, secret manager/encrypted runtime config, WAF/rate limits where appropriate, backups, intrusion monitoring, sanitized logs.

## User information

Normalize to Indian +91 E.164, verify account number ownership through purpose-specific challenge, retain minimum information needed. Never log raw passwords, OTP, full mobile numbers or bearer token. Support deletion/export/retention rules. Restrict admin impersonation and monitor its use. SMS/WhatsApp/FCM providers can see needed delivery information, governed by applicable disclosures and consents.

## Exam integrity

Server authoritative timer/deadline, scoring/answer key, immutable mock question snapshots, idempotent attempt/submission APIs. Do not expose correct choice before mock submitted. Off-line answer buffer must encrypt local sensitive content as appropriate and resolve last revision with server; no local guessed result is final.

## Payment integrity

Play Billing purchase tokens and server verification, signed Cashfree webhook, duplicate/out-of-order notification handling, entitlement grant/revocation reason codes, reliable reconciliation, audit logging. India alternative billing may require eligibility/enrollment/reporting; do NOT assume it is permitted without current compliance check.

## Secret rotation

`MSG91_AUTH_KEY`, sender/template IDs (IDs not secret but sensitive configuration), DB password, APP_KEY, payment secrets, FCM keys never bundled in ZIP. UI shows masked values, permissions and audit; rotating Laravel APP_KEY requires planned migration of encrypted legacy fields.

## CI and release

1. Static source conventions and secrets scan.
2. JSON/manifest, Android unit/instrumented and Laravel feature/migration tests.
3. Screenshot, responsive and accessible UI tests.
4. Security/performance/queue rollback drills.
5. Signed release AAB with `applicationId in.vertexexam.app`, `versionName 2.0.15`, `versionCode 36`; verify Play Console existing package and signing identity before publishing.
6. Staged rollout, monitoring and rollback plan. New code cannot be called "production-ready" without passing tests on real target environment.

## Source policy

Use approved logo source. The user-uploaded original 25 PNG design screenshots are now included as a verified archive and 25 extracted images; their filenames, dimensions and SHA-256 checksums are in the asset manifest. They remain design references, not runtime UI widgets. Avoid copying stock/person photographic assets from other projects or personal uploads without rights.
