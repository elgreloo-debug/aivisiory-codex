#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
compose=(docker compose -p aivisiory-dev --env-file .local/cloud-test.env -f infra/compose.cloud.yml)
owned=0
cleanup(){ if [[ "$owned" == 1 ]]; then "${compose[@]}" stop browser >/dev/null; "${compose[@]}" rm -f browser >/dev/null; fi; }
trap cleanup EXIT
if [[ -z "$("${compose[@]}" ps -q browser)" ]]; then owned=1; fi
"${compose[@]}" up -d browser
"${compose[@]}" exec -T browser python3 tests/browser_public_v515.py
"${compose[@]}" -f infra/compose.browser-runner.yml run --rm runner python3 tests/browser_authenticated_v515.py
