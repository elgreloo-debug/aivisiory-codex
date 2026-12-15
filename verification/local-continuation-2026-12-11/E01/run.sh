set -euo pipefail
d="$1"
trap 'docker rm -f aivisiory-dec15-e01-php aivisiory-dec15-e01-db >/dev/null' EXIT
export MYSQL_ROOT_PASSWORD=$(python3 -c 'import secrets;print(secrets.token_hex(18))')
export MYSQL_USER=pilot MYSQL_PASSWORD="$MYSQL_ROOT_PASSWORD" AIVISIORY_DB_USER=pilot AIVISIORY_DB_PASSWORD="$MYSQL_ROOT_PASSWORD" AIVISIORY_DISPOSABLE_DB=YES
export AIVISIORY_DSN='mysql:host=127.0.0.1;port=3309;dbname=aivisiory_integration_test;charset=utf8mb4'
docker run -d --name aivisiory-dec15-e01-db --tmpfs /var/lib/mysql --network host -e MYSQL_ROOT_PASSWORD -e MYSQL_USER -e MYSQL_PASSWORD -e MYSQL_DATABASE=aivisiory_integration_test mysql:8.4 --port=3309 --bind-address=127.0.0.1 >/dev/null
docker run -d --name aivisiory-dec15-e01-php --network host --user "$(id -u):$(id -g)" -v /workspace:/workspace -w "$PWD" aivisiory-dev:php83 sleep 900 >/dev/null
runphp(){ docker exec -e AIVISIORY_ENV=test -e AIVISIORY_ENABLE_MOCK_WORKFLOW=YES -e AIVISIORY_DSN -e AIVISIORY_DB_USER -e AIVISIORY_DB_PASSWORD -e AIVISIORY_DISPOSABLE_DB -e PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/workspace/work/aivisiory-checks/bin aivisiory-dec15-e01-php php "$@"; }
ready=no
for ((i=0;i<45;i++)); do if runphp -r 'require "src/Db.php"; try {AIVisiory\Infrastructure\Db::connect();} catch(Throwable $e){exit(1);}'; then ready=yes; break; fi; sleep 1; done
test "$ready" = yes
runphp scripts/migrate.php --apply >"$d/migrations.log"
runphp -l "$d/fixture.php"
runphp -l src/Seo/FactorEvidence.php
for test in tests/test_factor_integrity_v414.php tests/test_factor_count_consistency_v432.php tests/test_integrated_crosspage_v400.php tests/factor_semantics_v515.php tests/test_page_report_offline_chain_v376.php; do runphp -d zend.assertions=1 "$test"; done | tee "$d/targeted.log"
runphp -r 'require "src/Seo/FactorEvidence.php";$f=AIVisiory\Seo\FactorEvidence::fromSignals(["source"=>"HTML_ONLY"])["factors"]["E01"];if($f["status"]!=="NOT_MEASURED")exit(1);echo "PASS missing link counts for E01\n";' | tee -a "$d/targeted.log"
export AIV_CONTRAST_DIR="$d"
python3 "$d/check.py" | tee "$d/contrast.log"
