#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
command -v php >/dev/null || { echo 'BLOCKED: php CLI unavailable' >&2; exit 2; }
php -r 'if(PHP_VERSION_ID<80100){fwrite(STDERR,"BLOCKED: PHP >=8.1 required\n");exit(2);}'
php -r 'if(!extension_loaded("mbstring")){fwrite(STDERR,"BLOCKED: mbstring extension required for GSC/GA4\n");exit(2);}'
if command -v git >/dev/null && git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  mapfile -d '' php_files < <(git ls-files -z -- '*.php')
  (("${#php_files[@]}" > 0)) || { echo 'BLOCKED: no tracked PHP files' >&2; exit 2; }
else
  echo 'BLOCKED: full tracked PHP lint requires git checkout' >&2
  exit 2
fi
for source in "${php_files[@]}"; do
  php -l "$source" >/dev/null || { echo "FAIL PHP syntax: $source" >&2; exit 1; }
done
echo "PASS PHP syntax: ${#php_files[@]} tracked files"
for test in \
  tests/provider_shapes.php \
  tests/provider_response_normalizer_v155.php \
  tests/ga4_session_traffic.php \
  tests/factor_pairs.php \
  tests/unit/url_reference_contract_v523.php \
  tests/unit/input_contract_v523.php \
  tests/unit/json_security_contract_v523.php \
  tests/unit/native_context_contract_v523.php \
  tests/unit/workspace_localization_contract_v523.php \
  tests/unit/csv_contract_v523.php \
  tests/unit/analytics_safe_totals_v522.php \
  tests/unit/analytics_metric_contract_v522.php \
  tests/unit/analytics_cannibalization_contract_v522.php \
  tests/unit/analytics_negative_contract_v522.php; do
  echo "RUN $test"
  php "$test"
done
echo "PASS autonomous contract suite"
