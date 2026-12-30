#!/usr/bin/env bash
# Run with bash. Never source this file into a web worker or a login shell.
if [[ ${BASH_SOURCE[0]} != "$0" ]]; then return 64; fi
set +x
set -euo pipefail
umask 077
ulimit -c 0
if [[ $# != 1 || ( $1 != --check && $1 != --authenticate ) ]]; then
  echo 'Usage: bash scripts/check_api_interactive.sh --check | --authenticate' >&2
  exit 64
fi
if [[ ! -t 0 || ${AIVISIORY_ENV:-test} != test ]]; then
  echo 'Interactive test terminal required' >&2
  exit 77
fi
cd -- "$(dirname -- "$0")/.."
if command -v php8.4 >/dev/null; then php_bin=php8.4; else php_bin=php; fi
"$php_bin" -r 'exit(PHP_VERSION_ID>=80200 && extension_loaded("curl") ? 0 : 1);' || {
  echo 'PHP 8.2+ with curl required' >&2; exit 77;
}
# Never inherit credentials for a provider the operator skipped.
unset GROQ_API_KEY GROQ_API_KEY_FILE AI_API_KEY AI_API_URL DATAFORSEO_CREDENTIALS_FILE
unset PAYPAL_SANDBOX_CLIENT_ID PAYPAL_SANDBOX_CLIENT_SECRET PAYPAL_SANDBOX_MERCHANT_ID
unset dfs_login dfs_secret
tmp=$(mktemp -d /tmp/aiv-auth.XXXXXXXX)
trap 'rm -f -- "$tmp/account"; rmdir -- "$tmp"' EXIT
trap 'exit 130' INT TERM HUP
read_hidden() {
  IFS= read -rs -p "$1 " "$2"
  printf '\n' >&2
}
echo 'Только проверка доступа. Enter пропускает провайдера. Используйте только тестовые данные PayPal.' >&2
read_hidden 'Groq API key' GROQ_API_KEY
read_hidden 'DataForSEO API login' dfs_login
if [[ -n $dfs_login ]]; then
  read_hidden 'DataForSEO API password' dfs_secret
  printf '%s\n%s\n' "$dfs_login" "$dfs_secret" >"$tmp/account"
  unset dfs_secret dfs_login
  export DATAFORSEO_CREDENTIALS_FILE="$tmp/account"
fi
read_hidden 'PayPal Sandbox Client ID' PAYPAL_SANDBOX_CLIENT_ID
if [[ -n $PAYPAL_SANDBOX_CLIENT_ID ]]; then
  read_hidden 'PayPal Sandbox Client Secret' PAYPAL_SANDBOX_CLIENT_SECRET
  read_hidden 'PayPal Sandbox Merchant ID' PAYPAL_SANDBOX_MERCHANT_ID
fi
export GROQ_API_KEY PAYPAL_SANDBOX_CLIENT_ID PAYPAL_SANDBOX_CLIENT_SECRET PAYPAL_SANDBOX_MERCHANT_ID
export AIVISIORY_ENV=test AIVISIORY_DISPOSABLE_DB=YES AIVISIORY_PAYPAL_SANDBOX_APPROVED=YES
unset AIVISIORY_DSN AIVISIORY_DB_PASSWORD AIVISIORY_DB_USER
"$php_bin" scripts/api_auth_check.php "$1"
