# Локальная проверка от 17 декабря 2026

База 0fbd3895. Apache 2.4.71 с PHP 8.4.27, MySQL 8.4 с миграциями, Chromium через Playwright. Только изолированная БД aivisiory_integration_test на loopback. Нет публикации, внешних провайдеров или платежей.

## 27. Публичные адреса

Изначально корень, /ua/, /features, robots.txt и обе карты возвращали 403 на стенде с Alias /aivisiory/. После подключения infra/apache-public-root.conf в том же виртуальном хосте (mod_rewrite, Alias /aivisiory/ на public/, разрешён .htaccess) проверено 81 обычных URL и 18 URL статей. Данные статей временно взяты из черновиков и помечены опубликованными только в пустой тестовой БД. Черновик и будущая статья остались недоступными. Проверены HTTP, canonical, hreflang с обратными ссылками, title, description, H1, 124 локальных адреса и 195 целей ссылок с фрагментами. Технические и приватные адреса не включены в sitemap. Внешняя индексация, фактический хостинг и редакционная приёмка отдельно.

Повторить из корня репозитория с PHP_BIN, CHROME_BIN, PUBLIC_TEST_PORT, AIVISIORY_DSN, AIVISIORY_DB_USER и AIVISIORY_DISPOSABLE_DB=YES. Нужны Python с lxml и Playwright. Для всех браузерных тестов CLI и Apache должны использовать один каталог PHP-сессий и одну тестовую БД.

- python3 -B tests/integration/public_root.py проверяет также 9 переходов EN/RU/UA на мобильной ширине 390 px, открытие меню клавишей Enter, два уровня Escape, фокус, уникальность id, наличие alt и локализацию двух доступных названий.
- python3 -B tests/integration/blog_navigation_browser.py проверяет путь /aivisiory/ на отдельном локальном сервере с JavaScript и без него.
- python3 -B tests/public_route_generator_20261216.py и php scripts/build_public_routes_v120.php --check проверяют генерацию 102 маршрутов.

## 9. Импорт

Локальный профиль теста с infra/apache-pilot-budget.conf, PHP memory_limit 128M и max_execution_time 30. Последний параметр не ограничивает полное время ожидания HTTP. Задать в Apache и CLI AIVISIORY_ENV=test, AIVISIORY_PILOT_LIMITS=YES, AIVISIORY_LARGE_DATASET_ENABLED=YES и приватный AIVISIORY_RAW_SOURCE_DIR. Выполнить python3 -B tests/integration/import_browser_limits.py. Запросы через fetch в Chromium, без интерактивного выбора файла.

| Обработчик | До, мс | После, мс | Повтор, мс | Пик PHP после |
|---|---:|---:|---:|---:|
| batch-imports | 22895 | 9547 | 9795 | 10 МиБ |
| large-datasets | 16376 | 6908 | 6222 | 12 МиБ |

Одинаковый CSV GSC из 10 000 строк, 16 777 216 байт. Время в браузере от fetch до разбора JSON. Пик по memory_get_peak_usage(true) через локальный shutdown hook, без учёта RSS сервера и памяти браузера. Единичные наблюдения, не SLA. Оба ответа 200 с COMPLETED и совпадающим SHA-256. На 10 001 строке и 16 777 217 байтах получены 422 с соответствующими кодами, счётчики сессий, наборов данных и запусков не изменились. php tests/import_stream_boundaries.php проверяет кавычки на стыках блоков, ошибки и лимиты с финальным переводом строки и без него. Утверждение лимитов и целевой стенд остаются открытыми.

## 2, 5, 14 и 15

- python3 -B tests/integration/decline_browser_series.py при AIVISIORY_ENV=test. В 12 случаях через кабинет с сохранением проверены ежедневный спад 100 → 60 без суточного предупреждения, плато, отскок и выборка. Подсказка описывает только текущий ввод минимум из трёх последовательных дней с целыми значениями, заявленной полнотой и явным sampled=false. Она не меняет алгоритм, историю или PDF. Отдельный критерий длительного спада пока не утверждён.
- В tests/integration/ выполнены php running_job_access_stop_20261117.php (38 проверок), own_worker_loss_20261116.php (16), raw_import_http_20261217.php (77). Проверены отзыв доступа, потеря собственного процесса, ACL и CSRF. Внешние сетевые операции и отмена всего дерева процессов не проверены.
- Проверки переводов и клавиатуры ограничены указанными страницами и состояниями. Ручной скринридер не проверялся.
