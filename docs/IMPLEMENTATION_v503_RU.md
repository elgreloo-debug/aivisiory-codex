# Разработка v503 — расширенные статические контракты и выдача рекомендаций

## Изменения в коде

- Service Workbench теперь читает формы из `config/service_io_contracts_v503.json`. Для известных branch outputs добавлены service-specific detail schemas; нереконсилированные nested inputs/outputs явно помечены, вместо ложного общего `{rows:[]}` контракта.
- Исторические и новые рекомендации в Workbench HTML, PDF и динамическом JS выводе показывают доступные поля: оценочный эффект, усилия, уверенность, зависимости, стоимость если задана, метод проверки, статус, даты, версию анализа и источник данных. Отсутствующие поля не создаются автоматически.
- Созданы статические v503 контракты реестра SEO-факторов, стоимости/оценки, allowlist Table API, HTML evidence pipeline и fail-closed состояния провайдеров.
- Подготовлен генератор v503 traceability и сформированы полные строки для 349 факторов и 35 сервисов, 245 service-stage placeholders и 2,792 factor-stage placeholders. В матрицах источники и кодовые пути обозначены как кандидаты там, где точное соответствие не сверено; статусы не являются PASS.
- Импорт v503 расширен для пользовательских CSV с keyword sets (`competitor_analysis`, `content_gaps`), временных рядов (`decline_detection`, `growth_opportunities`) и `action_plan` findings; области и отсутствующие импортеры перечислены отдельно.
- В интерфейсе добавлена локализованная кнопка загрузки пустого CSV header template для каждого поддерживаемого шаблона; файл не содержит вымышленных строк или метрик.
- Добавлен `HtmlEvidenceInput` и подключён к `LocalPageAnalyzer` и `PageReportPipeline`: общий URL/HTML size/scheme/credentials/control-character входной контракт. Парсер, извлечение текста, rule output и версии evidence между этими путями не унифицированы.
- `ProviderDiagnostics::store` отклоняет запись статуса `connected`, если вход не подтверждает одновременно выполненную проверку и успешную аутентификацию; успешный ответ live-probe помечает оба признака. Это fail-closed проверка кода, она не запускает запрос и не разрешает его.

## Артефакты

- `verification/v503/FACTOR_349_TRACEABILITY_v503.csv`
- `verification/v503/SERVICE_35_TRACEABILITY_v503.csv`
- `verification/v503/SERVICE_ACCEPTANCE_CASES_v503_NOT_RUN.csv`
- `verification/v503/FACTOR_ACCEPTANCE_CASES_v503_NOT_RUN.csv` — 2,792 per-factor stages (8 × 349), all `NOT_RUN`
- `verification/v503/TRACEABILITY_SUMMARY_v503.json`
- `verification/v503/IMPORT_NORMALIZER_COVERAGE_v503.json`
- `verification/v503/PROMPT_COMPLIANCE_v503_NOT_RUN.csv`
- `config/service_io_contracts_v503.json`
- `config/local_factor_rules_v503.json`
- `config/cost_assumptions_v503.json`
- `config/table_api_acl_v503.json`
- `config/local_html_pipeline_v503.json`
- `config/provider_fail_closed_v503.json`
- `config/recommendation_contract_v503.json`
- `docs/SCORE_METHODS_v503_RU.md`
- `docs/LOCAL_MYSQL8_PHPMyAdmin_SETUP_v503_RU.md`
- `docs/PRELAUNCH_CONTRACTS_v503_RU.md`

## Статус по задачам

1. Матрица 349 сохраняет каждый ID, источник спецификации, категорию-кандидат и разделяет UI, persist/read, recheck, ACL и cost. Персональная проверка каждого кода, алгоритма и хранилища всё ещё `NOT_RECONCILED`.
2. Матрица 35 фиксирует реестр, текущие кандидаты source/UI/persist/recheck и acceptance gaps. Поля и вложенные схемы части сервисов остаются draft.
3. Импорт v502–v503 покрывает перечисленные CSV-шаблоны и пустые header templates, включая keyword sets и временные ряды. Импорт SERP и полных cross-page evidence bundles, cannibalization envelopes и все JSON-ветви ещё не реализованы.
4. Общая HTML/PDF/JS выдача рекомендаций теперь показывает дополнительные доступные контрактные поля. Полный evidence view всех customer report pages и browser acceptance отсутствуют.
5. `search_intent` ограничен exact-token сравнением. Semantic/SERP проверки не добавлены.
6. Общий ограниченный входной validator подключён к двум HTML-путям; парсеры, извлечение текста, evidence rules и version lineage четырёх путей всё ещё не унифицированы.
7. Создан черновой rule registry категорий A–P; отдельные правила 349 факторов и пригодность каждой оценки требуют точной сверки.
8. Cross-page сервисы остаются ограниченными переданным page set/import; новые алгоритмы полного crawl не добавлялись.
9. Cost contract фиксирует обязательные поля estimate и правило `UNKNOWN_NOT_ZERO`; реальных provider costs нет, платный dispatch выключен.
10. Существующий recheck/history не заменён общим сопоставителем всех source/period/method/version комбинаций.
11. Существующий PageScore не заменён глобальным score. Другие score-like классы требуют inventory и проверки версий.
12. Projects-only ACL описан статически; остальные dataset закрыты.
13. Обновлена инструкция XAMPP/MySQL/phpMyAdmin recovery v503; она остаётся инструкцией, а не подтверждённой установкой.
14. Provider fail-closed contract формализован для v503; реальный runtime fail-closed для каждого SMTP/OAuth/PayPal/worker экрана не проверен.
15. Сохраняется единый интерфейс EN/RU/UA; браузерная доступность, мобильное поведение и V8.13 parity не подтверждены.
16. Acceptance placeholders остаются `NOT_RUN`; ни один `PASS` не создан.
17. Старые audit snapshots не переписывались. Полный аудит v492 остаётся историческим.
18. Чистый ZIP не собран: без полного file-by-file удаления невозможно безопасно объявить файлы устаревшими; миграции и старые доказательные снимки сохраняются.

## Не выполнялось

Не запускались тесты, lint, приложение, HTTP, браузер, MySQL/phpMyAdmin или внешние API. Запуск генератора создал только статические CSV/JSON артефакты и не выполнял acceptance. Следовательно, изменения v502–v503 непроверенные. Сертификация остаётся **0/35 сервисов, 0/349 факторов; NOT READY FOR CLIENTS**.

## Изменённые исходники и handoff

- `public/assets/js/service-workbench.js`
- `public/analysis_workspace.php`
- `src/ServiceWorkbench/FormSchemas.php`
- `src/ServiceWorkbench/Text.php`
- `src/ServiceWorkbench/View.php`
- `src/ServiceWorkbench/Pdf.php`
- `src/Platform/ProviderDiagnostics.php`
- `src/Platform/ProviderLiveProbe.php`
- `src/Seo/HtmlEvidenceInput.php`
- `src/Seo/PageReportPipeline.php`
- `src/Services/LocalPageAnalyzer.php`
- `scripts/build_traceability_v503.py`
- `AGENTS.md`, `README.md`, `docs/MANDATORY_PROMPT_COMPLIANCE.md`, `docs/REMAINING_TO_LAUNCH.md`
