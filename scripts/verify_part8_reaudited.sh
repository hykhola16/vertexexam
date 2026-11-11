#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
echo 'Part 08 Deep-Audited: full inherited + new source checks'
bash scripts/verify_part8.sh
python3 -m unittest discover -s tests -p 'test_*.py'
php tests/part08_portable_results.php
for script in web/assets/*.js; do node --check "$script" >/dev/null; done
find backend -name '*.php' -print0 | xargs -0 -P4 -n1 php -l >/tmp/vertexexam-p8-revision-php-syntax.log
echo "PHP syntax files passed: $(wc -l </tmp/vertexexam-p8-revision-php-syntax.log)"
echo 'STATIC + PORTABLE + MOCKED BROWSER PASS; REAL MYSQL FEATURE TESTS ARE A SEPARATE GATE'
