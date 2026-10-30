# Эксплуатация v519

Базовые supervisor/queue/backup инструкции: OPERATIONS_v517_RU.md и OPERATIONS_v518_RU.md. Новой migration048 нужны права создания временных import tables. Всего42 миграции;033–038 сохраняются как документированный пропуск.

- `php scripts/migrate.php --apply`: применить048 к целевой разрешённой БД перед использованием импорта. Не переносить локальные DEMO-флаги/секреты в production.
- `/aivisiory/batch-imports?project_id=ID&lang=ru`: предоставленные GSC/GA4, CSV или канонический JSON. До50 000 строк/32MiB canonical; UI файл≤16MiB. Пакет≤500строк/512KiB, HTTP≤600kB,≤1000пакетов. Обычный малый анализ остаётся≤1MiB/1000строк.
- Нужны memberships tenant/project/user. Максимум3 активных импорта и60 созданий/user/day. Сервер фиксирует period/currency/context и сверяетsequence/digest; не отправлять credentials вsource_context.
- Для resume повторно выбрать файл. Получение списка/ID не возобновляет чтение файла автоматически. При изменении ранее принятого канонического префикса нужен новый импорт или исправление исходного файла. Нетoriginal-file SHA: chain digest описан вотчёте и зависит отпорядка/границпакетов.
- Finalize требует expected_rows/expected_sequence и создаёт одинPARTIAL отчёт. Повтор не создаёт второй. Никаких wallet/API/provider вызовов. В report сохраняются агрегаты и20preview rows; полный набор не сохраняется. Для повторного анализа нужен источник.
- `php scripts/expire_batch_imports.php 10`: удалить временные hashes/receipts/aggregate state максимум10 просроченныхOPEN sessions и пометитьEXPIRED. Диапазонлимита1–100. Exit0/1,вывод толькоcount. Reports/COMPLETED sessions не удаляются. Примерcron есть вinfra/operations.cron.example,системныйcron не устанавливался. SQL TTL используетUTC.
- При создании новой сессии также очищаются только собственные expiredOPEN imports. Отмена освобождаетвременные данные сразу. Периодическаяочистка всехпользователей требуетнастройки scheduler.
- Validation: run_increment_v519.py внутриrunner; браузер bash scripts/run_browser_audit_v519.sh; check_final_v519.py внутриrunner. Developer Node test: node tests/batch_import_reader_v519.js,продуктуNode не нужен.
- Не удалять source/.local/старые ZIP/MySQL volume. После прогона удаляютсятолько созданные временные runner/browser иPythoncache. Production deploy/реальныеAPI/PayPal не разрешены.

Ограничения: большойnativeGoogleJSON,полныеdimension/factor/recommendation анализы иretention/deletionpolicy ещё не завершены. Полныйсписок:AUDIT_v519_RU.md.
