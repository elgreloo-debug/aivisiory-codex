#!/usr/bin/env bash
set -Eeuo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

if ! command -v docker >/dev/null 2>&1 || ! docker compose version >/dev/null 2>&1; then
  echo "Docker Compose v2 is required to run the disposable MySQL/phpMyAdmin test stack." >&2
  exit 77
fi
for tool in openssl; do
  command -v "$tool" >/dev/null 2>&1 || { echo "Missing required host tool: $tool" >&2; exit 77; }
done

export AIVISIORY_TEST_ROOT_PASSWORD="${AIVISIORY_TEST_ROOT_PASSWORD:-$(openssl rand -hex 24)}"
export AIVISIORY_TEST_DB_PASSWORD="${AIVISIORY_TEST_DB_PASSWORD:-$(openssl rand -hex 24)}"
export AIVISIORY_TEST_ADMIN_PASSWORD="${AIVISIORY_TEST_ADMIN_PASSWORD:-$(openssl rand -hex 24)}"
export AIVISIORY_TEST_RATE_SECRET="${AIVISIORY_TEST_RATE_SECRET:-$(openssl rand -hex 32)}"
export AIVISIORY_TEST_MYSQL_PORT="${AIVISIORY_TEST_MYSQL_PORT:-33306}"
export AIVISIORY_TEST_WEB_PORT="${AIVISIORY_TEST_WEB_PORT:-8080}"
export AIVISIORY_TEST_PHPMYADMIN_PORT="${AIVISIORY_TEST_PHPMYADMIN_PORT:-8081}"
mkdir -p verification/v465

compose=(docker compose -f infra/compose.integration.yml)
"${compose[@]}" up -d --build

echo "Waiting for the isolated MySQL and Apache services..."
for _ in $(seq 1 90); do
  mysql_id="$("${compose[@]}" ps -q mysql)"
  web_id="$("${compose[@]}" ps -q web)"
  mysql_state="$(docker inspect --format '{{.State.Health.Status}}' "$mysql_id" 2>/dev/null || true)"
  web_state="$(docker inspect --format '{{.State.Health.Status}}' "$web_id" 2>/dev/null || true)"
  if [[ "$mysql_state" == healthy && "$web_state" == healthy ]]; then break; fi
  sleep 2
done
if [[ "${mysql_state:-}" != healthy || "${web_state:-}" != healthy ]]; then
  "${compose[@]}" ps
  echo "Test services did not become healthy; inspect docker compose logs." >&2
  exit 1
fi

docker compose --profile integration -f infra/compose.integration.yml run --build --rm test-runner
docker compose --profile browser -f infra/compose.integration.yml run --build --rm browser-tests
curl --fail --silent --show-error "http://127.0.0.1:${AIVISIORY_TEST_WEB_PORT}/aivisiory/en/" >/dev/null
curl --fail --silent --show-error "http://127.0.0.1:${AIVISIORY_TEST_PHPMYADMIN_PORT}/" >/dev/null

echo "PASS: MySQL 8 integration, Apache HTTP, browser smoke, PHP suite and offline gate completed."
echo "phpMyAdmin: http://127.0.0.1:${AIVISIORY_TEST_PHPMYADMIN_PORT}/ (database user: aivisiory_test)"
echo "Apache: http://127.0.0.1:${AIVISIORY_TEST_WEB_PORT}/aivisiory/en/"
echo "The stack is isolated and remains running for review. Stop it with: docker compose -f infra/compose.integration.yml down"
