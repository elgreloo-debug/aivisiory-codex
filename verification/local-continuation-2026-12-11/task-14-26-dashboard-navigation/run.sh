set -euo pipefail
d="$1"
trap 'docker rm -f aivisiory-dec15-dashboard-local-php aivisiory-dec15-dashboard-local-db >/dev/null' EXIT
export MYSQL_ROOT_PASSWORD=$(python3 -c 'import secrets;print(secrets.token_hex(18))')
export MYSQL_USER=pilot MYSQL_PASSWORD="$MYSQL_ROOT_PASSWORD" AIVISIORY_DB_USER=pilot AIVISIORY_DB_PASSWORD="$MYSQL_ROOT_PASSWORD" AIVISIORY_DISPOSABLE_DB=YES
export AIVISIORY_DSN='mysql:host=127.0.0.1;port=3309;dbname=aivisiory_integration_test;charset=utf8mb4'
docker run -d --name aivisiory-dec15-dashboard-local-db --tmpfs /var/lib/mysql --network host -e MYSQL_ROOT_PASSWORD -e MYSQL_USER -e MYSQL_PASSWORD -e MYSQL_DATABASE=aivisiory_integration_test mysql:8.4 --port=3309 --bind-address=127.0.0.1 >/dev/null
docker run -d --name aivisiory-dec15-dashboard-local-php --network host --tmpfs /tmp:size=2g,mode=1777 --user "$(id -u):$(id -g)" -v /workspace:/workspace -w "$PWD" -e AIVISIORY_DSN -e AIVISIORY_DB_USER -e AIVISIORY_DB_PASSWORD aivisiory-dev:php83 sleep 900 >/dev/null
runphp(){ docker exec -e AIVISIORY_ENV=test -e AIVISIORY_ENABLE_MOCK_WORKFLOW=YES -e AIVISIORY_DSN -e AIVISIORY_DB_USER -e AIVISIORY_DB_PASSWORD -e AIVISIORY_DISPOSABLE_DB -e PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/workspace/work/aivisiory-checks/bin aivisiory-dec15-dashboard-local-php php "$@"; }
ready=no
for ((i=0;i<45;i++)); do if runphp -r 'require "src/Db.php"; try {AIVisiory\Infrastructure\Db::connect();} catch(Throwable $e){exit(1);}'; then ready=yes; break; fi; sleep 1; done
test "$ready" = yes
runphp scripts/migrate.php --apply >"$d/migrations.log"
export AIV_DASH_DIR="$d"
python3 "$d/dashboard.py" | tee "$d/http-browser.jsonl"
for case in breadcrumb_locale_v513 public_documentroot_routes_v120 clean_app_routes_v119 test_public_v33 blog_seo_20261112 blog_package_20261112; do
 runphp -d zend.assertions=1 "tests/$case.php"; printf '\n'
done | tee "$d/public-contracts.log"
