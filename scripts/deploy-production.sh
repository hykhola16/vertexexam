#!/usr/bin/env bash
set -Eeuo pipefail

# Safe production deployment helper for VertexExam.
# This script does not fetch secrets, delete releases, or remove backups.
# Run it only after a verified pre-deploy backup and with rollback steps ready.

: "${APP_DIR:?Set APP_DIR to the release directory, for example /var/www/vertexexam/current}"

ENABLE_MAINTENANCE="${ENABLE_MAINTENANCE:-0}"
RUN_FRONTEND_BUILD="${RUN_FRONTEND_BUILD:-1}"
RESTART_REVERB="${RESTART_REVERB:-0}"
HEALTH_URL="${HEALTH_URL:-}"

cd "${APP_DIR}"

cleanup() {
  if [[ "${ENABLE_MAINTENANCE}" == "1" ]]; then
    php artisan up || true
  fi
}

trap cleanup EXIT

if [[ "${ENABLE_MAINTENANCE}" == "1" ]]; then
  php artisan down --retry=60
fi

composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

if [[ "${RUN_FRONTEND_BUILD}" == "1" ]]; then
  npm ci
  npm run build
fi

php artisan migrate --force
php artisan ops:validate-schema --strict
php artisan optimize
php artisan queue:restart

if [[ "${RESTART_REVERB}" == "1" ]]; then
  php artisan reverb:restart || true
fi

if [[ -z "${HEALTH_URL}" ]]; then
  APP_URL="$(php artisan tinker --execute="echo rtrim((string) config('app.url'), '/');" | tail -n 1)"
  HEALTH_URL="${APP_URL}/up"
fi

curl --fail --silent --show-error "${HEALTH_URL}"
php artisan ops:validate-production --smoke --strict

if [[ "${ENABLE_MAINTENANCE}" == "1" ]]; then
  php artisan up
fi
