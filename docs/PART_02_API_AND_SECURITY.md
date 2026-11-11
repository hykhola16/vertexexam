# Part 02 — API & Security Specification

## Access matrix

| Route | Access | Rate limits |
|---|---|---|
| `GET api/v1/system/health` | Public minimal liveness | 60/min/IP |
| `GET api/v1/system/version` | Public release contract | 60/min/IP |
| `GET api/v1/admin/system/readiness` | `auth:sanctum`, `abilities:admin`, active account, `system.read` | admin limits |
| `GET api/v1/admin/settings` | `settings.read` | admin limits |
| `PUT api/v1/admin/settings/{namespace}/{key}` | `settings.write` | admin limits + version check |
| `GET api/v1/admin/audit-logs` | `audit.read` | admin limits |
| `POST api/v1/admin/media` | `media.manage` | admin limits + 5 MB cap |
| `GET api/v1/admin/media/{id}/download` | `media.manage` | admin limits |

No login/bypass routes in Part 02. No human bootstrap credentials are included. Tokens for runtime auth are issued only after Part 03 is implemented and tested.

## Settings threat model

1. Hardcoded PHP allowlist `config/setting_definitions.php`. Unknown namespace/key rejected with 422.
2. Secret values encrypted using Laravel Crypt, stored as JSON ciphertext, never in response or AuditLog metadata.
3. Non-secret values returned only to permissioned readers.
4. `expected_version` required on every update; changed value returns 422 and must be retried after reading the latest version.
5. AuditLog metadata recursively redacts sensitive keys. No plain credentials in JSON logs.
6. Encryption key (`APP_KEY`) must be backed up securely; loss means stored encrypted settings cannot be recovered. Production key rotation requires tested multi-key strategy and migration.
7. Settings application/reload strategy for actual MSG91 integration will be implemented in Part 03. Environment values are NOT automatically overridden by admin settings in this part.

## RBAC

- `super_admin` bypasses per-permission lookup **only for active accounts**.
- `system_operator` reads health/settings/audit and manages private media; no settings writes by default.
- `support`, `content_manager`, `finance`, `gsm_manager`, `test_manager` have least-privilege seeds for future modules.
- Role grants are seeded idempotently; production role updates must have audit/approval flows in Part 12.
- Never authorize based solely on hiding buttons in the Admin UI; server middleware is authoritative.

## Media upload

- Files are checked server-side for JPEG/PNG/WebP MIME; 5 MB default maximum; no SVG or executables.
- Stored under Laravel private `local` disk, random path, private retrieval with permission.
- Metadata includes SHA-256 for future deduplication/verification; not public URL.
- Image processing or active public CDN publishing is outside Part 02 and must re-check quality/security in Part 05/13.

## Rate limiting and request IDs

API replies carry an `X-Request-ID` UUID; malformed incoming IDs replaced. API exceptions are JSON. Do not log OTP/password/auth tokens. Public liveness intentionally does not check DB; protected readiness does. Do not expose internals to anonymous callers.

## Deferred

- Purpose-bound WhatsApp OTP messages, session issuance, account deletion/data export: Part 03.
- Advanced immutable audit log storage and SIEM alerting: Parts 12/16 hardening.
- Managed encrypted production backup/restore operations: Part 16 infrastructure deployment.

**Sanctum 4:** A tracked `personal_access_tokens` app migration is included. Do **not** also publish the Sanctum vendor migration, or duplicate tables may fail. Token default expiry is 120 minutes, configurable via `SANCTUM_EXPIRATION`; Part 03 must implement renew/refresh UX.
