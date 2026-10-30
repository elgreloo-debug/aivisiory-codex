#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
: "${AIVISIORY_DSN:?Set disposable MySQL DSN}"
[[ "$AIVISIORY_DSN" == mysql:* ]] || { echo "MySQL DSN required" >&2; exit 2; }
[[ "${AIVISIORY_DISPOSABLE_DB:-}" == YES ]] || { echo "Set AIVISIORY_DISPOSABLE_DB=YES" >&2; exit 2; }
php scripts/assert_disposable_mysql_v228.php
php scripts/migrate.php --plan
php scripts/migrate.php --apply
php scripts/mysql_integration_smoke_v177.php
php scripts/mysql_wallet_tenant_v225.php
