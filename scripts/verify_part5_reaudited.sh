#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
php backend/tests/contract_questionbank.php
php backend/tests/contract_questionbank_hardening.php
python3 scripts/verify_part5.py
python3 scripts/audit_part05_revised.py
python3 -m unittest discover -s tests -v
node --check web/assets/question-bank.js
