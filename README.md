# VertexExam

VertexExam is a Laravel + Vite + React + Expo codebase for student onboarding, premium billing, mock/practice exams, job alerts, analytics, and alternative billing reporting.

## Architecture

- `app/` contains Laravel HTTP APIs, jobs, billing, monitoring, backup, and domain services.
- `resources/js/` contains the web shell, student web app modules, service clients, and Vite entrypoints.
- `mobile-app/` contains the Expo student app, offline answer sync engine, and Google Play / alternative billing integration.
- `routes/` contains web, API, auth, and scheduler route definitions.
- `tests/` contains Laravel feature/unit coverage plus non-production performance scripts.
- `deployment/` and `docs/production/` contain production worker topology, deploy order, monitoring expectations, and rollback guidance.

## Local setup

### Backend

1. `composer install`
2. `copy .env.example .env`
3. `php artisan key:generate`
4. Configure database, Redis, mail/WhatsApp, Cashfree, Google Play, and Reverb env vars.
5. `php artisan migrate`

### Web

1. `npm install`
2. `npm run dev`

### Mobile

1. `cd mobile-app`
2. `npm install`
3. `npm run validate:expo`
4. `npm start`

## Required services

- MySQL or PostgreSQL
- Redis for cache, sessions, queues, and queue-backed OTP delivery
- Persistent queue workers
- WhatsApp OTP provider and email fallback provider
- Cashfree
- Google Play Billing / alternative billing reporting
- Reverb or another supported realtime transport if live events are enabled

## Queue priorities

Production priority order should keep user-critical work first:

1. `otp`
2. `billing`
3. `high`
4. `default`
5. `analytics`
6. `notifications`

Additional domain-specific queues such as `notifications-web`, `notifications-mobile`, `ai-questions`, `moderation`, and `backups` should not block OTP delivery.

See [deployment/examples/supervisor/vertexexam-workers.conf](/C:/xampp/htdocs/vertexexamai/deployment/examples/supervisor/vertexexam-workers.conf) and [docs/production/worker-topology.md](/C:/xampp/htdocs/vertexexamai/docs/production/worker-topology.md).

## Scheduler, Redis, Reverb

- Scheduler must run continuously through Supervisor/systemd, not ad-hoc shell execution.
- Redis is the expected production store for cache, sessions, and queues.
- Reverb should be deployed as a separately supervised process when realtime flows are enabled.
- Shared hosting without persistent workers is not sufficient for the queued OTP design.

## OTP fallback state machine

```text
register v2 request
        ↓
registration verification row created
        ↓
otp queue job dispatched
        ↓
WhatsApp send attempt
        ↓
success → delivered/pending callback state
failure/timebox → email fallback attempt
        ↓
final state exposed by delivery-status endpoint
```

Rules:

- WhatsApp remains first.
- Email is fallback only after WhatsApp failure or timeout path.
- OTP values must never be logged or stored in provider payload mirrors.
- Duplicate resend/start requests must converge on a single verification state, not conflicting rows.

## Billing reconciliation

- Google Play remains the controlled purchase entrypoint where required by enrolled billing policy.
- Alternative billing intent creation, Cashfree payment completion, webhook verification, entitlement activation, and Google reporting stay decoupled through backend reconciliation.
- Alternative billing reports must be reconciled and submitted within 24 hours of authorization.
- Billing policy flow and product behavior are documented in backend billing services and monitored by scheduled reconciliation plus alerting.

## Deployment and rollback

Primary references:

- [scripts/deploy-production.sh](/C:/xampp/htdocs/vertexexamai/scripts/deploy-production.sh)
- [docs/production/deploy-runbook.md](/C:/xampp/htdocs/vertexexamai/docs/production/deploy-runbook.md)
- [docs/PRODUCTION_ENV_CHECKLIST.md](/C:/xampp/htdocs/vertexexamai/docs/PRODUCTION_ENV_CHECKLIST.md)

Expected production target:

```text
APP_ENV=production
APP_DEBUG=false
DB_CONNECTION=mysql or pgsql
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
HTTPS enabled
PHP OPcache enabled
```

Rollback must use the previous release artifact, prior dependency lockfiles, database backup/restore plan, and worker restart instructions from the deploy runbook. Do not run destructive rollback steps without a verified backup.

## Backup and restore

- Backup flows live in admin backup services and console commands.
- Store archives outside the deploy artifact path.
- Verify restore readiness before using any destructive restore action.
- Keep backup retention, checksum validation, and restore smoke checks documented per environment.

## Incident response

- Check `/up`, queue lag, failed jobs, OTP delivery failure rate, alternative billing report deadline status, API p95 latency, and DB slow query logs first.
- Use request IDs to correlate user-facing errors with backend logs.
- Redacted runtime error reporting must stay enabled.
- Escalate billing/reporting issues before the 24-hour reporting deadline is missed.

## Quality gates

### PHP

- `composer validate --strict --no-check-publish`
- `composer audit --locked --no-interaction`
- `composer lint:php`
- `composer format:check`
- `composer analyse`
- `php artisan test`

### Web

- `npm ci`
- `npm run test:unit`
- `npm run lint`
- `npm run build`

### Mobile

- `cd mobile-app`
- `npm ci`
- `npm test`
- `npm run lint`
- `npm run validate:expo`

### Secret scanning

- GitHub Actions runs Gitleaks on pushes and pull requests.

## Load and performance scripts

Non-production scripts live in [tests/performance/README.md](/C:/xampp/htdocs/vertexexamai/tests/performance/README.md). They cover:

- lightweight shell bootstrap timing
- 100-question mock start timing
- answer delta under latency
- concurrent duplicate start behavior
- queued OTP start plus delivery-status polling

Never run these against production without explicit approval.
