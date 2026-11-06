# AIVisiory — текущее состояние на 5 ноября 2026

Продолжение6 ноября2026 — потоковый backup: `docs/STREAM_BACKUP_CONTRACT_2026_11_06_RU.md`. Новый aivisiory-stream-v1 (sodium secretstream), без plaintext spool; legacy AIV516/64MiB не изменён. Архив338115826байт восстановлен в свежую изолированную схему:78таблиц,1000000fixture-строк +167остальных, полная проверка данных/FK,≈70с, peakPHP≈16MiB. Codec/tamper/framing и rotation — PASS; общая регрессия472/472 PASS. Ограничения:1GiB archive/4MiB record/512tables/10Mrows; только InnoDB, без views/routines/triggers/events и concurrent DDL. Proofs `verification/stream-backup-2026-11-06/`, `verification/stream-backup-regression-2026-11-06/`.

Реальное локальное расписание переключено на stream-v1 с отдельным приватным ключом. Ключ/архив legacy сохранены; подтверждён actual scheduled authenticated backup77tables/167rows. Rotation не удаляет corrupt/unknown/other-key archives; requires_attention сохраняется. Тестовые данные/restore-схемы/338MB archive удалены только после сверки. Scheduler/MySQL остаются активными; source schema48migrations/77tables. Offsite, ключи вне среды, PITR/failover, productionRPO/RTO и archive legal-hold policy остаются открытыми.

Реестр `verification/acceptance-control-2026-11-06-r17/`:140bounded/209unproven, полная приёмка0/35 и0/349. Миллионный импорт и8скалярных факторов прошлого этапа не повторялись: их алгоритмы/тесты неизменны, hashes проверены; текущие factor root-tests прошли в472. Браузерный upload/resume1M, canonical/native1MJSON, остальной UI/PDF/a11y/полные35/349 матрицы и fault/load всё ещё открыты. Внешние API/live/production выключены. Экономия: один обоснованный full regression после криптографии; целевые проверки, краткие сводки, без отдельных повторных PDF/browser/1Mimport/ZIP/build.

Предыдущие этапы ниже сохранены как история.

Продолжение6 ноября2026: успешный отдельный локальный путь `LargeDataset` для GSC/GA4. На реальной MySQL сохранены1000000строк/2000частей, проверены resume, точные суммы, разрез и8 существующих скалярных факторов, индексированный курсор и удаление своих данных. Сценарий≈93с, CLI memory_limit96MiB. CSV/NDJSON reader, owner/project ACL, CSRF и подтверждённое удаление проверены. Контракт: `docs/LARGE_DATASET_CONTRACT_2026_11_06_RU.md`; proofs `verification/large-datasets-2026-11-05/` (этап начат5-го, завершён6-го). HTTP/API — локальный, внешние провайдеры не вызывались. По умолчанию функция выключена, только AIVISIORY_ENV=test + AIVISIORY_LARGE_DATASET_ENABLED=YES. Старые50k/32MiB лимиты не изменены. Миграций48, таблиц77.

Общая регрессия:469PASS/1FAIL, затем единственный lifecycle UI тест исправлен и целево PASS; эффективное покрытие470PASS с сохранением исходного отчёта. Не повторять весь набор без новых оснований. Схема удаления проекта учитывает новые строки/части; OPEN блокирует purge/account closure, legal hold сохраняется; UI локализует отдельную категорию данных. MySQL/планировщик восстановлены после простоя с прежним томом. Собственные миллионные данные удалены; страницы двух подтверждённо пустых новых child-таблиц освобождены, другие данные/тома сохранены.

Текущий реестр `verification/acceptance-control-2026-11-06-r16/`:140 bounded/209 unproven, полная приёмка0/35 и0/349. Матрица350критериев/39Workbench-ветвей +2 отдельных локальных интерфейса больших данных; полные критерии открыты. Браузерная загрузка1M, canonical/native Google JSON масштаба1M, полный UI/PDF/349factor analysis, soak/fault/concurrency и production остаются открытыми. Legacy backup64MiB не покрывает полный миллионный набор; новая функция не разрешена для production. API/live/production по-прежнему выключены. Следующий этап — браузерный streaming/resume и безопасный large backup; не выдавать backend million test за завершение всего пользовательского плана.

Предыдущие этапы ниже сохранены как история.

Текущее продолжение5 ноября2026: `docs/OFFLINE_ACCEPTANCE_PROGRESS_2026_11_05_RU.md`. Новая ветвь `technical_seo.site_graph`, методика `site-graph-20261105`,7 новых ограниченных факторов A18/A19/E06/E07/E10/A30/B20. Независимые oracle67, chain115, реальный MySQL/retention18, Chromium84, нагрузка5000nodes/50000edges и operator10000operations+10000auditrows20assertions — PASS. Общая регрессия469/469 PASS. Матрица35 сервисов:350 открытых критериев,39 заявленных ветвей; общий исполняемый набор1598assertions PASS, не полная приёмка ветвей. PDF4/20pages: machine и ограниченный визуальный просмотр Codex; ручная экспертная/assistive проверка открыта. Реестр `verification/acceptance-control-2026-11-05-r15/`:140 bounded/209 unproven (40,11%), полная приёмка0/35 и0/349. Доказательства `verification/site-graph-2026-11-05/`, `verification/site-graph-regression-2026-11-05/`, `verification/service-matrix-run-2026-11-05/`.

Миграция053 добавляет отдельные действия аудита истечения/очистки импортов;47 SQL/74 таблицы. Scheduler и MySQL активны; новая задача import_retention выполняет только read-only preview, удаления по расписанию не включены. Импорт миллиона строк не поддержан: lazy1M fixture проверяет раннее отклонение по лимиту50k и отмену чтения; ограничения1MiB workbench/512KiB report/32MiB normalized batch не повышать без архитектуры/нагрузки. Полный остаток остаётся в EXECUTION_QUEUE_RU.md; внешние API/live и production выключены, NO-GO. Не повторять469тестов без новых изменений общего кода. Исторические receipts не переписывать; текущий site-graph receipt заново подтверждает55 прежних HTML/schema факторов и7 новых, не повышая полную приёмку.


Актуальный проект находится в ветке `codex/aivisiory-r8-2026-11-04`. Имя ветки историческое; локальные устаревшие дистрибутивы удалены. [Скачать текущую версию](DOWNLOAD_RU.md).

- [Последнее исправление HTTP-наблюдений ссылок](docs/LINK_RESPONSES_2026_11_05_RU.md)
- [Практическая экономия лимита Codex](docs/CODEX_EFFICIENCY_RU.md)
- [Оценка проекта и полный остаток](docs/PROJECT_ASSESSMENT_2026_11_05_RU.md)
- [Контракт нового сравнения разрезов](docs/DATASET_COMPARISON_CONTRACT_2026_11_05_RU.md)
- [Текущее состояние и доказательства](docs/CURRENT_STATUS_RU.md)
- [Полный отчёт последнего этапа и остаток](docs/LOCAL_DEVELOPMENT_REPORT_2026_11_05_RU.md)
- [Очередь разработки](docs/EXECUTION_QUEUE_RU.md)
- [Аудит диска/Docker, результаты проверок и запуск окружения](docs/DISK_CLEANUP_2026_11_05_RU.md)
- [Полный исходный план](docs/USER_WORK_PLAN_RU.md)

Дисковый блокер устранён. После очистки прошли проверки восстановления окружения; следующий этап добавил771+99 Chromium,93 MySQL и147 machine PDF/UA. Исправлены Unicode PDF и21 HTML-наблюдение, Apache EN/RU/UA и приватные HTTP-пути проверены. Тестовые контейнеры после проверки убраны; актуальный том БД и приватные настройки сохранены. Снимок контроля: `verification/acceptance-control-2026-11-05-r13/`.

Добавлено авторизованное сравнение сохранённых разрезов GSC/GA4 с фильтрами, пагинацией и PDF; без записи результатов, внешних запросов и списаний. Границы: полные наборы до 1000 строк, 25 групп на страницу.

Независимые ограниченные доказательства есть для133/349 факторов;216 ещё без такого доказательства. Полная приёмка остаётся0/35 сервисов и0/349 факторов; production NO-GO. Реальные внешние интеграции не включены. Workbench: `service-workbench-20261105-html`.

Стек: PHP8.x, MySQL/PDO, Apache, Bootstrap5.3, обычные JavaScript/CSS. Продукт не требует Composer/Node/framework runtime. Локали EN/RU/UA, внутренний код украинского — `uk`.

При работе соблюдать [AGENTS.md](AGENTS.md). Перед новым VFS-runner проверить `scripts/check_docker_headroom.py`; после нестандартной распаковки — `scripts/check_runtime_permissions.py`. История Git и канонические доказательства сохраняются; не создавать полный ZIP на каждом небольшом шаге и не удалять текущий DB-том по признаку unused.

Прежние README, поставки и числа доступны в Git-истории. Официальные требования и утверждённый дизайн остаются в `docs/`; приватные env, ключи и резервные архивы в Git не включаются.

## Текущее локальное состояние

Актуальное продолжение — 5 ноября 2026: исправлены12 конкретных технических замечаний аудита. Полная изолированная PHP-регрессия465/465 PASS; текущие163 PDF прошли машинные проверки (не полная визуальная/экспертная приёмка). Новые доказательства: `verification/audit-fixes-2026-11-05/`, `verification/acceptance-refresh-2026-11-05/`; реестр `verification/acceptance-control-2026-11-05-r14/`. Контрольные суммы SQL сохраняются отдельной миграцией052:46 миграций/74 таблицы; старый baseline явно помечен, не считается ретроспективной проверкой. Локальный scheduler реально работает: health60с, backup24ч, ротация2 собственных тестовых копий; MySQL и scheduler намеренно оставлены активными. Подробности: `docs/OPERATIONS_CURRENT_RU.md`. Backup сохраняет лимит64MiB; production DR/offsite/PITR не приняты.

Прогресс12/12 относится только к перечисленным замечаниям аудита. Полностью приняты0/35 сервисов и0/349 факторов;133/349 (38,11%) имеют ограниченные расчётные доказательства,216 ещё не имеют. Все возможные работы без API не завершены. Открыты полные локальные матрицы, факторные спецификации, большие импорты, остальной UI/доступность, ручная PDF-приёмка, retention, fault/load и операторские сценарии. Внешние API и live-платежи выключены; production NO-GO. Не повторять полный прогон без изменений; Python launcher `scripts/run_isolated_php_regression.py` сохраняет исторические proofs и выводит результаты в новый каталог.
