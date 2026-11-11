# Part 02 — Deliverable & Test Traceability

| Module | Source | Test | Gate |
|---|---|---|---|
| Identity tables | `backend/database/migrations/2026_11_05_000000_*` | `SystemEndpointsTest`, fresh migrate | MySQL and SQLite |
| RBAC | `backend/app/Models/{Role,Permission,User}.php`, `RequirePermission` | `SystemEndpointsTest` | Guest 401, student 403, super admin permitted |
| Settings | `SystemSettings`, `SettingsRegistry`, allowlist | `SettingsSecurityTest` | Ciphertext only, secret masked, stale version refused |
| Audit | `AuditWriter` | `AuditWriterTest`, `SettingsSecurityTest` | Sensitive metadata redacted |
| Media | `MediaController`, `MediaAsset` | `MediaPrivacyTest` | Private disk, MIME, role protection |
| Health | `HealthController`, `VersionController`, `ReadinessController` | `SystemEndpointsTest` | public safe / private detailed |
| Queue | `QueueHeartbeatJob`, `routes/console.php` | `QueueFoundationTest`, worker probe | Dispatch & process |
| MySQL snapshots | `backend/tools/db_snapshot.py` | `tests/test_part2_source.py` + staging drill | integrity + guarded restore |
| Adaptive UI Part 01 preserved | `android/`, `web/` | Part 01 checks | no regression |
| 25 PNG references | `manifests/screen_registry.json` | Part 01 checks | source bytes missing — known blocker |

**Static checks ≠ end-to-end tests.** If vendor, MySQL or Redis is unavailable, retain the unverified status even when PHP syntax and Python tests pass.
