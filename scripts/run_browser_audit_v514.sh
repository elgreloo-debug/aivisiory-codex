#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
compose=(docker compose -p aivisiory-dev --env-file .local/cloud-test.env -f infra/compose.cloud.yml)
cleanup(){ "${compose[@]}" stop browser >/dev/null; "${compose[@]}" rm -f browser >/dev/null; }
trap cleanup EXIT
"${compose[@]}" up -d browser
"${compose[@]}" exec -T browser python3 tests/browser_security_v514.py
"${compose[@]}" exec -T browser python3 tests/browser_extended_v514.py
"${compose[@]}" -f infra/compose.browser-runner.yml run --rm runner python3 tests/browser_authenticated_v514.py
