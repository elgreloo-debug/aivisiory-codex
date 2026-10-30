# Статическая разработка v505 — матрицы, импорты и контракты

## Что добавлено в исходники и артефакты

- Создан `verification/v505/FACTOR_349_RECONCILIATION_v505.csv`: сохраняет все 349 требований v503 и добавляет по каждой строке буквальные файлы исходников из индекса v504, счётчик совпадений, категорийную границу источника и явное состояние нерешённой семантической сверки. Это улучшает маршрутизацию по коду, но не подтверждает правильность алгоритма, рекомендаций, persist/read, ACL, цены или recheck.
- Создан `config/service_io_contracts_v505.json` для всех 35 service ID. Для вложенных входов заданы поля, типы, лимиты, enum/date/URI ограничения и известные альтернативные ветви. Созданы `verification/v505/SERVICE_35_CONTRACT_RECONCILIATION_v505.csv` и 350 приемочных сценариев `NOT_RUN`. Неизвестные ключи не объявлены запрещёнными, если текущие PHP-валидаторы их не отклоняют.
- Добавлен общий кандидатный output envelope `Executor` для 35 сервисов и форма JSON ошибки API; матрица перечисляет обязательные поля ответа. Вложенные detail-поля остаются частично неизвестными; пользовательские примеры не выдумывались и отмечены как отсутствующие.
- Добавлен `scripts/build_service_reconciliation_v505.py` для повторного формирования матрицы 35 сервисов из контрактов; генерация матрицы не валидирует runtime-совместимость.
- `FormSchemas` читает новый v505 статический контракт. Вложенные output error/timeout types остаются неполно сверенными и имеют `NOT_RUN`.
- Исправлено чтение альтернативных `oneOf` ветвей: формы показывают выбор между локальным HTML и импортом ИИ, HTML и импортированными viewport-измерениями, измерениями и расписанием мониторинга. При смене ветви UI удаляет несовместимые branch-only поля из отправляемого payload; это изменение интерфейса не было выполнено в браузере. `fix_verification` документирует baseline как серверный project-owned context, а пустой ввод — как `NEEDS_DATA`/`NEEDS_CONNECTION` без выполнения анализа.
- Добавлен CSV импорт для набора страниц: `url_id,html`, 2–20 project URL, HTML не более 1 MiB суммарно. Сервер всё равно проверяет project membership. Импортированный набор идёт только в существующие page-set проверки; это не crawl и не источник полного internal-link graph.
- Добавлены EN/RU/UA подписи, подсказка и скачиваемый CSV-заголовок для импорта набора страниц; file control связан с пояснением через `aria-describedby`.
- Добавлены `docs/SCORE_METHODS_v505_RU.md` и `verification/v505/SCORE_METHOD_INVENTORY_v505.csv`: перечислены 8 обнаруженных score-like методов/эвристик, их формулы, версии, missing-data behavior и ограничения. Новый общий SEO score не добавлялся.
- Унифицированы поля `Recommendations\\RecommendationEngine` для неизвестных business impact, confidence, effort, cost, dependencies, source/time, lifecycle и версии; `ServiceWorkbench\\RecommendationPolicy` уже содержит статическую нормализацию v504. Factor catalog теперь добавляет неизвестные оценки и recheck method code; локализация его текста и UI/lifecycle-сверка остаются открытыми.
- Добавлена `verification/v505/RECOMMENDATION_PRODUCER_RECONCILIATION_v505.csv` для восьми producer/bridge групп. Selected producers получили `confidence_status`, `evidence_source`, unknown cost/dependency status и версию контракта. Code review выявил совместимость: `RecommendationEngine::recheck()` передаёт обратно нормализованный impact со статусом, который валидатор ранее отвергал; allowlist статусов расширен. Исполнение recheck не проверялось.
- В PageSet добавлен `page-set-v276` bounded internal-link sample graph: уникальные same-origin ссылки без query-параметров, входящие/исходящие рёбра только между выбранными страницами, внешние для выборки цели, пустые якоря и NOT_COMPARABLE-safe сравнение между сопоставимыми выборками. Граф и sample delta выводятся как в серверном, так и в динамическом UI; добавлен page-set PDF export через существующий PDF renderer. EN/RU/UA тексты явно ограничивают охват выборкой. Версии v275 остаются читаемыми. Это не полный обход и не orphan-детектор. HTML/PDF parity и ACL остаются `NOT_RUN`.
- Добавлены обновлённые статические контракты `provider_fail_closed_v505.json`, `table_api_acl_v505.json`, `cost_assumptions_v505.json`, `local_html_pipeline_v505.json`, `local_factor_rules_v505.json` и `recommendation_contract_v505.json`.
- Создана новая инструкция `docs/LOCAL_MYSQL8_PHPMyAdmin_SETUP_v505_RU.md`; реальные PHP/MySQL/XAMPP установки и восстановления не проводились.
- Обновлена матрица обязательного промпта: `verification/v505/PROMPT_COMPLIANCE_v505_NOT_RUN.csv`. Все пункты приёмки остаются `NOT_RUN`.

## Что остаётся разработать по исходникам

1. Содержательно пройти каждый из 349 факторов: требуемый источник, конкретный алгоритм, достоверность доказательства, применимость, рекомендацию, хранение/чтение, клиентский экран, recheck, права и стоимость. Наличие буквального ID в файле кода не считается реализацией. Полная факторная сверка не завершена.
2. Уточнить вложенные output/result/error/empty/timeout схемы всех 35 сервисов по каждой фактической ветви `Executor`, `Analyses`, local processors и legacy пути. v505 содержит статические кандидаты, а не итоговую runtime-спецификацию.
3. Добавить проверяемые per-service пользовательские примеры, выверенные по фактическим producer-ветвям; текущие контракты содержат candidate shape, но не утверждённые сквозные примеры результатов.
4. Расширить нормализаторы и consumer path для SERP result sets, provider-native GSC/GA4 JSON, content-gap/cannibalization provenance и импортированного internal-link graph. Сейчас HTML-набор страниц даёт sample-only граф, но это не заменяет импорт графа/edge provenance; полный обход не заявлять.
5. Свести HTML parsing/evidence rules для `LocalPageAnalyzer`, `LocalPageBundle`, `Executor` и `PageReportPipeline`; сейчас общий input validator не объединяет DOM, visible text, JSON-LD или версии.
6. Согласовать evidence display во всех страницах кабинета и PDF, особенно факторные результаты, error states и recheck. Для page-set графа добавлен HTML/PDF вывод, но его parity/доступ ещё не принимались; исторические форматы тоже требуют сверки.
7. Сверить оставшиеся recommendation producers в `PageSet`, факторных отчетах, repositories и action workspace; единая запись не должна скрывать различия статусов и проверенных evidence.
8. Продолжить клиентскую локализацию, keyboard/focus/status semantics, responsive layout и доступность всего сайта, кабинета и админки. По исходникам внесены только изменения текущего scope.
9. Подтвердить `/api/tables/{dataset}` и projects-only allowlist на Apache/MySQL; другие наборы не открывать без отдельной ACL схемы.
10. Подтвердить health/config/fail-closed поведения для OAuth, providers, SMTP, PayPal и worker. Наличие v505 JSON контракта не подключает этот контракт к каждому runtime экрану.
11. Завершить импорт/провайдер cost basis, stale TTL и cost-accounting; тарифы, кошелёк и платный dispatch не менялись.

## Статус проверки и запуска

Тесты, lint/static analyzers, приложение, HTTP, браузер, MySQL/phpMyAdmin, миграции, внешние API и реальные платежи не запускались. Добавлены статический code, JSON/CSV/MD артефакты; ZIP проверялся только на целостность контейнера. Все v505 изменения остаются непроверенными. Сертификация — **0/35 сервисов, 0/349 факторов**; клиентский production запуск не готов.
