# Приёмка №9 и №20

Условия и результаты записаны в [receipt.json](receipt.json). Итоговый статус требует успешной Offline audit regression на том же коммите. Полные нагрузочные прогоны выполнены отдельно от CI.

## Стенд

Нужны одноразовая MySQL 8.4 aivisiory_integration_test, PHP CLI и Apache 2.4 prefork на loopback с общим каталогом PHP-сессий. Применить php scripts/migrate.php --apply до запуска страниц, включая 058 для журнала входов. Задать AIVISIORY_ENV=test, AIVISIORY_DISPOSABLE_DB=YES, AIVISIORY_DSN, AIVISIORY_DB_USER и пароль для этого стенда. Открыть только public через /aivisiory/ с mod_rewrite. Не подключать внешних провайдеров.

Для веб-теста подключить infra/apache-pilot-budget.conf, задать AIVISIORY_PILOT_LIMITS=YES, AIVISIORY_LARGE_DATASET_ENABLED=YES, AIVISIORY_HTTP_DEADLINE_ENABLED=YES, AIVISIORY_HTTP_DEADLINE_SECONDS=30 для остальных маршрутов. Каталоги AIVISIORY_RAW_SOURCE_DIR и /run/aivisiory-http-deadlines должны быть приватными, 0700, во владении пользователя тестового Apache. Только на изолированном стенде использовать tests/integration/import_budget_prepend.php как auto_prepend_file и передать PHP_BIN с абсолютным путём исполняемого CLI без симлинков. Не устанавливать тестовую обвязку на клиентском сервере. Для Python задать PUBLIC_TEST_PORT, CHROME_BIN, PHP_BIN и AIVISIORY_TEST_APACHE_ERROR_LOG. Нужен Playwright. Запускать без параллельных запросов.

## Повторение из корня

- php tests/integration/pilot_row_limits_20261112.php
- php tests/integration/raw_import_http_20261217.php
- python3 -B tests/integration/import_browser_limits.py
- python3 -B tests/integration/import_deadline_20261217.py
- php -d zend.assertions=1 -d assert.exception=1 tests/operator_query_filters_v518.php
- php tests/integration/operator_query_v518.php 1015 в одноразовой копии с каталогом verification/v518 для штатного результата
- php tests/integration/login_history_http.php --100k
- php tests/integration/archive_pages_20261217.php 100000
- python3 -B tests/integration/archive_import_ui_20261217.py

Тест таймаута удерживает блокировку своей сессии. Ожидается разрыв соединения на 60-й секунде с допуском на планировщик, очистка файла контроля и HTTP 401 для следующего анонимного запроса. При превышении размера или числа строк ожидается HTTP 422. Счётчики хранилищ после отказа должны остаться прежними.

Проверка архивов использует синтетические данные. В выборке сравниваются порядок, границы первой, второй и последней страниц при неизменной базе. Стабильный порядок не гарантирует снимка между запросами при одновременной записи.
