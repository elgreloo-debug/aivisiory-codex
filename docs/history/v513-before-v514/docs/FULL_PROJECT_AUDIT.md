# Текущий аудит v513 — NO-GO

Основа: неизменный AIVisiory_Codex_Handoff_v512_2026-10-29.zip, SHA-256 `93a4000b1ae3e37919f175c21576a8f119462d4c5929f60ce675b46009851bd1`. Архив и резервная копия сохранены вне рабочей копии. До правок создан `verification/v513/baseline_inventory.json`. Состав текущего проекта: `inventory-current.json`, матрица сохранения — `FUNCTIONAL_PRESERVATION_FILES_v513.csv` в той же папке.

## Что проверено сейчас

| Область | Результат | Граница доказательства |
|---|---|---|
| PHP | 398 root suites PASS, 0 FAIL/blocked | Это отдельные тестовые файлы; количество внутренних assertions различается |
| MySQL | 39 clean apply, 39 SKIP при повторе, schema status PASS | Только disposable MySQL, не production upgrade |
| Схема | 64 таблицы, 63 FK; сохранены metadata индексов | Содержательная приёмка каждого business constraint не заявляется |
| HTTP/security | auth/session, CSRF, tenant/project isolation, exports, controlled capture, PageSet, wallet concurrency PASS | Конкретные assertions перечислены в логах; полного pentest не было |
| Браузер | 28 public + 22 JS/navigation + 213 customer checks PASS | Chromium, локальные источники; не все экраны/ассистивные технологии |
| 35 сервисов | Реальные локальные вычисления, HTTP/PDO, 35 positive/negative/oversize paths; отчёты EN/RU/UK в браузере | Все source-specific success/empty/error/timeout/recheck/PDF ветви не приняты индивидуально |
| 349 факторов | Все строки сохранены через MySQL; DEMO HTML даёт 29 OBSERVED, 9 NEEDS_REVIEW, 311 NOT_MEASURED | Ни одна строка не сертифицирована end-to-end |
| Финансы | Локальные quote/reservation/settlement/idempotency, wallet SQL/HTTP/concurrency и restore-тесты PASS | Не подтверждает настоящую себестоимость, 70% маржу или платный report-to-job путь |
| Дизайн | Главная восстановлена из V8.13; desktop/mobile EN/RU/UA screenshots | Все остальные страницы ещё требуют полного визуального сравнения |
| Производительность | 25 локальных запусков, p50/p95 и память в performance.json | Не production capacity/SLA и не provider performance |
| Внешние API/PayPal | BLOCKED отдельным разрешением и конфигурацией | Реальных вызовов/платежей не было |

## Подтверждённые исправления

Вход keyword recommendations; общий bounded HTML text extractor; locale breadcrumbs; отказ сохранения полного factor report; URL-binding при записи; главный публичный шаблон; мобильные переполнения; локальные SVG/favicon; корректный clean billing endpoint; pure PKCE planning при сохранённом запрете интеграций; безопасные runtime-настройки и воспроизводимые инструменты. Файлы и тесты перечислены в DEFECT_REGISTER.md.

## Миграционный пропуск

Наличие 001–032 и 039–045 проверено. Исторический v449 уже содержал 001–032 и 039–040. Git выбранного репозитория содержит только Initial commit и загрузку ZIP, без исходной истории SQL. Поэтому происхождение номеров 033–038 из имеющихся материалов восстановить нельзя. Это сохранённый, не заполненный фиктивными файлами пробел; его намеренность не доказана отдельной историей. Фактический clean apply/repeat и схема проверены на MySQL 8.4.13.

## Заключение

Локальный стенд и исправленные ограниченные сценарии работают. Коммерческий запуск — NO-GO: нет полной factor/service приёмки, подтверждённых цен/cost basis, принятой связи отчёта с billable job, разрешённых provider/sandbox acceptance и production operational evidence. Полный список — LAUNCH_BLOCKERS.md. Исторические PASS не используются как доказательство текущего состояния.
