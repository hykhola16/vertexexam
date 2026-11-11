#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
python3 scripts/verify_part1.py
python3 -m unittest discover -s tests -v
php backend/tests/contract_smoke.php
python3 scripts/browser_smoke.py
find backend -name '*.php' -type f -print0 | xargs -0 -n1 php -l > reports/php_lint.txt
printf 'Part 01 static/contract/browser checks complete. See reports/.\n'
