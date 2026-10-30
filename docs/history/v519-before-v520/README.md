# AIVisiory — локальная поставка v519

**Клиентский production: NO-GO.** Полный отчёт о сделанном и оставшихся работах: [AUDIT_v519_RU.md](docs/AUDIT_v519_RU.md). Эксплуатация: [OPERATIONS_v519_RU.md](docs/OPERATIONS_v519_RU.md). Предыдущее состояние сохранено в `docs/history/v518-before-v519/`.

PHP8.x, MySQL/PDO, Apache, Bootstrap5.3, vanilla JavaScript, EN/RU/UA; единый интерфейс,35 сервисов,349 факторов. Исходные требования иV8.13 сохранены. Коммерческий принцип: USD pay-as-you-go, минимум пополнения10 USD и целевая маржа70%; цены ещё не утверждены.

Новое: `/aivisiory/batch-imports?project_id=ID`. CSV читается потоком, канонический JSON — пакетами. До50 000 строк/32MiB canonical input,16MiB файл вUI,500 строк в пакете. Есть пауза, восстановление после перезагрузки, отмена, atomic dedup/replay, scoped memberships иTTL cleanup. Отчёт содержит агрегаты всех принятых строк и максимум20 preview rows; полный вход не сохраняется. Нет полного dimension/factor/recommendation анализа, большогоnativeGoogleJSON или платного задания из агрегатного отчёта.

Проверки:414 root PHP suites,38 проверок пакетного импорта на реальной БД (включая50 000 строк),58 HTTP и239 Chromium-проверок. Результаты в `verification/v519/`. Нагрузка7200 jobs/4workers — evidencev517; worker не менялся и этот прогон не повторялся.58 частичных факторных наблюдений не равны полным349 факторам; полностью сертифицированных сервисов/факторов0.

Локальный стенд: `bash scripts/cloud_dev_v513.sh install`, затем `up`. Применить миграции `php scripts/migrate.php --apply` в настроенном изолированном runner; всего42, пропуски033–038 сохранены. Аудит: `python3 scripts/run_increment_v519.py` внутриrunner, браузер: `bash scripts/run_browser_audit_v519.sh`, итоговые проверки: `python3 scripts/check_final_v519.py` внутриrunner. Node нужен только для developer-test `tests/batch_import_reader_v519.js`, продукту он не нужен.

Секреты в исключённом `.local/cloud-test.env`; web/БД находятся во внутренней сети. Сохранить `.local`, исходники, архивы и томБД. ВZIP не включаются секреты/env/cache. Реальные API/OAuth/PayPal/deployment не разрешены и не включены; коммерческий реестр цен пуст. Работающий DEMO workflow, операторские возвраты и очередь не заменяют полную приёмку перед запуском.
