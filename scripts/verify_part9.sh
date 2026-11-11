#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
echo 'Part 09: PHP syntax across backend app, routes, database and tests'
count=0
while IFS= read -r -d '' file; do php -l "$file" >/dev/null; count=$((count+1)); done < <(find backend/app backend/database backend/routes backend/tests backend/tools -type f -name '*.php' -print0)
echo "PHP syntax files passed: $count"
node --check web/assets/weakness-admin.js
php backend/tools/verify_weakness_v2.php
php tests/part08_portable_results.php
python -m unittest discover -s tests -p 'test_*.py' -q
python tests/browser/part09_weakness_admin.py
echo 'Part 09 portable/static/browser suite passed. MySQL PHPUnit tests require real DB CI.'
