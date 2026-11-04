#!/bin/bash
# MySQL sources non-executable init scripts. Keep shell options local.
(
set -Eeuo pipefail

: "${MYSQL_ROOT_PASSWORD:?missing disposable MySQL root password}"
: "${AIVISIORY_TEST_ADMIN_PASSWORD:?missing disposable integration-admin password}"
[[ "$AIVISIORY_TEST_ADMIN_PASSWORD" =~ ^[a-fA-F0-9]{32,128}$ ]] || { echo 'integration-admin password must be generated hex' >&2; exit 1; }

MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql --protocol=SOCKET -u root <<SQL
CREATE USER 'aivisiory_test_admin'@'%' IDENTIFIED BY '${AIVISIORY_TEST_ADMIN_PASSWORD}';
GRANT ALL PRIVILEGES ON aivisiory_integration_test.* TO 'aivisiory_test_admin'@'%';
GRANT ALL PRIVILEGES ON aivisiory_integration_restore_test.* TO 'aivisiory_test_admin'@'%';
GRANT ALL PRIVILEGES ON \`aivisiory\_restore\_%\`.* TO 'aivisiory_test_admin'@'%';
GRANT CREATE, DROP ON *.* TO 'aivisiory_test_admin'@'%';
SQL

)
