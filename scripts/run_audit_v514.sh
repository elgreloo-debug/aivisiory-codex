#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p verification/v514
# Existing source, MySQL volume and current local test credentials are retained.
docker compose -p aivisiory-dev --env-file .local/cloud-test.env -f infra/compose.cloud.yml run --rm runner python3 scripts/run_regression_v514.py
