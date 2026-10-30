#!/usr/bin/env bash
set -euo pipefail
export AIVISIORY_AUDIT_DIR=audit/v275
cd "$(dirname "$0")/.."
python3 scripts/audit_v275.py
python3 tests/integration/http_capture_v273.py
php scripts/assert_disposable_mysql_v228.php
php scripts/migrate.php --apply
php scripts/migrate.php --apply
php scripts/mysql_integration_smoke_v177.php
php scripts/mysql_wallet_tenant_v225.php
export AIV_TEST_MYSQL_DSN="$AIVISIORY_DSN"
export AIV_TEST_MYSQL_USER="${AIVISIORY_DB_USER:-}"
export AIV_TEST_MYSQL_PASSWORD="${AIVISIORY_DB_PASSWORD:-}"
php tests/integration/wallet_mysql_v142.php
php tests/integration/wallet_reconciliation_mysql_v143.php
python3 tests/integration/wallet_concurrency_v268.py
python3 tests/integration/login_concurrency_v268.py
python3 tests/integration/http_auth_v268.py
python3 tests/integration/account_http_v269.py
python3 tests/integration/local_workflow_v270.py
python3 tests/integration/page_set_workflow_v275.py
# Queue test intentionally has a separate schema and explicit destructive opt-in.
if [[ "${AIV_TEST_ALLOW_DESTRUCTIVE:-}" == YES && -n "${AIV_TEST_DSN:-}" ]]; then
 php tests/integration/seo_queue_mysql_v81.php
else
 echo 'SKIP: queue integration requires separate aivisiory_test_* schema and AIV_TEST_ALLOW_DESTRUCTIVE=YES'
fi
if [[ "${AIV_TEST_ALLOW_DESTRUCTIVE:-}" == YES && -n "${AIV_TEST_UPGRADE_DSN:-}" ]]; then
 python3 tests/integration/account_upgrade_v269.py
 python3 tests/integration/local_upgrade_v270.py
 python3 tests/integration/network_upgrade_v274.py
 python3 tests/integration/page_set_upgrade_v275.py
else
 echo 'SKIP: upgrade test requires separate empty aivisiory_test_upgrade schema and AIV_TEST_UPGRADE_DSN'
fi
