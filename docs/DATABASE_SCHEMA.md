# Database Blueprint — normalized MySQL entities (Parts 02–15)

Part 01 includes **only** migration `system_settings` + `audit_logs`; other entities below are **future schema proposal**. Use unsigned BIGINT or UUID/ULID consistently by domain, foreign keys, indexes, soft deletion where appropriate. Use InnoDB transactions for attempt, payment and OTP state transitions.

## Authentication and identity (02/03)

| Table | Key fields | Security / indexes |
|---|---|---|
| `users` | id, name, phone_e164, phone_verified_at, nullable email, password hash, status | unique verified phone; unique nullable normalized verified email |
| `user_exams` | user_id, exam_id, priority | unique(user, exam) |
| `auth_challenges` | id, phone_e164, purpose, user_id nullable, otp_hash, expires_at, attempts, sent_at, consumed_at, status, idempotency_key | unique challenge id; indexes phone+purpose; encrypted sensitive metadata |
| `otp_deliveries` | challenge_id, provider, provider_request_id, accepted_at, delivered_at, failure_code, attempts | provider receipt/log redaction |
| `user_devices` | user_id, device fingerprint digest, last_seen_at, revoked_at | no raw hardware IDs or secret tokens |
| `personal_access_tokens` | Sanctum tokens | revoked/expiry policy |
| `roles`, `permissions`, `role_user` | RBAC | enforced on every admin API |
| `audit_logs` | actor id/type, action, entity, request id, metadata, created_at | included Part01; no secrets in metadata |
| `system_settings` | namespace, key, encrypted value, is_secret, version | included Part01; encryption in service layer later |

## Exam + question taxonomy (04/05)

| Table | Core intent |
|---|---|
| `exams` | exam name/code, state, language, publication/version |
| `subjects` | normalized subject catalog |
| `exam_subjects` | exam-to-subject mapping and weightage |
| `master_topics`, `category_topics`, `micro_concepts` | hierarchical concept graph |
| `concept_prerequisites` | from/to micro concept, dependency strength, no cycles |
| `exam_syllabus_versions` | effective timestamp and syllabus blueprint snapshot |
| `questions`, `question_options`, `question_translations` | question content/answer/explanation incl. bilingual |
| `question_concepts`, `question_exams` | many-to-many cross exam and multi-concept |
| `question_versions` | immutable corrected key/review version |
| `question_quality_flags`, `question_reports` | defects, user reports, review and resolution |
| `imports`, `import_items` | ingest jobs, mapping, preview, row errors |
| `media_assets` | owner, MIME, dimensions, checksums, storage references |

## Assessment (06/07/08)

| Table | Purpose |
|---|---|
| `mock_blueprints` | type, exam, time, marks, negative marking, set policy/version |
| `mocks`, `mock_questions` | publication/schedule; immutable question snapshot |
| `attempts` | student, mock, start, deadline, submit/expire state, server-grade version |
| `attempt_answers` | per question selection, marked, saved time, revision, first seen |
| `attempt_events` | append-only idempotent answer/save/submit trace; client sync audit |
| `results`, `result_subjects`, `result_topics` | authoritative score, timing, breakdown |
| `leaderboard_snapshots` | publish time, rank/percentile provenance |

## Learning (09/10/11)

| Table | Purpose |
|---|---|
| `evidence_events` | trusted question outcome, difficulty, time, answer switches, source, content version |
| `category_weakness_snapshots` | measured severity, confidence, coverage, behaviour, reason codes |
| `concept_mastery_snapshots` | verified vs estimated mastery; policy version |
| `question_exposures` | user+question+seen_count+last_seen, never_seen vs seen |
| `practice_sessions`, `practice_questions` | immutable adaptive allocations, answers, progress, completion |
| `recovery_attempts` | target concept, fresh questions, independent pass/fail/insufficient evidence |
| `revision_schedules`, `revision_events` | due interval and outcomes; retention confidence |
| `learning_policy_versions`, `recommendation_reasons` | config snapshots and explainability trace |

## Billing/GSM/communications/operations (12/15)

| Table | Purpose |
|---|---|
| `plans`, `subscriptions`, `entitlements` | plan grants, GSM free access, expirations, scoped feature flags |
| `orders`, `payments`, `payment_webhook_events`, `refunds` | external txn ids, provider/status/reconciliation, idempotency |
| `villages`, `gsm_registrations`, `gsm_payment_receipts`, `village_memberships` | village activation, eligibility, audited grants |
| `notification_templates`, `notification_messages`, `notification_preferences` | FCM, email, WhatsApp, delivery state and opt-outs |
| `support_tickets`, `account_deletion_requests` | support and privacy workflows |
| `backup_jobs`, `system_health_events` | recoverability/alerts |

## Non-negotiable constraints

- `attempts` have one authoritative deadline, unique attempt identity, immutable finalized score; `attempt_answers` unique(attempt_id, question_id); idempotency keys scoped to actor+action.
- Evidence should distinguish **seen/answered/correct** instead of treating a skipped exposure as practiced mastery; keep question/exam blueprint revisions to support regrading.
- Password and OTP secret are hashed; payment webhook bodies kept minimally and encrypted/retained by policy. Never store unredacted WhatsApp OTP or secret in audit metadata.
- Taxonomy relationships need integrity checks, no cyclic dependencies, no soft-deleted question appearing on newly published tests.
- Separate measured weakness from coverage and estimation confidence; never deduce reliable mastery with few items.
- Migrations only add tables in ownership scope of correct Part; replay on empty/test databases in CI.
