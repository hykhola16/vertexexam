#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
python3 "$ROOT/scripts/verify_part1.py"
python3 "$ROOT/scripts/verify_part2.py"
python3 -m unittest discover -s "$ROOT/tests" -v
php "$ROOT/backend/tests/contract_smoke.php"
node --check "$ROOT/web/assets/app.js"
if command -v composer >/dev/null && test -f "$ROOT/backend/vendor/autoload.php"; then
  (cd "$ROOT/backend" && php vendor/bin/phpunit --configuration phpunit.xml)
else
  echo 'SKIPPED (not passed): Laravel feature tests, composer/vendor unavailable.'
fi
