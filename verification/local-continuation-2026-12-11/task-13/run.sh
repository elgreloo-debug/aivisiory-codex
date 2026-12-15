set -euo pipefail
d="$1"
trap 'docker rm -f aivisiory-dec15-ui13-php aivisiory-dec15-ui13-db >/dev/null' EXIT
export MYSQL_ROOT_PASSWORD=$(python3 -c 'import secrets;print(secrets.token_hex(18))')
export MYSQL_USER=pilot MYSQL_PASSWORD="$MYSQL_ROOT_PASSWORD" AIVISIORY_DB_USER=pilot AIVISIORY_DB_PASSWORD="$MYSQL_ROOT_PASSWORD" AIVISIORY_DISPOSABLE_DB=YES
export AIVISIORY_DSN='mysql:host=127.0.0.1;port=3309;dbname=aivisiory_integration_test;charset=utf8mb4'
docker run -d --name aivisiory-dec15-ui13-db --tmpfs /var/lib/mysql --network host -e MYSQL_ROOT_PASSWORD -e MYSQL_USER -e MYSQL_PASSWORD -e MYSQL_DATABASE=aivisiory_integration_test mysql:8.4 --port=3309 --bind-address=127.0.0.1 >/dev/null
docker run -d --name aivisiory-dec15-ui13-php --network host --user "$(id -u):$(id -g)" -v /workspace:/workspace -w "$PWD" -e AIVISIORY_DSN -e AIVISIORY_DB_USER -e AIVISIORY_DB_PASSWORD aivisiory-dev:php83 sleep 900 >/dev/null
runphp(){ docker exec -e AIVISIORY_ENV=test -e AIVISIORY_ENABLE_MOCK_WORKFLOW=YES -e AIVISIORY_DSN -e AIVISIORY_DB_USER -e AIVISIORY_DB_PASSWORD -e AIVISIORY_DISPOSABLE_DB -e PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/workspace/work/aivisiory-checks/bin aivisiory-dec15-ui13-php php "$@"; }
ready=no
for ((i=0;i<45;i++)); do if runphp -r 'require "src/Db.php"; try {AIVisiory\Infrastructure\Db::connect();} catch(Throwable $e){exit(1);}'; then ready=yes; break; fi; sleep 1; done
test "$ready" = yes
runphp scripts/migrate.php --apply >"$d/migrations.log"
runphp -l "$d/fixture.php"
export AIV_UI13_DIR="$d"
python3 "$d/browser.py" | tee "$d/browser.jsonl"
runphp -l src/ServiceWorkbench/Text.php
runphp tests/content_error_translations_20261115.php | tee "$d/translations.log"
export AIVISIORY_BROWSER_CONTAINER=aivisiory-dec15-ui13-php
node tests/browser_workbench_save_races_20261122.cjs | tee "$d/save-races.log"
