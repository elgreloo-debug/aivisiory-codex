# Статические исправления после глубокого аудита v508

Дата: 29.10.2026. Разбор выполнен по исходникам; тесты и запуск приложения отложены по текущему рабочему ограничению.

## Исправления

1. `src/ServiceWorkbench/FormSchemas.php` переключён с устаревшей схемы v505 на `config/service_io_contracts_v507.json`. Это выравнивает профильную форму с необязательным GA4 `converted_sessions`; без `sessionsWithKeyEvents` конверсионные сессии должны оставаться неизвестными.
2. GSC JSON normalizer fail-closed отклоняет неизвестные и повторяющиеся dimensions. Добавлена верхняя граница position 1000 и сохранена проверка типов `device/country`, периода и impressions.
3. GA4 JSON normalizer fail-closed отклоняет неизвестные и повторяющиеся dimension/metric headers, чтобы не терять гранулярность при сведении строк.
4. Генератор контрактов исправлен так, чтобы ссылки runtime schema в v507 указывали на v507, а не на историческую v505.

Подробная таблица статических findings: `verification/v508/STATIC_AUDIT_FINDINGS_v508.csv`. Изменения — `FIXED_UNVERIFIED`, запускать их ещё нужно.

## Глубокий статический аудит

Полный разбор по спецификации, факторам, сервисам, данным, storage, ACL, финансам, интеграциям, миграциям, интерфейсам, операциям и приоритетному порядку закрытия находится в `docs/FULL_DEEP_AUDIT_v508_RU.md`. Полный список работ до клиентского запуска — `docs/REMAINING_TO_LAUNCH_v508_RU.md`.

## Важные границы

Текущая рабочая ветвь не сертифицирована. Сохраняются 35 не принятых сервисов и 349 не принятых факторов; `NOT_RUN` не заменяется на `PASS`. Last executable report is v492 and predates v493–v508. В v492 утверждённый V8.13 HTML prototype присутствовал, но visual comparison was not run; MySQL server / Apache configuration / phpMyAdmin / Chrome were then unavailable. Эти сведения исторические, состояние текущего окружения здесь не проверялось.

**Тесты, lint, HTTP, browser, MySQL/phpMyAdmin, migrations, queue/worker, платежи и внешние API не запускались. Production: NOT READY.**
