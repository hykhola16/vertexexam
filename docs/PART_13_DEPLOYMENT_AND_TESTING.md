# Part 13 — Local Staging Deployment and Verification

## Requirements

PHP 8.2+ suitable for Laravel 12, Composer, MySQL, Node 20+ for JS syntax checks, Python 3.11+ for source tests. Browser tests additionally require `playwright` and installed Chromium. Verify exact versions against `backend/composer.json` and locked dependencies.

## Backend staging (run inside `backend/`)

1. `composer install --no-interaction --prefer-dist` (install dependencies; do not include test credentials in ZIP).
2. Copy `.env.example` to `.env` and configure APP_KEY, APP_URL, SQL DB, mail/MSG91 credentials through secure env vars, queue and production HTTPS/CORS. No secrets in frontend assets.
3. `php artisan key:generate` on a new setup only. **Never rotate the key of an existing running site without a data-decryption migration plan.**
4. `php artisan migrate --force`, `php artisan db:seed --class=RolePermissionSeeder`, `php artisan optimize:clear`.
5. `python3 ../scripts/sync_part13_web.py` from the root of this repository if site files were edited, then configure Nginx/Apache document root to `backend/public`.
6. `php artisan route:list --path=api/v1` and `php artisan route:list --path=student`.
7. On staging run `php artisan test --filter=StudentWebPart13Test` and the inherited API/security suite.
8. Configure HTTPS, queue workers and Laravel scheduler according to Part 02 deployment docs; never expose `.env`, private question assets or storage directly.
9. Open `https://your-staging-domain/` (public), `/student` (private SPA), `/admin.html` (staff). Verify CSS/JS via browser devtools, check published exam catalog and real OTP login.

## Portable regression commands (repository root)

- `python3 -m unittest discover -s tests -p 'test_*.py' -q`
- `php -d zend.assertions=1 -d assert.exception=1 tests/contract_admin_v2.php`
- `find backend -type f -name '*.php' -print0 | xargs -0 -n1 php -l`
- `find web/assets -type f -name '*.js' -print0 | xargs -0 -n1 node --check`
- `python3 tests/browser/test_part13_student.py`
- `python3 tests/browser/test_part13_extended.py`
- `python3 tests/browser/test_part13_public.py`

The last three Browser scripts use inline **mock REST replies** due to container network restrictions; they are *not* an acceptable substitute for a real authenticated Laravel/MySQL E2E run.

## Rollback

Maintain snapshot of the previous `backend/public` and database backup. Revert frontend deployment and run backward-compatible migrations; do not blindly roll back production data migrations holding real student inquiries/notifications. Compare sha256 manifest before deployment.
