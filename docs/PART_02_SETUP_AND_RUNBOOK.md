# Part 02 — Setup, operations and acceptance

## Prerequisites

- PHP 8.2+ (recommended PHP 8.3/8.4 compatible with Laravel 12); enable `pdo_mysql`, `pdo_sqlite`, `mbstring`, `fileinfo`, `openssl`, `ctype`, `curl`, `xml`, `dom`, `tokenizer`, `zip`. `php -m` checks enabled extensions.
- Composer 2 and an internet connection for `composer install`, MySQL 8.0+/MariaDB compatible; Redis 7 optional for local but strongly recommended production. No credentials in git.
- Run from `backend/`. Backend PHP source is Laravel **app code**, not a vendored framework download. Vendor dependencies must be installed.
- Production `APP_DEBUG=false`, TLS, secure session cookies, private storage, non-root database account, least privilege, encrypted offsite backups.

## Windows / XAMPP

1. Enable required extensions in `C:\\xampp\\php\\php.ini` (file names vary); restart shell/Apache; check `php -m` and `php --ini`.
2. Create MySQL database `vertexexam_v2` with `utf8mb4`. Create a dedicated DB user, grant it privileges only on this database; do not use XAMPP `root` in production.
3. `cd backend`; `composer install`; `copy .env.example .env`; set `DB_*`; `php artisan key:generate`.
4. `php artisan migrate`; `php artisan db:seed --class=RolePermissionSeeder`; `php artisan route:list --path=api`; `php artisan test` (requires `pdo_sqlite`).
5. Run `php artisan serve`, `php artisan queue:work --queue=diagnostics,otp,default --tries=3 --timeout=60`, and `php artisan schedule:work` in **separate terminals**.
6. Test GET `http://127.0.0.1:8000/api/v1/system/health`; response should only have service/status and `meta.api_version`.

## Docker dev dependencies (Linux/macOS/Windows Docker Desktop)

1. Copy `backend/deploy/.env.docker.example` to `backend/deploy/.env.docker`, fill random strong passwords.
2. From project root run:
   `docker compose --env-file backend/deploy/.env.docker -f backend/deploy/compose.dev.yml up -d`
3. Set Laravel `DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=vertexexam_v2`, `DB_USERNAME=vertexexam_dev`, `DB_PASSWORD=<the-same-dev-password>`.
4. Local Redis is on `127.0.0.1:6379`. Add php `redis` extension and choose `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis` when desired. Without it use `CACHE_STORE=database`, `QUEUE_CONNECTION=database`.
5. This Docker Compose file runs **only local MySQL/Redis**, not PHP/Android or production infrastructure.

## Roles and first operator

Seeder only creates role definitions and permissions, **not accounts, passwords or tokens**. To create a local bootstrap admin:

```
php artisan db:seed --class=RolePermissionSeeder
php artisan vertex:admin:create 9876543210 "Initial Admin"
```

The command prompts for a password without echo, refuses duplicate phones, and creates no verified phone/session. **It is not a login mechanism.** End-user OTP and login arrive in Part 03. With a real authenticated token from Part 03, `auth:sanctum` + `permission:*` guard admin routes.

## Test endpoints

- `GET /api/v1/system/health` — public liveness, no DB/secret details.
- `GET /api/v1/system/version` — public safe API/Android release metadata.
- `GET /api/v1/admin/system/readiness` — authenticated + `system.read` only; DB/cache/private disk checks; workers/scheduler status is *observational*, not an automatic failure.
- `GET /api/v1/admin/settings` — authenticated + `settings.read`; secret values always null.
- `PUT /api/v1/admin/settings/{namespace}/{key}` — authenticated + `settings.write`; `value`, `expected_version` mandatory; strict allowlist, encrypted secret, optimistic conflict detection, audit.
- `GET /api/v1/admin/audit-logs` — authenticated + `audit.read` paginated.
- `POST /api/v1/admin/media` and `GET /api/v1/admin/media/{media}/download` — authenticated + `media.manage`; 5MB JPEG/PNG/WebP private files only; image content sniffed server-side.

## Workers / scheduler

`php artisan foundation:queue-probe` dispatches a diagnostic job (no live message). `php artisan queue:work --queue=diagnostics,otp,default --tries=3 --timeout=60`; `php artisan schedule:list`, `php artisan schedule:run` and `php artisan schedule:work` verify scheduling. In production configure a **supervised long-running queue worker** and cron `* * * * * php /path/backend/artisan schedule:run` under the app user. On deployments use `php artisan queue:restart`.

## MySQL snapshot utility — development/staging only

For local/staging, export `APP_ENV=local`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` to the shell (do not pass the password as an argument or commit it); ensure `mysqldump` and `mysql` are installed.

```
python backend/tools/db_snapshot.py backup
python backend/tools/db_snapshot.py verify --file /path/to/storage/app/private/backups/<db>-<stamp>.sql.gz
python backend/tools/db_snapshot.py restore --file /path/to/backups/<file>.sql.gz --confirm "RESTORE vertexexam_v2"
```

The utility checks SHA-256 and gzip integrity and requires exact confirmation. It refuses production because output is local **unencrypted** SQL. Real production backup requires managed encrypted offsite backups, scheduled retention, restore drill, role separation and approval. A successful backup is not proof of a successful restore; test in an isolated staging DB.

## Deployment gate

- `php -l` clean on all PHP source; `composer validate`; composer install with lockfile committed after trusted resolution; `php artisan route:list`; MySQL fresh migration+rollback; database seeder; PHPUnit SQLite AND MySQL tests; queue dispatch/run; scheduler heartbeat; private media upload; settings encryption; real backup+restore drill; security review; production APP_DEBUG=false.
- Do not run destructive `migrate:fresh` or local restore on a production database.
- Part 01 Android compile and 25-reference PNG import remain explicit blockers beyond Part 02 backend.

**Sanctum 4:** A tracked `personal_access_tokens` app migration is included. Do **not** also publish the Sanctum vendor migration, or duplicate tables may fail. Token default expiry is 120 minutes, configurable via `SANCTUM_EXPIRATION`; Part 03 must implement renew/refresh UX.
