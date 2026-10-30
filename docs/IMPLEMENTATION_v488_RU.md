# AIVisiory v488 — безопасная таблица проектов API

**Дата:** 28 октября 2026 г. **Статус проекта:** разработка; запуск для платящих клиентов не подтверждён.

## Что реализовано

- `/api/tables/{dataset}` подключён к `public/api/tables.php` и clean route registry; dynamic `{dataset}` поддерживается и генератором Apache `.htaccess`, и локальным PHP router.
- `SqlPager` теперь выполняет server-side pagination только по жёсткому allowlist dataset `projects`. Значения из URL не используются как SQL identifiers.
- Строки фильтруются одновременно по tenant, текущему пользователю и активному project membership; отозванные tenant/project memberships не видны.
- `sort` выбирается из двух разрешённых порядков с tie-break по id; page ограничен 1–1000, page size — 1–100. Ответ содержит total/pages/has_more.
- Endpoint поддерживает только GET, возвращает JSON, `no-store` и security headers. Неизвестный dataset получает 404. Другие данные пока закрыты до отдельного schema/ACL контракта.
- Это backend API, пока не подключённый к интерактивному клиентскому table component; существующие страницы проекта продолжают использовать свои repository/store пути.
- Обновлён `PAGINATION_CONTRACT.md`. Тест readiness больше не привязан к версии v486, он проверяет последний аудит.

## Проверки после изменения

- PHP test runner: 393/393 PASS.
- Offline gate: 25/25 PASS.
- PHP lint: 730 файлов, 0 ошибок.
- SQLite pager: 12 assertions; проверены tenant/user isolation, revoked memberships, сортировка, пагинация и invalid inputs.
- Endpoint HTTP без DB: 3/3; гость получает 401 с JSON и security headers, POST получает 405, ошибочный путь — 404.
- Clean Apache registry: 85 маршрутов, parity PASS.
- Публичный маршрутный аудит: 75 PASS, 0 FAIL, 3 ENV_BLOCKED блоговых локали без DB.

MySQL daemon, Apache runtime и браузер недоступны в текущей среде, поэтому authenticated endpoint query на MySQL/Apache не проверен. SQLite доказывает логику pager scope, но не заменяет MySQL integration.

Подробный evidence и матрицы: [аудит v488](../verification/v488/full_audit_v488.json), [PHP](../verification/v488/php_test_report.json), [offline gate](../verification/v488/offline_gate.json), [lint](../verification/v488/php_lint.json), [pager](../verification/v488/sql_pager_v488.json), [HTTP boundary](../verification/v488/api_tables_http_v488.json), [35 сервисов](../verification/v488/SERVICE_35_DEVELOPMENT_MATRIX_v488.csv), [349 факторов](../verification/v488/FACTOR_349_STATUS_MATRIX_v488.csv).

## Что остаётся

- Утвердить дополнительные datasets для универсальной таблицы; сейчас разрешён только `projects`.
- Повторить authenticated tenant/member/revocation сценарии против MySQL 8 и Apache.
- Остальные блокеры сохраняются: 0/35 сервисов и 0/349 факторов индивидуально E2E-сертифицированы; браузер/mobile/V8.13 visual acceptance и production deployment не пройдены.
