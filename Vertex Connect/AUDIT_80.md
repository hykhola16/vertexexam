# Vertex Connect 0.6 — re-audit of prior 80 findings

This report maps each original finding to the actual revised source. No live provider, MySQL or Android device testing occurred. No finding is production-certified. The prior 0.5 ZIP is unchanged.

| Status | Count |
|---|---:|
| Regression-tested (local/mock only) | 4 |
| Source implemented; integration unverified | 26 |
| Partial fix / remaining gap | 22 |
| Open / not implemented | 22 |
| External verification blocked | 6 |

| Original finding | Status | Evidence / remaining gap |
|---:|---|---|
| 01 | V | Number API source exists; synthetic parser only, live response unverified. |
| 02 | I | console.php schedules metadata hourly and history every 30 minutes. |
| 03 | I | Hourly metadata refresh imports approved templates. |
| 04 | P | 500-result ceiling fails safely, provider pagination remains unverified. |
| 05 | O | Dynamic URL CTA templates remain blocked; special payload still needed. |
| 06 | I | Per-recipient body/header text variables in Android and send route; media/special variables excluded. |
| 07 | I | Hourly sync filters by approved status; stale-window/live provider checks remain. |
| 08 | I | Header/footer and basic variable rendering stored and displayed. |
| 09 | P | Health summary shows recent runs; continuous independent connectivity monitoring absent. |
| 10 | T | vcSyncList regression tests non-empty alternate envelope when data empty. |
| 11 | V | Required custom header still needs MSG91 live verification; no insecure bypass. |
| 12 | I | Missing IDs/timestamps now leave retry/dead encrypted event instead of silent drop. |
| 13 | I | Raw payload retained with retry and reconciliation; impossible provider payloads need mapping. |
| 14 | I | vc_events stores encrypted failed payloads without expiry. |
| 15 | I | Backoff, retry, dead state and admin requeue; transaction tests pending. |
| 16 | I | Durable event processing with scheduled drain; not Laravel queue worker. |
| 17 | P | Request ID, client CRQID and provider ID correlation, chat locks and merging added; true concurrency test pending; unmatched IDs still possible. |
| 18 | P | Monotonic rank and chat lock added; rank tested, actual concurrent DB race unverified. |
| 19 | P | Scheduled recent logs reconciliation; ambiguous sends not automatically retried; unknown without provider correlation remains. |
| 20 | I | failure_reason stores callback / rejected response reasons. |
| 21 | P | reply_to stored; quoted message/button context UI and full mapping incomplete. |
| 22 | P | Reconstruct known current template with values; missing historical revisions/language ambiguity can prevent exact replay. |
| 23 | I | Scheduled three-day rolling reconciliation without deleting history. |
| 24 | P | Reconcile every 30 minutes catches available omitted events; no guarantee beyond provider retention. |
| 25 | P | Scheduled per-day cap 50k default, 100k max; truncation explicit, no documented cursor. |
| 26 | P | Scheduler processes reconciliation and event queue outside browser; manual import still synchronous read. |
| 27 | P | Idempotent per-day reruns and per-event backoff; no pagination checkpoint. |
| 28 | I | Composite sent_at,id pagination and chronological Android sorting. |
| 29 | I | Older imports ordered by message time; device UI verification pending. |
| 30 | O | Attachment binaries not archived; URL storage only. |
| 31 | P | Backup script and restore procedure supplied; no scheduled job installed, no DB restore test. |
| 32 | I | Combined inbox filters active authorized senders; old rows retained. |
| 33 | N/A | FCM intentionally excluded by user; native direct server monitor added instead. |
| 34 | P | Native notification channel, sound, vibration and chat tap source added; device/live testing pending. |
| 35 | P | Foreground service, boot receiver, reconnect/ACK and settings source added; OEM/Doze/device verification pending. |
| 36 | P | Foreground polling retained; separate 10-second HTTPS background feed plus optional low-latency worker. No WebSocket or guaranteed always-on push. |
| 37 | O | Room offline cache not implemented. |
| 38 | I | Android Keystore-encrypted token storage and sign-out clearing; device test pending. |
| 39 | O | Native PDF picker/upload missing. |
| 40 | O | Photo/video native upload missing. |
| 41 | O | Camera/gallery integration missing. |
| 42 | O | Voice messages missing. |
| 43 | P | Contacts remains a chat-derived view; separate contact book missing. |
| 44 | I | New conversation route and Android dialog; approved template required outside session. |
| 45 | P | Stable client UUID for same pending request in memory; durable offline outbox missing. |
| 46 | P | rememberSaveable draft and serialized selected chat; complete state restoration/device test pending. |
| 47 | O | Pixel comparison not run. |
| 48 | O | Exact custom font specification not completed. |
| 49 | O | Programmatically drawn wallpaper retained; reference exactness not proven. |
| 50 | I | Removed hardcoded Gram Shiksha Mission label; generic approved message header plus actual template header. |
| 51 | O | Media inline preview missing. |
| 52 | O | Dedicated adaptive tablet/foldable UI missing. |
| 53 | O | Dark mode missing. |
| 54 | V | No Android emulator/device screenshot available. |
| 55 | O | Automatic webhook registration not available in current source; manual setup retained. |
| 56 | P | Latest inbound/outbound receipt and event counts shown, not guaranteed connection status. |
| 57 | I | Last receipt timestamp in admin health. |
| 58 | I | Recent scheduled sync runs and outcome shown. |
| 59 | T | Admin live switch with environment master gate; mock UI tested, server behavior not integration-tested. |
| 60 | O | Dedicated test-send admin button missing. |
| 61 | P | Stored event generic error and sync summaries; detailed provider error dashboard missing. |
| 62 | P | Required parameter keys visible; fully automatic specialized forms not implemented. |
| 63 | T | Provider definitions locked in UI and protected on save; mock test confirms UI, DB test pending. |
| 64 | I | Named operator issue/revoke, expiry and sender permissions implemented; mock UI tested. |
| 65 | I | Named operator tokens by default; shared legacy fallback opt-in only. |
| 66 | P | Individual staff tokens, not username/password accounts. |
| 67 | I | Individual revoke endpoint and UI. |
| 68 | P | operator_id stored on local send; full audit trail of settings/access absent. |
| 69 | I | Sender-specific list/read/send authorization; MySQL integration test pending. |
| 70 | I | 1–90 day expiry enforced on each request. |
| 71 | I | Webhook rate limiting added; tune for actual campaign load. |
| 72 | P | Reliability helpers/console/migrations separated; route closures remain, not full service/controller refactor. |
| 73 | O | Laravel functional API suite not implemented; pure helper tests only. |
| 74 | V | No MySQL/PDO driver/Laravel installed; migrations and transactions not run. |
| 75 | O | Android unit test suite missing. |
| 76 | O | Android instrumentation tests missing. |
| 77 | V | No live MSG91 credentials/callbacks tested. |
| 78 | P | Existing repo wrapper build command documented; standalone wrapper absent. |
| 79 | V | No Gradle/Android SDK; APK not compiled/signed. |
| 80 | T | Installer supports backed-up explicit upgrade, conflict refusal and idempotency; local temporary-repo test passed. |

## New risks discovered in re-audit

- The provider may not echo `crqid` for every endpoint. Uncorrelated events still require review; no automatic resend of ambiguous messages. A provider request ID may not be one-to-one across all campaign events; validate uniqueness before trusting merges.
- Scheduled reconciliation is bounded by provider retention, record limit, execution time and available queue throughput. Cron must be configured and monitored.
- The existing Laravel application and Android toolchain were not available, so all SQL/middleware/Compose changes need integration builds. PHP lint and browser mocks do not establish live correctness.
- Operator permissions are sender-level, not separate assigned-chat access; read state is shared across operators.
- Encrypted raw payload and media URLs may contain personal data. Limit database access, protect backups and set a documented retention/deletion policy.
- The metadata refresh and manual settings save can race; operationally avoid editing while sync runs until transactional version checking is added.
- Keep server master live-send switch OFF until actual acceptance testing.

See tests/results.txt for executed checks.


0.7 focused update: prior totals are 0.6 baseline only; findings 33–36 have changed as marked above. No APK or live testing. See tests/notification_results.txt for actual 0.7 checks.
