#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
php backend/tests/contract_practice.php
php backend/tests/contract_practice_reaudit.php
python -m unittest discover -s tests -p 'test_*.py'
find backend -type f -name '*.php' -print0 | while IFS= read -r -d '' f; do php -l "$f" >/dev/null; done
node --check web/assets/practice-center.js
node --check web/assets/practice-admin.js
printf 'Portable PHP, regression, PHP syntax and JS syntax checks passed.
'
