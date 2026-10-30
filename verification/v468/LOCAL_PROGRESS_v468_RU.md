# Продолжение разработки AIVisiory — v468

## Исправлено

`public/api/local_analyze.php` теперь отображает ошибки аутентификации последовательно: неавторизованный запрос получает HTTP 401 и JSON `UNAUTHENTICATED`; запрет доступа — HTTP 403 и `FORBIDDEN`; внутренний сбой — HTTP 503 и `LOCAL_ANALYSIS_UNAVAILABLE`. Раньше корректный HTTP 401 сопровождался misleading-кодом `REQUEST_FAILED`.

Усилены реальные loopback HTTP smoke-скрипты: API auth/boundary проверки теперь требуют не только статус, но и ожидаемый JSON-код ошибки.

## Проверки

- Standalone PHP-тесты: **386 PASS, 1 PARTIAL, 0 SKIP, 0 FAIL**.
- Публичный HTTP-smoke на PHP built-in server: **9/9** маршрутов EN/RU/UA, регистрация и 404.
- Unauthenticated API/auth smoke: **5/5**; дополнительная API method/auth boundary: **8/8**; security smoke: **3/3**.
- Связанные local-contract/readiness, redirect и wallet-ledger regressions: PASS.
- Внешние сервисы не вызывались; БД для этих HTTP-smoke не использовалась.

Полные логи: `api_auth_http_v265.log`, `api_boundary_http_v266.log`, `http_smoke_v174.json`, `http_security_smoke_v250.json`; полный PHP результат — `all_root_php_tests_v468.json`.

## Открытые ограничения

- HTTP-проверки анонимных границ не подтверждают авторизованные RBAC/CSRF/IDOR или межпроектную изоляцию.
- MySQL 8 не запускается в текущем контейнере; Oracle MySQL-миграции и финансовые транзакции не исполнены. Apache worker не запускается из-за запрета `setgid(www-data)`; браузер недоступен.
- Сквозная сертификация факторов остаётся **0/349**; service fixtures 35/35 не заменяют клиентский цикл отображения и повторной проверки.
- Проект не готов к production/client launch; внешние API, OAuth и платежи остаются выключенными без отдельного разрешения.
