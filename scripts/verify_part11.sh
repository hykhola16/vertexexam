#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
find "$ROOT/backend" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
php "$ROOT/backend/tests/contract_recovery.php"
php "$ROOT/backend/tests/contract_recovery_lineage.php"
php "$ROOT/backend/tests/contract_recovery_deep_audit.php"
php "$ROOT/backend/tests/contract_recovery_revision_audit.php"
php "$ROOT/backend/tests/contract_practice.php"
php "$ROOT/backend/tests/contract_practice_reaudit.php"
python -m unittest discover -s "$ROOT/tests" -p 'test_*.py' -q
for js in "$ROOT/web/assets"/*.js; do node --check "$js" >/dev/null; done
printf 'PASS Part 11 portable checks; MYSQL/PHPUNIT STILL REQUIRED\n'
