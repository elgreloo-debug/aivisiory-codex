# Постоянные правила работы Codex и экономии лимита

Добавлено по указанию владельца 4 ноября 2026 года. Эти правила применяются вместе с действующими ограничениями проекта ниже. Более новые явные указания пользователя определяют текущий объём работы.

## Автономность и расход контекста

1. Работай автономно и доводи поставленную задачу до логического завершения в пределах разрешённого объёма. Если есть реальный блокер, точно укажи его; не объявляй незавершённую работу готовой.
2. Минимизируй расход контекста, ненужные действия и повторные запросы. Объединяй независимые чтения и проверки; выводи только нужные фрагменты и краткие результаты.
3. Анализируй только файлы, относящиеся к текущей задаче, её зависимостям и затронутым контрактам. Начинай с известных путей и адресного поиска через `rg`.
4. Не сканируй весь проект повторно без объективной необходимости. Сужай поиск каталогом, именем файла и типом; не перечитывай архивы и исторические отчёты целиком.
5. Используй доступные актуальные результаты предыдущих проверок. Сопоставляй их с изменёнными файлами, версиями методик, схемой и окружением; не выдавай старый результат за новый прогон.
6. Сначала запускай целевые тесты. Расширяй проверку при изменении общего контракта, схемы, безопасности, расчётов или при выявленной регрессии; полный набор запускай при необходимости.
7. Не повторяй одинаковые тесты без изменений в затрагиваемом коде, фикстурах, окружении или иных новых оснований. Исправление текста в одном месте не требует повторного полного прогона несвязанных модулей.
8. Самостоятельно находи и исправляй ошибки. Не запрашивай подтверждение для обычных разрешённых технических действий; сохраняй существующие ограничения для реальных интеграций, денег, production и пользовательских данных.
9. Не выполняй рефакторинг, обновление зависимостей, форматирование или другие изменения вне задачи. Не откатывай чужие и ранее выполненные изменения.
10. Если подход не работает, изучи конкретную ошибку и пересмотри причину. Не повторяй тот же вызов или полный прогон в надежде на другой результат; после исправления сначала проверь упавший сценарий.
11. Сохраняй безопасность, стабильность и качество. Не экономь за счёт отключения защит, ослабления тестов, подгонки ожидаемых результатов или неподтверждённых заявлений о готовности.
12. Предоставляй краткий итог: что изменено, чем проверено и какие существенные ограничения остались. Не дублируй логи, длинную хронологию и уже известные сведения.

## Практические правила экономии лимита

Постоянные инструкции из [CODEX_EFFICIENCY_RU.md](docs/CODEX_EFFICIENCY_RU.md); применять вместе с правилами выше.

1. Начинать с актуального рабочего абзаца AGENTS.md, CURRENT_STATUS_RU.md и конкретного receipt. Исторические отчёты читать только по необходимости.
2. Читать конкретные файлы/участки. В плотных PHP/JS строках извлекать нужный фрагмент: даже `head` или одна строка могут вернуть десятки тысяч символов.
3. Подробные логи сохранять в новый verification-каталог. В чат возвращать итог, число проверок и короткую конкретную ошибку. Не выводить целиком CSV349, контрактный JSON или PDF/base64.
4. Перед тестом закончить связанный набор правок. Сначала целевой тест; после исправления причины — упавший сценарий. Расширять проверку при изменении общих контрактов/данных/безопасности.
5. Сопоставлять актуальность прежних доказательств с зависимостями. Не повторять все тесты и не объявлять старый результат новым прогоном. Не переписывать sealed receipts ради зелёного статуса.
6. Объединять независимые короткие проверки; тяжёлые VFS-контейнеры запускать по одному. Несколько PHP-проверок можно выполнить за один запуск runner с отдельными процессами и кратким итогом.
7. Не делать общий рефакторинг, обновление всех зависимостей, пересборку образов или создание полного ZIP после каждого исправления. Повторно использовать проверенные локальные средства.
8. Сохранять краткое состояние и точный остаток в проекте. Для новой переписки достаточно указать репозиторий/ветку и попросить прочитать AGENTS.md и CURRENT_STATUS_RU.md; копирование всей старой переписки и всех отчётов обычно не требуется.
9. Сохранять изменения в GitHub после логически завершённого проверенного этапа; объединять мелкие правки в один push. Явное указание владельца сохранить немедленно имеет приоритет.
10. Не повторять тесты, полный аудит, сборку или создание ZIP только ради commit/push. Использовать актуальные результаты и кратко проверять состав изменений; обязательные проверки качества не пропускать.
11. Выводить краткий результат Git-операций, без длинных логов и повторного чтения проекта. Сам git push обычно требует мало работы модели; точное списание кредитов неизвестно и не определяется длительностью команды.
12. Отличать лимит Codex от минут GitHub Actions. Не запускать лишние workflow ради сохранения; [skip ci] применять только для допускающих это изменений и поддерживающих его workflow, без обхода обязательных проверок безопасности, качества и правил репозитория.

Сохраняй безопасность и независимые ожидания. Различай статусы: реализовано, ограниченно проверено, полностью принято, требует внешнего доступа или решения.

## Технические инструкции для AIVisiory

- **Стек:** PHP 8.x, PDO и MySQL, Apache, Bootstrap 5.3, обычный JavaScript и CSS. Не заменяй MySQL на MariaDB и не вводи Composer, Node или фреймворк как зависимость продукта. Python и Node используются существующими средствами разработки и тестирования.
- **Навигация:** `src/` — PHP-логика; `public/` — HTTP-страницы, API и клиентские ресурсы; `config/` — JSON-контракты и реестры; `sql/` — миграции; `resources/` — ресурсы, в том числе шрифты PDF; `infra/` — локальное окружение; `scripts/` — команды разработки и проверки. Открывай только относящиеся к задаче разделы.
- **PHP-проверки:** тесты в корне `tests/` — исполняемые PHP-сценарии; не предполагай наличие PHPUnit. Для изменения PHP начни с `php -l` конкретных файлов и соответствующего `php tests/<сценарий>.php`. Полный изолированный запуск — `python3 scripts/run_isolated_php_regression.py --out verification/<новый-каталог>`; он нужен для обоснованной регрессии, а не для каждого изменения.
- **JavaScript и Python:** для изменённого JavaScript применяй `node --check` и подходящий существующий `.js`/`.cjs` тест. Python-сценарии в `scripts/` и `tests/` управляют проверками, HTTP и браузером; выбирай конкретный сценарий. Не устанавливай npm/pip-пакеты ради задачи, если нужное средство уже есть в окружении.
- **Окружение:** при отсутствии подходящего PHP/MySQL на хосте используй имеющиеся образы и `infra/compose.cloud.yml`. Не пересобирай образы и не запускай дополнительные контейнеры без необходимости. Сохраняй существующий тестовый том БД и приватную конфигурацию `.local/`.
- **Интеграционные проверки:** `tests/integration/` содержит MySQL/HTTP-сценарии, `tests/fixtures/` — входы и независимые ожидаемые результаты, `tests/support/` — вспомогательные средства. Тесты с изменением данных разрешены только в явно обозначенной disposable БД `aivisiory_integration_test` с предусмотренными флагами безопасности; очищай только собственные временные записи.
- **Браузер и PDF:** запускай существующий профильный Chromium-сценарий только при затронутом интерфейсе или клиентском поведении. Для изменения PDF проверяй затронутые образцы и локали существующими pypdf/Poppler-сценариями; общий экспорт всех сервисов нужен при обоснованном изменении общего шаблона. Различай синтаксис, структуру, извлечение текста, визуальную проверку и PDF/UA.
- **Схема и контракты:** не меняй применённые миграции и их контрольные суммы, не заполняй исторический пропуск 033–038. Изменения алгоритмов сопровождай подходящей версией методики и адресной проверкой сравнения старых/новых отчётов; сохранённые результаты не переписывай.
- **Безопасность и локали:** сохраняй транзакции, подготовленные SQL-запросы, CSRF, проверку прав и изоляцию проектов. Сохраняй UTF-8 и EN/RU/UA; учитывай существующий внутренний код `uk` и алиас `ua`. Не выводи секреты, токены и содержимое приватных env-файлов.
- **Доказательства:** перед повторным запуском посмотри относящиеся к задаче результаты в `verification/` или `audit/`. Используй новый каталог вывода либо штатную обёртку сохранения исторических артефактов; проверяй, что сценарий действительно уважает параметр каталога. Фиксируй команду, область проверки, результат и основание повторного запуска, не копируя большие логи в чат.
- **Документация:** если задача ограничена документацией или этим файлом, не запускай тестирование приложения, контейнеры, миграции и сборку архивов без отдельной необходимости. Для изменения `AGENTS.md` достаточно проверить внесённый текст и сохранность прежних правил.

## Актуальный рабочий контекст

Текущий этап9 ноября2026: docs/HTML_HARDENING_2026_11_09_RU.md, verification/html-hardening-2026-11-06/receipt.json. HTML envelope metadata/content v2:strict allowlist/no null/URL-binding,10000 raw < budget иreject libxml excessive depth. Методики расчёта прежние, detail.input_contract_version новый. 44policy/78browser/12resource/50HTTP-race checks;12серий с4workers/4sessions+held lock;output guard7. PdfPagination исправляетorphan headers;117PDF/323pages geometry+structure+machineUA1 PASS,987headers retainedcontext. Metadata review6scoped/4partial,global0/35 и0/349 без повышения. Resource proof иunit сохранены6 ноября, HTTP/PDF/финальные проверки9 ноября после восстановления MySQL/scheduler без пересоздания. Собственный HTTP master+4workers остановлены,fixtures удалены. Общую регрессию/1M не повторять без причины.

Предыдущий этап: docs/HTML_LOCAL_REVIEW_2026_11_06_RU.md, verification/html-local-states-2026-11-06/receipt.json. Metadata10gate review:4VERIFIED_LOCAL_SCOPE/6PARTIAL, без full promotions. Исправлены HTML errors/focus/native-invalid и безопасный allowlist INVALID_HTML/INPUT_TOO_LARGE вlocal-reports; прочееINVALID_REQUEST. Metadata/content Chromium states183+API probes27 PASS; content9fixtures/900unit/708MySQL PASS; P1 только2modes23assertions. Scoped axe0; content3PDF machine-UA1+6pages visual; orphan B03 header/evidence остаётся. Firefox/Safari отсутствуют, human screen reader/PDF-UA открыт. Полные0/35,0/349; общийr20 не менять. Авторитетный browser-safe-errors; старые diagnostic/browser-final FAIL не повторять.

Предыдущий фокус: docs/METADATA_LOCAL_ACCEPTANCE_2026_11_06_RU.md, verification/metadata-local-2026-11-06/receipt.json. Metadata supplied HTML: canonical исправлен отдельно от других сервисов, версия metadata-20261106-canonical, включая вложенные diagnostics. 21 oracle/915 unit-UI-PDF/1008 MySQL/45 Chromium checks PASS; scoped axe0; EN/RU/UA PDF visual+machine UA1 PASS. Не объявлять full acceptance: реальный источник и human assistive-technology открыты;0/35 и0/349 сохранены. Не перезапускать прежние проваленные CDP варианты browser/browser-final; успешный browser-check использует textContent для закрытого evidence.

Последний этап: docs/P1_SERVICE_PROTOCOL_2026_11_06_RU.md, verification/p1-services-2026-11-06/receipt.json. P1 выполнен как top-level input/transport/context protocol35сервисов/59режимов, не все числовые/quality predicates. Далее P2. ServiceInputProtocol применяется до normalization в Executor/Store; mobile HTML исправлен, версия mobile-20261106-input-modes. Полная0/35 и0/349, bounded143/206unproven.

Предыдущий этап: docs/P0_SERVICES_2026_11_06_RU.md, verification/p0-services-2026-11-06/receipt.json. P0 COMPLETE_BOUNDED_STAGE; текущий профиль трёх сервисов config/service_p0_contracts_20261106.json. Fix сравнивает реальный baseline producer без подмены версии. Следующий P1; полная0/35 и0/349, bounded143/206unproven.

Следующая работа — docs/SERVICE_GAP_MATRIX_RU.md:35 services/350 open full local gates, P0 выполнен; P1 input-mode protocol выполнен; далее P2 общие лимиты/ACL/replay. Матрица не повышает статусы; app/full regression/1M не повторялись. Правила экономии commit/push выше сохраняются.

Последний этап: A14 supplied URL inventory, docs/URL_INVENTORY_2026_11_06_RU.md, verification/url-inventory-2026-11-06/receipt.json; r20:143bounded/206unproven, полная приёмка0/35 и0/349. Technical SEO версия technical-seo-20261106-inventory; только повторы ссылок, не дубли контента/индекса.

Последний этап: A31/A35, docs/DECLARATION_FACTORS_2026_11_06_RU.md и verification/declarations-final-2026-11-06/receipt.json. Новый bounded-снимок r19:142/349,207unproven; полная приёмка0/35 и0/349. Page SEO метод declaration-factors-20261106; остальные сервисы сохраняют версии.

Последний этап: браузерный upload CSV/NDJSON, docs/BROWSER_UPLOAD_2026_11_06_RU.md; verification/browser-upload-2026-11-06/receipt.json. 45 финальных малых browser checks, один реальный миллионный NDJSON прогон 93,1с; общие 35/349 показатели не повышены. Старые receipt привязаны к прежним снимкам исходников.

Предыдущий этап: восемь локальных задач, docs/EIGHT_TASKS_2026_11_06_RU.md и verification/eight-tasks-2026-11-06/receipt.json. Строгий operations preflight, backup alerts, restore drill, локализованный viewer и две выбранные формы. Текущая очередь — docs/EXECUTION_QUEUE_RU.md. Исторические числа ниже относятся к прежним этапам; общая приёмка остаётся 0/35 и 0/349.

Продолжение6 ноября2026 — потоковый backup: `docs/STREAM_BACKUP_CONTRACT_2026_11_06_RU.md`. Новый aivisiory-stream-v1 (sodium secretstream), без plaintext spool; legacy AIV516/64MiB не изменён. Архив338115826байт восстановлен в свежую изолированную схему:78таблиц,1000000fixture-строк +167остальных, полная проверка данных/FK,≈70с, peakPHP≈16MiB. Codec/tamper/framing и rotation — PASS; общая регрессия472/472 PASS. Ограничения:1GiB archive/4MiB record/512tables/10Mrows; только InnoDB, без views/routines/triggers/events и concurrent DDL. Proofs `verification/stream-backup-2026-11-06/`, `verification/stream-backup-regression-2026-11-06/`.

Реальное локальное расписание переключено на stream-v1 с отдельным приватным ключом. Ключ/архив legacy сохранены; подтверждён actual scheduled authenticated backup77tables/167rows. Rotation не удаляет corrupt/unknown/other-key archives; requires_attention сохраняется. Тестовые данные/restore-схемы/338MB archive удалены только после сверки. Scheduler/MySQL остаются активными; source schema48migrations/77tables. Offsite, ключи вне среды, PITR/failover, productionRPO/RTO и archive legal-hold policy остаются открытыми.

Реестр `verification/acceptance-control-2026-11-06-r17/`:140bounded/209unproven, полная приёмка0/35 и0/349. Миллионный импорт и8скалярных факторов прошлого этапа не повторялись: их алгоритмы/тесты неизменны, hashes проверены; текущие factor root-tests прошли в472. Открыт canonical/native1MJSON; browser CSV/NDJSON upload принят последующим этапом. остальной UI/PDF/a11y/полные35/349 матрицы и fault/load всё ещё открыты. Внешние API/live/production выключены. Экономия: один обоснованный full regression после криптографии; целевые проверки, краткие сводки, без отдельных повторных PDF/browser/1Mimport/ZIP/build.

## Диск и воспроизводимость окружения

- Перед VFS-runner запускай `python3 scripts/check_docker_headroom.py --image <нужный образ>` с доступом к локальному Docker. Это запас для одного дополнительного runner; не запускай несколько тяжёлых VFS-копий одновременно. При ENOSPC сначала аудит, затем исправление причины, а не повтор запуска.
- После нестандартной распаковки проверь `python3 scripts/check_runtime_permissions.py`; `--apply` применяет права только tracked runtime-кода в Git checkout. `.local` и env остаются приватными. Browser tmpfs задан в `infra/compose.browser-runner.yml`.
- Не создавай новый полный ZIP после каждого изменения. Старые внешние экспорты удаляй только после проверки содержимого/версии или полного совпадения с сохранённой копией; записывай durable manifest в новый verification-каталог. Не полагайся на `/tmp` для единственной копии отчёта или исходников.
- Сохраняй текущий том `aivisiory-audit-20261103_db`, даже когда Docker называет его unused. Blanket volume prune запрещён. Старые тестовые тома выводить из эксплуатации только после доказательства назначения, отсутствия подключений и проверки приватного backup.
- Не удаляй VFS-каталоги по размеру/возрасту. Для бесхозных остатков сначала докажи отсутствие ссылок layerdb и активных монтирований. Не удаляй канонические historical fixtures/verification и Git-историю как «старые версии». Предпочитай штатную очистку build cache; `git gc --no-prune` сохраняет историю.

## Сохранённые действующие ограничения и история передачи

Ниже исходные правила сохранены без изменений. Исторические версии, счётчики и длинные списки документов не являются основанием повторно читать весь проект или запускать все проверки. Для текущей задачи выбирай относящиеся к ней инструкции и актуальные доказательства; постоянные ограничения безопасности и архитектуры сохраняются.

Latest continuation: docs/CRAWL_LOCALES_ACCEPTANCE_2026_11_03_RU.md. Bounded independent factor proofs:78/349;271 not proven. Full acceptance0/35 and0/349, NO-GO. Crawl A05/A06/A32 bind supplied file hashes; robots429 stays unavailable. Imported-factor display dictionary covers35 source-specific contexts only; never apply imported width semantics to HTML I01. Workbench version service-workbench-20261103-crawl. Evidence:verification/crawl-locales-2026-11-03.
Latest semantic increment: docs/SEMANTIC_ACCEPTANCE_2026_11_03_RU.md. Current proof:35 bounded service contracts,75 unique bounded factors (58+17),274 without independent calculation proof. Full acceptance still0/35 and0/349. Workbench version service-workbench-20261103-factors. New evidence:verification/semantic-acceptance-2026-11-03. Never count unknown-source safety tests as implementations.
Latest offline continuation: docs/OFFLINE_LIFECYCLE_2026_11_03_RU.md. Current migrations:45 (001–032,039–051). Privacy tests use disposable records only; never delete user source/data. No real integrations. Previous continuation notes below are historical.
Latest continuation: docs/LOCAL_DEVELOPMENT_2026_11_03_RU.md. Current migrations:44 (001–032,039–050). Read verification/native-stream-factors-2026-11-03 and verification/tagged-pdf-2026-11-03. Native/canonical JSON >16MiB streams within64MiB/50k rows/32MiB normalized caps. Audit events persist atomically with archive/restore, no-op replays do not add events. GA4 net revenue is signed integer minor units; attributed events allow max6 decimals with exact addition/precision rejection; session conversion counts remain integers. Tagged ServiceWorkbench PDFs are not PDF/UA-certified. Full acceptance remains0/35 and0/349, production NO-GO. Earlier43-migration notes below are historical snapshots.

Latest local increment: docs/COMPARISON_REASONS_2026_11_03_RU.md; top-level comparison explanations in HTML/JS/PDF, with immutable persisted reports. Evidence under verification/comparison-reasons-2026-11-03. The 417-suite count in the previous full audit is a historical snapshot; use the latest increment report for current regression.

Current audit (2026-11-03): read docs/FULL_AUDIT_2026_11_03_RU.md and docs/USER_WORK_PLAN_RU.md first. Current schema has 43 migrations (001–032,039–049). Evidence: verification/audit-2026-11-03; 417 root suites PASS does not certify 35 services or 349 factors. Historical v520 notes below remain historical.

# Current handoff — v520

Latest v520 implementation notes supersede historical v515–519 notes below. Start with docs/AUDIT_v520_RU.md.

Read README.md, docs/FULL_PROJECT_AUDIT.md, docs/DEFECT_REGISTER.md, docs/TEST_RESULTS.md, docs/LAUNCH_BLOCKERS.md and verification/v520/gates.json. Current evidence is local and bounded. NO-GO for client production; zero fully certified services/factors. Never infer factor functionality from an ID, file or registry row.

Preserve PHP 8.x, MySQL/PDO (not MariaDB), Apache, Bootstrap 5.3 and vanilla JavaScript; no Composer/Node/frameworks in the product. Keep one shared client interface, EN/RU/UA, all 35 services and 349 factors, USD pay-as-you-go, $10 minimum top-up and 70% target margin. Do not add Business/Professional/Agency modes. The latest user's explicit instruction supersedes historical mode descriptions in the immutable master prompt.

Immutable requirements: docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt and docs/FINAL_MASTER_PROMPT_2026-10-28_SOURCE.txt. Immutable approved design: docs/design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html. See docs/ORIGINAL_PROMPT_COMPLIANCE.md for hashes. Do not replace the prototype or fabricate migrations 033–038. Keep historical verification unchanged; the v513 regression wrapper preserves overwritten historical artifacts separately before restoring them.

Each cloud task is already isolated: use the existing checkout and extracted source; do not create a Git worktree unless requested. Setup/start/validation: bash scripts/cloud_dev_v513.sh install|up|test|browser-install|browser. .local contains disposable local secrets and must stay outside archives/Git. Never print credentials or env dumps. No production DB/data/deploy, real external providers, OAuth or payments without separate explicit authorization. Existing credentials are not approval. Do not activate prices without verified costs and owner approval.

Current local fixes and their tests are in docs/CHANGELOG.md. Source status, static checks, bounded executable acceptance and full end-to-end certification must remain distinct. Read remaining local implementation work and external prerequisites in docs/REMAINING_TO_LAUNCH.md before planning the next increment.

Latest audit/fixes and cleanup: docs/AUDIT_v514_RU.md, docs/CLEANUP_v514_RU.md. Preserve the test DB volume and current .local credentials. Remove test browser/runner containers after runs; do not rebuild images unnecessarily. Full E2E acceptance remains incomplete.

Current increment: docs/AUDIT_v515_RU.md and OPERATIONS_v515_RU.md, verification/v515. Workbench report-* jobs use reserved IDs and immutable input validation, never accept arbitrary HTTP enqueue envelopes. Fixed price registry stays empty. Refund is internal wallet credit, not PayPal refund. 38 bounded independent local factor tests do not certify full factors. Shared V8.13 chrome covers content-backed public pages; blog/customer/admin exact visual parity remains open.

Current v516: read docs/AUDIT_v516_RU.md and docs/OPERATIONS_v516_RU.md. Migration046 adds a bounded2MiB store; preserve legacy31 and gaps33–38. Run queued local jobs through JobSupervisor; only confirmed dead child permits timeout failure/release, uncertain RUNNING needs review. Never invoke run_claimed_job.php directly or supply HTTP commands. Backups are AES-GCM local logical snapshots; restore only creates fresh aivisiory_restore_HEX12 schemas. Native Google JSON is supplied data, never verified API evidence.52 bounded observation oracles do not certify349 factors. Current source/binary/PDF/browser gates are in verification/v516.

Current v517: docs/AUDIT_v517_RU.md and OPERATIONS_v517_RU.md. Local DEMO billing requires ENV=test, explicit YES and exact disposable DB. Never enable it in production. Migration047 adds atomic operator refund audit. /admin/refunds requires platform TOTP; auditor is read-only; current enabled/role checked in DB. Never release uncertain RUNNING without confirmed stop. Quote/consent tokens must not survive navigation. Backup rotation verifies GCM as well as SHA; preserve damaged/unowned archives. Current tests in verification/v517;411 root suites,226 customer browser checks are bounded, not full acceptance.

Current v518: docs/AUDIT_v518_RU.md. OperatorWalletQuery provides20-row filtered/paginated operations and scoped audit; check DBenabled/role for reads. Preserve literal query semantics and prepared SQL. Fully refunded/cancelled operations are read-only in UI. HttpFactorEvidence validates headers/timings/Location chain and excludes304 from redirect counts; supplied captures are not live verified.58 bounded factorIDs do not certify full349. See v518 evidence and remaining tasks.

Current v519: read docs/AUDIT_v519_RU.md and OPERATIONS_v519_RU.md. Migration048 adds bounded batch imports;42 migrations with033–038 gap. BatchImport supports supplied GSC/GA4 aggregates,50k rows/32MiB,500rows/chunk,1000chunks,3active/user,24h TTL. Canonical JSON only for large inputs; no full provider/dimension/factor analysis. Preserve atomic row-identity dedup/receipts/aggregate updates and completion counts. Report stores aggregates/20preview rows; do not claim full raw input retention. Batch reports cannot prepare paid workbench jobs. Only trusted CLI expire_batch_imports.php cleans expiredOPEN states; never erase completed reports. Current414root/58HTTP/239browser evidence is bounded.

Current v520: docs/AUDIT_v520_RU.md and OPERATIONS_v520_RU.md. NativeBatchImport accepts contextual Google envelopes, not live verified API data. Bind immutable header+expected file rows; global rowCount must not be compared to individual chunks. Preserve JSON object-key-order-independent equality with strict scalar/list semantics. Source loss/sampling/threshold flags must remain conservative. New reader profile200k; legacy v519 without profile400k for replay. Workbench/batch versionsv520; old reports remain read-only/comparison guarded. No new migrations;42 total.415root/70HTTP/51import/246browser evidence remains bounded.

Current v521: docs/AUDIT_v521_RU.md. A completed supplied aggregate report may be deleted only by its current owner in the same project through BatchImport::deleteCompleted; ordinary reports and alerts are protected. Trusted CLI purge_import_metadata.php only purges CANCELLED/EXPIRED import metadata after retention; it never deletes completed reports and is not installed as cron. 9 disposable integration checks and v520 final static/integration gate PASS. Client production remains NO-GO.

User-directed continuation (2026-11-03): read docs/USER_WORK_PLAN_RU.md for the complete 14-part scope and docs/STREAMING_JSON_INCREMENT_RU.md for the bounded canonical streaming change. Do not infer a release version from this increment. The user referenced AIVisiory_current_v523.zip, but that archive was absent from the attached filesystem when checked; do not claim to have integrated or validated it. Existing v523-named files are not proof of archive equality. Full acceptance remains 0/35 and 0/349.

V523 recovery update: docs/V523_ARCHIVE_RECOVERY_RU.md records reconstruction of /workspace/deliverables/AIVisiory_current_v523.zip from committed source 7b39097. It is not the retrieved original; byte identity to the previous conversation artifact is unverified. Current working-tree edits were preserved, not included in the recovered archive.
