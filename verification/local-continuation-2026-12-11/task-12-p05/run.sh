set -euo pipefail
d="$1"
trap 'docker rm -f aivisiory-dec15-task12-php aivisiory-dec15-task12-db >/dev/null' EXIT
export MYSQL_ROOT_PASSWORD=$(python3 -c 'import secrets;print(secrets.token_hex(18))')
export MYSQL_USER=pilot MYSQL_PASSWORD="$MYSQL_ROOT_PASSWORD" AIVISIORY_DB_USER=pilot AIVISIORY_DB_PASSWORD="$MYSQL_ROOT_PASSWORD" AIVISIORY_DISPOSABLE_DB=YES
export AIVISIORY_DSN='mysql:host=127.0.0.1;port=3309;dbname=aivisiory_integration_test;charset=utf8mb4'
docker run -d --name aivisiory-dec15-task12-db --tmpfs /var/lib/mysql --network host -e MYSQL_ROOT_PASSWORD -e MYSQL_USER -e MYSQL_PASSWORD -e MYSQL_DATABASE=aivisiory_integration_test mysql:8.4 --port=3309 --bind-address=127.0.0.1 >/dev/null
docker run -d --name aivisiory-dec15-task12-php --network host --user "$(id -u):$(id -g)" -v /workspace:/workspace -w "$PWD" aivisiory-dev:php83 sleep 900 >/dev/null
runphp(){ docker exec -e AIVISIORY_ENV=test -e AIVISIORY_ENABLE_MOCK_WORKFLOW=YES -e AIVISIORY_DSN -e AIVISIORY_DB_USER -e AIVISIORY_DB_PASSWORD -e AIVISIORY_DISPOSABLE_DB -e PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/workspace/work/aivisiory-checks/bin aivisiory-dec15-task12-php php "$@"; }
ready=no
for ((i=0;i<45;i++)); do if runphp -r 'require "src/Db.php"; try {AIVisiory\Infrastructure\Db::connect();} catch(Throwable $e){exit(1);}'; then ready=yes; break; fi; sleep 1; done
test "$ready" = yes
runphp scripts/migrate.php --apply >"$d/migrations.log"
runphp -l "$d/fixture.php"
for case in decline_protocol_http_20261117 decline_queue_input_limits decline_acl_mysql_20261120 pilot_security_review_20261116; do
 runphp -d zend.assertions=1 "tests/integration/$case.php" > "$d/$case.json"
done
export AIV_TASK12_DIR="$d"
python3 "$d/browser.py" | tee "$d/browser.jsonl"
