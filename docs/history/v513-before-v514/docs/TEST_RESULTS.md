# Фактические проверки v513

Команды выполнялись в /workspace/aivisiory-dev/AIVisiory. Изолированные контейнеры PHP 8.3.36 / Apache 2.4.69, MySQL 8.4.13 Community Server (не MariaDB), PDO mysql/mysqlnd, Chromium 156.0.8078.73, Python 3. Настоящие credentials провайдеров не использовались.

Основные воспроизводимые команды:

```bash
bash scripts/cloud_dev_v513.sh install
bash scripts/cloud_dev_v513.sh up
bash scripts/cloud_dev_v513.sh test
bash scripts/cloud_dev_v513.sh browser-install
bash scripts/cloud_dev_v513.sh browser
```

`test` запускает scripts/run_regression_v513.py. Он сохраняет exit code каждого gate и восстанавливает исходные исторические отчёты после hardcoded старых тестов. Результат: `verification/v513/final/gates.json` — 7 gates с exit 0. Root PHP: 398 PASS, 0 FAIL, 0 BLOCKED_ENV в php-tests-final.json. Это число тестовых PHP-файлов, не число assertions.

- Clean/repeat/status всех 39 миграций: schema/*.log, schema/schema.json. 64 таблицы, 63 FK, metadata индексов и actual server/PDO version.
- Частичный DDL: tests/integration/migration_recovery_v513.php; явная disposable schema, ошибка второго DDL, отсутствие ложного completion marker, repair и exact-cent canary. Это демонстрация recovery-механики, не сертификация каждого аварийного production upgrade.
- Backup/restore: final/pdo_restore.log, actual data/DDL roundtrip отдельной disposable restore schema.
- Финансы: final/wallet_*.json/.log, topup_concurrency.json, race_verify.log; реальные PDO/HTTP конкурентные операции с синтетическими суммами.
- Auth/session/CSRF/tenant/project/exports: final/http_auth.json, account_http.json, service_workflow.log, project_comparison_*.json, platform_admin_http.json, customer_settings_report_http.json.
- Дополнительные диагностика/контролируемый HTTP/PageSet/login concurrency: additional/results.json — все 7 команд exit 0. Сетевые источники — локальные фикстуры; это не public DNS/TLS/provider acceptance.
- 35 services: final/service_cases.json и service_pipeline.json; 35 positive, 35 negative, 35 oversize. service_semantics_v278 проверяет фактический PHP PDF renderer на локальных service/language fixtures. Полная визуальная приёмка каждого PDF не выполнена.
- 349 factors: factor-runtime-roundtrip.json — сохранность всех строк/полей и URL/revoked-write/size guards. В DEMO HTML 38 локально наблюдаемых, 311 NOT_MEASURED; full factor acceptance NOT_RUN.
- Public browser: browser-smoke.json — 28 PASS. 390/768/1280 px, EN/RU/UA, register/login и phpMyAdmin. Ноль SEVERE console errors в этом сценарии.
- JS/navigation: browser-extended.json — 22 PASS. Скрипты разобраны настоящим V8; server-tables.js загружен как ES module; mobile menu/Escape/language/CTA проверены.
- Authenticated browser: browser-authenticated.json — 213 PASS. Вход через Apache, реальные PDO-сохранённые отчёты 35 сервисов на EN/RU/UK и PDF links, wallet/mobile. DEMO inputs; не полный service E2E.
- Design: browser/ содержит 12 screenshots и comparison.json для оригинала V8.13/приложения. Desktop hero восстановлен; мобильные переполнения прототипа исправлены в runtime CSS, оригинал не изменён. Полная visual parity остальных страниц NOT_RUN.
- Microbenchmark: performance.json — 25 actual analyzer runs; p50 ~1.7 ms, p95 ~6.1 ms, peak ~6 MiB на 2.5 KB DEMO HTML. Это измерение текущей машины, не SLA/load capacity.

Не выполнялись: реальные внешние API, Google OAuth roundtrip, provider sandbox, PayPal sandbox/live; production rollout/restore/monitoring; полный нагрузочный и accessibility audit; каждый service-specific timeout/error/recheck и каждый factor UI/PDF. Эти результаты не заменены пустыми или отключёнными тестами.

Дополнительно перед упаковкой: 78/78 зарегистрированных статических публичных маршрутов EN/RU/UA прошли actual local HTTP (public-route-http.json), dynamic blog articles исключены из этого runner. Полный PHP lint: 750 файлов без ошибок; Python AST: 115, JSON parse: 741 в момент проверки (release-checks.json). Дополнительные release manifests добавляются после этого прогона и разбираются при проверке готового ZIP.
