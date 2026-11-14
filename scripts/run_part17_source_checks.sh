#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
# A release ZIP does not necessarily include an empty reports/ directory.
mkdir -p reports
python3 -m unittest discover -s tests -p 'test_*.py' -q
find backend -name '*.php' -type f -print0 | xargs -0 -n1 php -l > reports/PART17_PHP_SYNTAX.txt
find web -name '*.js' -type f -print0 | xargs -0 -n1 node --check
find backend/public -name '*.js' -type f -print0 | xargs -0 -n1 node --check
python3 scripts/part17_public_links.py > reports/PART17_PUBLIC_LINKS.json
python3 scripts/part17_release_preflight.py --mode source --json reports/PART17_SOURCE_PREFLIGHT.json
set +e
python3 scripts/part17_release_preflight.py --mode production --json reports/PART17_PRODUCTION_GATE.json
status=$?
set -e
if [ "$status" -ne 2 ]; then echo "Production gate must be NO_GO without reviewed evidence"; exit 1; fi
printf 'Source checks passed. Production status: NO_GO until independent evidence and approval.\n'
