# AIVisiory — рабочая версия

[Порядок разработки](docs/AUTONOMOUS_DEVELOPMENT.md) · [Текущее состояние](docs/LAUNCH_REPORT_RU.md) · [Очередь](docs/LAUNCH_PRIORITY_PLAN_RU.md)

## Историческая поставка v520

**Клиентский production: NO-GO.** Полный отчёт: [AUDIT_v520_RU.md](docs/AUDIT_v520_RU.md). Эксплуатация: [OPERATIONS_v520_RU.md](docs/OPERATIONS_v520_RU.md). Предыдущее состояние сохранено в `docs/history/v519-before-v520/`.

PHP8.x, MySQL/PDO, Apache, Bootstrap5.3, vanilla JavaScript, EN/RU/UA; единый интерфейс,35 сервисов и349 факторов. Исходные требования иV8.13 сохранены. USD pay-as-you-go, минимум пополнения10 USD, целевая маржа70%; коммерческие цены не утверждены.

Новое v520: пакетный импорт контекстных Google GSC/GA4 JSON — provider/period/request_context/response, автозаполнение метаданных, глобальный rowCount, sampling/threshold/data-loss flags, проверка ресурса/валюты/timezone. Это предоставленные данные, не настоящий Google API. CSV и канонический JSON сохранены. Исправлено сравнение JSON после нормализации MySQL; legacyv519 sessions сохраняют старые границы пакетов.

Импорт: `/aivisiory/batch-imports?project_id=ID`, до50 000 строк/32MiB canonical data,16MiB файл вUI,500 строк в пакете. Есть pause/reload/resume/cancel иatomic dedup/replay. Отчёт хранит агрегаты всех принятых строк и максимум20 preview rows; полный вход не сохраняется. Нет полного breakdown/recommendation/factor анализа больших наборов. JSON разбирается целиком в пределах лимита; потоковыйJSON остаётся задачей.

Проверки:415 root PHP suites,26 native semantic assertions,51 import integration checks,70 HTTP и246 Chromium checks. Evidence: `verification/v520/`.58 частичных факторных наблюдений не равны полным349 факторам; полностью принятых сервисов/факторов0. Нагрузка7200jobs/4workers — evidencev517; worker не менялся и этот прогон не повторялся.

Локально: `bash scripts/cloud_dev_v513.sh install`, затем `up`; настроенный изолированный runner применяет `php scripts/migrate.php --apply`. Всего42 миграции с документированным пропуском033–038, новыхSQL вv520 нет. Аудит: `python3 scripts/run_increment_v520.py` внутриrunner; браузер: `bash scripts/run_browser_audit_v520.sh`; итог: `python3 scripts/check_final_v520.py` внутриrunner. Node используется только в developer reader tests, продукту не нужен.

Сохранить .local, исходники, архивы и томБД. Секреты/env/cache не включаются вZIP. Реальные API/OAuth/PayPal/deployment не разрешены и не включены; коммерческий реестр цен пуст. Работающие DEMO workflow/возвраты/импорты не заменяют полную приёмку перед запуском.
