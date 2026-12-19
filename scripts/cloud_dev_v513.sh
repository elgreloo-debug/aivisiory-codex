#!/usr/bin/env bash
set -euo pipefail
project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$project_root"
project="${AIVISIORY_COMPOSE_PROJECT:-aivisiory-dev}"
[[ "$project" =~ ^aivisiory-[a-z0-9][a-z0-9-]*$ ]] || { echo "Invalid isolated project name" >&2; exit 2; }
umask 077
mkdir -p .local
if [[ ! -f .local/cloud-test.env ]]; then
 python3 - <<'PY'
import pathlib,secrets
p=pathlib.Path('.local/cloud-test.env');p.write_text(''.join(f'{name}={secrets.token_hex(32)}\n' for name in ['LOCAL_ROOT_PASSWORD','LOCAL_DB_PASSWORD','LOCAL_ADMIN_PASSWORD','LOCAL_RATE_SECRET']));p.chmod(0o600)
PY
fi
docker_local(){ env -u DOCKER_HOST -u DOCKER_CONTEXT -u DOCKER_TLS -u DOCKER_TLS_VERIFY -u DOCKER_CERT_PATH docker --host=unix:///var/run/docker.sock "$@"; }
compose(){ docker_local compose -p "$project" --env-file "$project_root/.local/cloud-test.env" -f "$project_root/infra/compose.cloud.yml" "$@"; }
docker_local info --format '{{.ServerVersion}}' >/dev/null
case "${1:-up}" in
 install)
  if [[ "${AIVISIORY_REBUILD_IMAGES:-NO}" == YES ]] || ! docker_local image inspect aivisiory-dev:php83 >/dev/null 2>&1; then
   docker_local build --secret "id=proxy_ca,src=${CLOUD_CA_BUNDLE:-/etc/ssl/certs/ca-certificates.crt}" -f infra/cloud-dev.Dockerfile -t aivisiory-dev:php83 .
  fi
  for image in mysql:8.4 phpmyadmin:5.2.3-apache; do
   if ! docker_local image inspect "$image" >/dev/null 2>&1; then docker_local pull "$image"; fi
  done
  ;;
 up)
  compose up -d --wait --wait-timeout 180 mysql web
  compose run --rm runner php scripts/migrate.php --apply
  compose exec -T web php -r '$s=file_get_contents("http://127.0.0.1/aivisiory/en/");if(!str_contains($s,"AIVisiory")||str_contains($s,"Fatal error"))exit(1);echo "Apache HTML verified\n";'
  compose exec -T web php tests/integration/apache_public_urls.php
  ;;
 test|storage-test)
  # Never fill the host filesystem or run permission checks as root.
  storage=$(docker_local run --rm --network none --user 33:33 \
    --tmpfs /tmp:rw,size=16m,mode=1777 \
    --tmpfs /run/aivisiory-http-deadlines:rw,size=2m,uid=33,gid=33,mode=0700 \
    -e AIVISIORY_OWN_ALERT_FAULT=YES -v "$project_root:/var/www/html:ro" \
    -w /var/www/html aivisiory-dev:php83 sh -ec \
    'php tests/http_wall_deadline_guards_20261116.php; php tests/storage_alert_faults_20261116.php')
  if [[ "$1" == storage-test ]]; then
   printf '%s\n' "$storage"
  else
   compose run --rm -T -e "AIVISIORY_STORAGE_CHECKS=$storage" runner python3 scripts/run_regression_v513.py
  fi
  ;;
 browser-install)
  if [[ "${AIVISIORY_REBUILD_IMAGES:-NO}" == YES ]] || ! docker_local image inspect aivisiory-browser:v513 >/dev/null 2>&1; then
   docker_local build --secret "id=proxy_ca,src=${CLOUD_CA_BUNDLE:-/etc/ssl/certs/ca-certificates.crt}" -f infra/cloud-browser.Dockerfile -t aivisiory-browser:v513 .
  fi
  ;;
 phpmyadmin) compose up -d --wait --wait-timeout 180 mysql phpmyadmin ;;
 browser)
  cleanup_services=()
  for service in browser phpmyadmin; do
   if [[ -z "$(compose ps --status running -q "$service")" ]]; then cleanup_services+=("$service"); fi
  done
  cleanup_browser(){
   if (( ${#cleanup_services[@]} )); then compose stop "${cleanup_services[@]}" >/dev/null; compose rm -f "${cleanup_services[@]}" >/dev/null; fi
  }
  trap cleanup_browser EXIT
  compose up -d browser phpmyadmin
  compose exec -T -e AIVISIORY_SELENIUM_URL=http://127.0.0.1:9515 -e AIVISIORY_BROWSER_REPORT=verification/v513/browser-smoke.json browser python3 tests/browser_apache_smoke_v460.py
  compose exec -T browser python3 tests/browser_extended_v513.py
  compose exec -T browser python3 tests/browser_visual_v513.py
  docker_local compose -p "$project" --env-file "$project_root/.local/cloud-test.env" -f "$project_root/infra/compose.cloud.yml" -f "$project_root/infra/compose.browser-runner.yml" run --rm runner python3 tests/browser_authenticated_v513.py
  ;;
 down) compose down ;; # Keeps the disposable database volume. Never drop it implicitly.
 *) echo 'Usage: bash scripts/cloud_dev_v513.sh install|up|test|storage-test|browser-install|browser|phpmyadmin|down' >&2;exit 2 ;;
esac
