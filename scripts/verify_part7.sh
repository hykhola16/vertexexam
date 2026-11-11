#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
echo '[1/5] inherited Parts 01-06 regression'
bash scripts/verify_part6.sh
echo '[2/5] Part 07 source and original 25 assets'
python3 scripts/verify_part7.py
echo '[3/5] Part 07 portable correctness/security assertions'
php backend/tests/contract_attempts.php
echo '[4/5] JS syntax and full PHP lint'
node --check web/assets/attempt-player-dev.js
find backend -type f -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
echo '[5/5] done — runtime MySQL/PHPUnit still requires Composer + DB'
