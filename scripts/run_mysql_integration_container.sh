#!/usr/bin/env bash
set -Eeuo pipefail
cd /var/www/html
AUDIT_DIR="${AIVISIORY_AUDIT_DIR:-verification/v465}"
case "$AUDIT_DIR" in verification/*) ;; *) echo 'AIVISIORY_AUDIT_DIR must stay under verification/' >&2; exit 2 ;; esac
mkdir -p "$AUDIT_DIR"

php -r 'exit(extension_loaded("pdo_mysql") && extension_loaded("dom") && extension_loaded("mbstring") ? 0 : 1);'
env -u AIVISIORY_DSN -u AIVISIORY_DB_USER -u AIVISIORY_DB_PASSWORD python3 scripts/run_php_unit_with_environment_report.py
env -u AIVISIORY_DSN -u AIVISIORY_DB_USER -u AIVISIORY_DB_PASSWORD python3 scripts/offline_gate_v453.py
php scripts/migrate.php --plan
php scripts/mysql_only_gate_v176.php
python3 scripts/integration_gate_v453.py
