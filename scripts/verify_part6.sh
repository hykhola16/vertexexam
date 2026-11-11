#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
python3 scripts/verify_part6.py
python3 scripts/verify_part5.py
python3 -m unittest discover -s tests -q
php backend/tests/contract_mocks.php
php backend/tests/contract_mocks_deep_audit.php
php backend/tests/contract_questionbank.php
php backend/tests/contract_questionbank_hardening.php
node --check web/assets/mock-admin.js
find backend -type f -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
printf 'SOURCE CHECKS PASSED. Laravel/MySQL/Gradle and real device builds remain external gates.\n'
