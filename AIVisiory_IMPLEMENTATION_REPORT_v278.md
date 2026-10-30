# AIVisiory v278 — исправления аудита и продолжение разработки

Дата26.10.2026. Это полный исходный проект после реализации части62 обязательных пакетов из аудита v277. **Весь запрос о полном рабочем запуске ещё не выполнен. Готовность к production НЕ подтверждена.** Все349 факторов и35 сервисов остаются обязательными.

## Выполнено и проверено

Закрыты восемь проваленных semantic-проверок D01–D06,D09,D10: сохранён critical/P0 и порядок, корректны фактор/категория, типизирована scalar-leaf provenance вложенных метрик, before/after/change periods при наличии предоставленных периодов, проценты имеют unit=percent, импортные AI-метрики используют даты наблюдений, пустые заказы/ссылки становятся NEEDS_DATA/null вместо выдуманного0, PDF не преобразует массивы в Array. Старые JSON-отчёты остаются читаемыми и экспортируемыми. Дополнительно устранено PHP-предупреждение общей фабрики при отсутствии draft_sources для импортированных findings.

Для before/after допустимы baseline_period и current_period с ISO start/end, без перекрытия. Если период источника не предоставлен, он честно помечен SOURCE_PERIOD_NOT_PROVIDED; анализ не выдумывает его из даты обработки. Исходные вложенные metrics сохраняются ради совместимости; клиентский контракт metric_provenance содержит скалярные листья с путями gsc.clicks.before и аналогичными.

SSR/JavaScript/PDF показывают читаемые значения/единицы/периоды и общие labels EN/RU/UA. Технические детали остаются раскрываемыми; это не завершение всех клиентских форм и полной локализации всех raw evidence.

Добавлен клиентский мониторинг: форма правил без ручного JSON, получение собственных правил и проектных alerts с пагинацией, остановка/возобновление с серверным ACL, ссылка на отчёт-источник. Повтор после потери ответа сохраняет request_key и не создаёт дубликат. Worker проверен на новом измерении, неизвестной метрике и неизменившемся источнике. Уведомления локальные, без SMTP/remote refresh. Фактический production cron остаётся открытым.

Добавлены read-only CLI deployment_preflight_v278.php и актуальная инструкция OPERATIONS_v278.md; исправлен Oracle-only комментарий Compose примера без изменения политики совместимости. Preflight проверяет реальные CLI extensions/config и по --database реальное соединение/список миграций без вывода секретов; это не product release approval. В текущем окружении ожидаемо ENVIRONMENT_BLOCKED: production конфигурация не установлена.

Выполнен настоящий dump/restore локальной disposable базы с vendor client. Все таблицы совпали по количеству и хешам записей; отдельно проверены integer cents, кириллица и binary bytes. Дамп временный и приватный, после теста удалён. Проверка целевого production MySQL/внешних backup storage/реального аварийного восстановления этим не закрыта.

История старых аудитов убрана из рабочего исходного архива; исходники, функции, тесты,35service registry и все28миграций сохранены. Переписаны текущие README/master addendum/mandatory continuation, оставлены актуальные evidence v278. Совместимые числовые имена классов/тестов не являются копиями старых приложений и не удалялись. Один старый inventory JSON сохранён как fixture существующего regression test, не как доказательство готовности.

## Фактические результаты

| Проверка | Результат | Ограничение |
|---|---|---|
| PHP regression очищенной сборки | {'PASS': 221, 'PARTIAL': 1} |1PARTIAL — live cURL proxy guard branch не запускалась |
| PHP lint |PASS 458 файлов|0 ошибок |
| Новые semantic tests |PASS747 утверждений|Включены в PHP suite, не отдельные747сервисов |
| PDF |PASS117 сочетаний39операций×3языка, legacy, multi-page|117 тестов в памяти +3визуально проверенных образца, не все реальные будущие payloads |
| Старые diagnostic tests |PASS724 утверждения|Включены в общую регрессию |
| DB/integration runner |PASS24 этапа|Установка баз включена в24, не24полных journeys |
| Новый HTTP/PDO workflow |PASS 277 проверок|Реальная локальная БД/HTTP, импортированные данные |
| Новый мониторинг DOM+HTTP |PASS7|jsdom, не реальный browser |
| Backup/restore |PASS6|Локальная MariaDB10.11.14, не целевой MySQL |
| Python |PASS15наборов|Повторены на очищенной сборке |
| Восемь FAIL аудита |Все теперь PASS|D07/D08 также PASS;10probes не означают10бывших ошибок |
| Chrome binary |Версия PASS после повторной распаковки|Файл ранее был обрезан; runtime исправлен |
| Browser E2E |BLOCKED|Chrome launch134: Unix socket Operation not permitted; реальных browser journeys нет |
| Target MySQL |BLOCKED/NOT_TESTED|phpMyAdmin — интерфейс администрирования; actual variant всё ещё MariaDB |
| Groq |BLOCKED|Доступного ключа в окружении нет; разрешение пользователя сохраняется |
| Другие внешние API |SKIP|Отложены до основной разработки; вызовов не было |

Цифры пересекаются: semantic/diagnostic suites входят в221PASS;39операций и часть UI tests входят в HTTP workflow. Не складывать их в процент готовности. PDF render proof не равен полному browser render proof. Chrome --version не выдаётся за браузерный тест.

## Изменённые места

src/ServiceWorkbench/MetricContract.php, RecommendationPolicy.php, MetricText.php, MonitoringStore.php, MonitoringView.php — новые. Executor.php — версияservice-workbench-v278 и новая семантика; View.php/Pdf.php — безопасные читаемые метрики и старые отчёты; src/Audit/DiagnosticReport.php — безопасное отсутствие черновиков; public/api/local_reports.php — мониторинг get/toggle с ACL; public/analysis_workspace.php — monitor panel/config; public/assets/js/monitoring.js — новый, service-workbench.js — readable metrics. Добавлен config/factors.json с349идентификаторами из обязательного перечня.28миграций иconfig/services.json не менялись.

Tests: service_semantics_v278.php; integration/service_workflow_v278.py; monitoring_dom_v278.cjs; backup_restore_v278.py. Existing v276 tests preserved. Operations script and current master/README updated. V8.13/public CSS unchanged; original runtime code retained. Нет Node/Composer production dependency, платных вызовов и списаний за импорт.

## Что всё ещё требуется до запуска

Актуальный реестр содержит62 исходных пакета с состояниями: {'IMPLEMENTED_AND_LOCALLY_TESTED': 8, 'OPEN': 40, 'OPEN; LIVE_TEST_DEFERRED': 5, 'PARTIAL': 7, 'BLOCKED_TARGET_ENVIRONMENT': 1, 'BLOCKED_BROWSER_ENVIRONMENT': 1}. Восемь исправлений реализованы и локально проверены; частичный прогресс UI/monitoring/export/operations не превращён в завершение всей функции.

Обязательные незакрытые направления:

1. Полные алгоритмы и доказательства349факторов:114PARTIAL,198NOT_IMPLEMENTED,36NEEDS_CONNECTION,1MOCK_ONLY; полностью принятых0. Этот этап исправил общие ошибки, но не добавил полного контентного/CRO/AI/EEAT алгоритма для сотен факторов.
2. Полный платный customer pipeline QUOTE→CONFIRM→RESERVE→RUN→CHARGE→RELEASE по35сервисам, verified fresh tariffs, actual provider costs/fees/margin70%, failure/replay/reconciliation orchestration. Старые wallet tests проходят, но Workbench остаётся NOT_BILLABLE.
3. Полное PayPal top-up/capture/webhook/refund/chargeback/reconciliation и реальные account mail delivery. Ни наличие adapter contract, ни local outbox не являются рабочим платежом/SMTP.
4. Полные Keyword Research, Cannibalization, Attribution, SEO Copilot; глубокий competitor/backlinks/content/intent/CRO/page-type/local/international/schema/growth анализ и корректные readiness/observed/versioned scores.
5. Предметные готовые изменения и проверка исправлений по всем применимым факторам; понятные формы всех сервисов, полная локализация/UX и совместимость старого/нового service routing.
6. Завершение core, затем real read-only GSC/GA4/project OAuth/property refresh/revoke, DataForSEO/PSI/AI sources, actual citation observations; контролируемая Groq проверка только когда ключ безопасно доступен. Другие live подключения остаются в установленном порядке.
7. Целевой MySQL, настоящий desktop/mobile browser, production DNS/TLS, security/permissions/secret rotation, performance/queue recovery и все38приёмочных сценариев без некорректного расширения bounded PASS.
8. Production hosting, реальные cron/queue/SMTP/remote-data refresh/delivery, offsite backup/restore/rollback, observability/support/privacy/retention и финальная приёмка владельцем.

Не утверждаю, что осталось лишь подключить API. Внутренняя разработка также остаётся открытой; проект не переведён вready. Дальнейшая работа должна идти поremaining_tasks.csv и полному349-factor matrix, не повторяя уже исправленные восемь дефектов.

## Использование

Начните с README.md и docs/OPERATIONS_v278.md. Все28миграций обязательны; новых миграций этот выпуск не добавляет. `php scripts/deployment_preflight_v278.php --database` — конфигурационная проверка, не запуск платежей. `php -d zend.assertions=1 -d assert.exception=1 tests/service_semantics_v278.php` — смысловые regression tests. `python scripts/audit_v278.py` — PHP suites+lint. Destructive integration/restore tests допускаются только с явно выделенными disposable БД и env.

Проверки monitor endpoint: GET /api/local-reports?report_kind=service&project_id=ID&monitor_action=rules|alerts&page=N; POST JSON csrf/project_id/report_kind=service/monitor_action=toggle/monitor_id/enabled:boolean. Изменять правило может только его владелец с действующим доступом к проекту. Никаких внешних сообщений эта функция не отправляет.

Полный исходный архив и отчёт относятся кv278, а не к завершённому production релизу. Исходный пользовательский промпт и егоSHA256 сохранены: e4b9b25fc3a2ded36ef3e25797e67e46241d4ce96253c232c0343f7d34e858dc.
