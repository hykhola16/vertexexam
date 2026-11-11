#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
bash scripts/verify_part7.sh
php backend/tests/contract_attempts_deep_audit.php
python3 scripts/verify_part7_reaudited.py
if python3 -c 'import playwright' >/dev/null 2>&1; then
  if command -v chromium >/dev/null 2>&1 || command -v chromium-browser >/dev/null 2>&1 || [ -n "${PLAYWRIGHT_BROWSERS_PATH:-}" ]; then
    python3 tests/browser/part07_player_interaction.py
  else
    echo 'BROWSER GATE NOT RUN: install Chromium/Playwright browser before release.'
  fi
else
  echo 'BROWSER GATE NOT RUN: install Playwright before release.'
fi
