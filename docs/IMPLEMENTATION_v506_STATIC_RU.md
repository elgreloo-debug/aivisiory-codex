# Статическая разработка v506 — импорты, факторная triage-карта и контракты

## Что изменено

- Обнаружены по статическому чтению несогласованные CSV-входы Service Workbench: `rank_tracking` требовал на сервере `observed_at`, `keyword`, `location`, но CSV выдавал только `url/position`; `competitor_analysis` и `content_gaps` требовали период, который CSV отбрасывал; `cannibalization` не имел CSV-ветви, хотя сервер использует нормализованные GSC-строки. Для этих путей добавлена нормализация с единым контекстом наблюдения/периода и локализованной ошибкой смешанного периода.
- GSC/cannibalization CSV теперь явно требует позицию для строки с положительными показами. Импорт ранжирования представляет только переданные URL-позиции по одному запросу/локации/моменту; он не выдаёт полный SERP с блоками и сниппетами.
- Добавлен `config/import_contracts_v506.json`: колонки, обязательные значения, лимиты, преобразование в сервисный payload, provenance и известные неподдерживаемые форматы. Provider-native GSC/GA4 JSON, полноценный SERP JSON и импорт отчётов остаются неподдерживаемыми/непринятыми.
- Создана `verification/v506/FACTOR_EVIDENCE_TRIAGE_349_v506.csv` на все 349 факторов. Это классификация-кандидат по категории и ключевым словам: минимум источника, условия `NOT_MEASURED` и кандидатные кодовые пути. Каждая строка маркирована `STATIC_TRIAGE_ONLY_NOT_SEMANTICALLY_RECONCILED`; это маршрутизация для содержательного ревью, не доказательство правильного алгоритма.
- Подготовлен `config/service_io_contracts_v506.json` и матрица 35 контрактов. Уточнены общая пустая ветвь и статус тайм-аутов; per-service timeout пока явно не определён. Реальные примеры результатов не синтезировались: для каждого сервиса стоит `NOT_AVAILABLE_WITHOUT_ACCEPTED_EXECUTION`.
- Создана `verification/v506/IMPORT_NORMALIZER_ACCEPTANCE_v506_NOT_RUN.csv` с 13 сценариями для будущего запуска. Все сценарии `NOT_RUN`.
- Созданы `verification/v506/PLATFORM_STATIC_RECONCILIATION_v506.csv` и `verification/v506/PROMPT_COMPLIANCE_v506_NOT_RUN.csv`, чтобы сохранить различие между статической находкой, заблокированным примером и фактической приёмкой.

## Осталось разрабатывать статически

1. Ревьюер должен содержательно проверить каждый из 349 triage-профилей по конкретной ветви кода, типу доказательства, порогам, ограничениям, рекомендациям, сохранению, клиентскому чтению, recheck, ACL и cost. Текущая классификация не заменяет это ревью.
2. Для каждого из 35 сервисов нужно проследить все producers до точной вложенной output/error/empty/timeout схемы. Текущий output schema описывает общий envelope и кандидатные верхнеуровневые detail keys; `example_result_state` остаётся заблокирован без принятого runtime образца.
3. Реализовать и описать адаптеры provider-native GSC/GA4 JSON, полного SERP и импортируемого graph bundle с provenance и независимой маркировкой `USER_IMPORTED`/`DEMO`.
4. Сверить score-классы, веса, thresholds и missing-data поведение с каждым клиентским потребителем; не добавлять глобальный SEO score.
5. Свести HTML extraction, версии, источник, URL и ограничения между `LocalPageAnalyzer`, `LocalPageBundle`, `PageReportPipeline` и `PageFeatures`. Сейчас их общий валидатор входа не гарантирует общий DOM/text pipeline.
6. Проследить оставшиеся recommendation producers/bridges, историю и recheck до общего client/PDF контракта. Общие дополнительные поля не доказывают совместимость исторических записей.
7. Продолжить статические аудиты cost assumptions, provider fail-closed UI, projects-only Table API ACL, EN/RU/UA, keyboard/focus/error states, responsive layout, setup/recovery и эксплуатационных процедур.

## Статус

Тесты, lint, JavaScript/PHP execution, browser, HTTP, Apache, MySQL/phpMyAdmin, миграции, worker, внешние API и платежи не запускались. Сгенерированы статические контракты и CSV-матрицы; это не проверка кода или окружения. Все новые acceptance rows остаются `NOT_RUN`; certification — **0/349 факторов и 0/35 сервисов**. Production readiness не подтверждена.
