#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
find backend -name '*.php' -print0 | xargs -0 -n1 php -l > /tmp/vertexexam-part08-php-lint.log
echo "PHP syntax files verified: $(wc -l < /tmp/vertexexam-part08-php-lint.log)"
php tests/part08_portable_results.php
node --check web/assets/result-admin.js
python3 scripts/verify_screen_reference_zip.py
python3 tests/browser/part08_results_admin.py
# Recheck earlier parts without re-running browser twice.
python3 scripts/verify_part7_reaudited.py
python3 scripts/verify_part7.py
python3 scripts/verify_part6.py
python3 scripts/verify_part5.py
printf 'Part 08 portable/static/browser checks: PASS. Laravel/MySQL runtime: NOT RUN.\n'
