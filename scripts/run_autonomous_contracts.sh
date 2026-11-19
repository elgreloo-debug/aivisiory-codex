#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
command -v php >/dev/null || { echo 'BLOCKED: php CLI unavailable' >&2; exit 2; }
php -r 'if(PHP_VERSION_ID<80100){fwrite(STDERR,"BLOCKED: PHP >=8.1 required\n");exit(2);}'
php -r 'if(!extension_loaded("mbstring")){fwrite(STDERR,"BLOCKED: mbstring extension required for GSC/GA4\n");exit(2);}'
for source in src/Crawl/UrlReference.php src/ServiceWorkbench/Input.php src/ServiceWorkbench/CsvDataset.php src/ServiceWorkbench/Analytics.php src/ServiceWorkbench/BatchImport.php; do
  php -l "$source"
done
for test in \
  tests/unit/url_reference_contract_v523.php \
  tests/unit/input_contract_v523.php \
  tests/unit/json_security_contract_v523.php \
  tests/unit/csv_contract_v523.php \
  tests/unit/analytics_safe_totals_v522.php \
  tests/unit/analytics_metric_contract_v522.php \
  tests/unit/analytics_cannibalization_contract_v522.php \
  tests/unit/analytics_negative_contract_v522.php; do
  echo "RUN $test"
  php "$test"
done
echo "PASS autonomous contract suite"
