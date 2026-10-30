# Diagnostic report v272



Версии: diagnostic-report-v272, html-diagnostics-v272, local-bundle-v272. Схема SQL не менялась: используются существующие JSON-отчёты миграции 025. Все 25 миграций, повторное применение, переход populated024→025 и сохранение прежних учётных данных/баланса/URL проверены.

23 обязательных поля рекомендации: recommendation_id, project_id, url, service, category, factor, problem, evidence, data_source, severity, priority, business_impact, recommended_fix, implementation_steps, suggested_code_or_content, estimated_effort, expected_outcome, confidence, verification_method, current_status, created_at, updated_at, analysis_version. Дополнительные priority_inputs раскрывают известные и неизвестные 11 входов приоритизации; неизвестные impact/cost/effort/dependencies не выдумываются. Noindex/header restrictions P0, другие существенные markup-проблемы P1, низкоприоритетные P2. Полная бизнес-приоритизация и все семь групп возможностей остаются открыты.

Результат HTML помечен USER_SUPPLIED_HTML. HTTP-снимок помечен USER_SUPPLIED_HTTP_CAPTURE с первоначальной датой; reliability=USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED. TTFB/response представлены в milliseconds. Это не реальный сетевой fetch, CrUX p75 или измерение LCP/INP/CLS. Будущие адаптеры должны отдельно устанавливать проверенный источник после реального запроса.

При повторе запроса сохраняется один снимок. Изменённый HTML либо HTTP-снимок с тем же ключом даёт 409. HTTP-поля имеют строгий allowlist и лимит8KiB; Authorization/Cookie и неподдержанные поля, неверные даты/числа/CRLF отклоняются. Секреты не нужны. Все строки/черновики выводятся как escaped PHP / textContent JS. Сохранённые отчёты не исполняют HTML/JS клиента. В старом API при явном opt-in v272 project_id и hostname проверяются и задаются сервером, а не берутся из вложенного клиентского input.

Сравнение версий: разные версии → NOT_COMPARABLE. Новые/устранённые/сохранившиеся проблемы вычисляются только по сопоставимым правилам. newly_measured, not_measured_now и no_longer_applicable отделены: отсутствие источника не считается исправлением, а появление источника не считается ухудшением. Сравнение — предоставленные снимки, не подтверждение изменений живого сайта.

В этой версии новый контракт подключён к сохраняемому локальному Page Analyzer. Старые RecommendationEngine/live reports и остальные сервисные схемы не объявлены полностью унифицированными: для них ещё нужны адаптеры и сквозная интеграция. Старые форматы не удалялись.

