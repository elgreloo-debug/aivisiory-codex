# Разработка v501 — контракты, импорт и клиентские доказательства

## Изменено

- Service Workbench строит поля из версии контракта v501, поддерживает профильные поля и JSON-значения; сохранён расширенный JSON-ввод.
- Импортированный браузером JSON/CSV получает `input_provenance.origin=USER_IMPORTED`. Это означает только пользовательский способ передачи данных. Независимая проверка данных не заявляется; fixtures должны иметь отдельную метку `DEMO`.
- CSV-парсер удаляет UTF-8 BOM, проверяет число колонок, повторные/неизвестные заголовки, даты, числа, дубликаты и ограничивает импорт 1 МБ/1000 строк (AI mentions — до 100 строк). Нормализаторы покрывают GSC/GSC queries, GA4, rank tracking, backlinks, opportunities, PageSpeed samples и AI mentions. Это узкие документированные шаблоны, не общий CSV-парсер.
- Ошибки локального импорта и отправки получили отдельные сообщения EN/RU/UA для JSON, CSV, дат, дубликатов, типов значений, размера файла, истёкшей сессии, ACL, лимита запросов, idempotency conflict и временной недоступности.
- Отчёт Workbench и PDF показывают отдельные check evidence с состоянием, важностью, источником/временем и evidence JSON, provenance метрик, ограничения, поля оценки рекомендации и ссылку на новый запуск в том же проекте. Исторический отчёт остаётся неизменным.
- `search_intent` остаётся exact-token comparison по предоставленному HTML и запросу. Не выполняются семантическая классификация, stemming, SERP или проверка ранжирования.
- Подготовлены v501 machine-readable черновики traceability по 349 факторам и 35 сервисам, acceptance placeholders (245 случаев), ACL allowlist, каталог неизвестных cost assumptions, политика fail-closed, HTML pipeline policy и черновой factor rule registry.
- Сформирован статический inventory текущих миграций в порядке сортировки миграционного runner; 033–038 отмечены как отсутствующие, не заполнены фиктивными файлами.
- Исправлена классификация `geo_readiness` в генераторе: локальные общие HTML-сигналы не называются GEO-сертификацией.
- Исправлен dispatch `keyword_recommendations`: workspace schema (`url`, `topic`) теперь направляется в тематический workflow `LocalAdditionalProcessors`, а импортированный список ключевых слов остаётся отдельным алгоритмом `keyword_research`. Ранее один service ID попадал в ветку другого контракта, ожидавшую `start/end/rows`.
- Версия Service Workbench повышена до `service-workbench-v281`, HTML signals — до `local-html-signals-v2`, чтобы новые persisted outputs не выглядели как старая версия контрактов.

## Статус поставленных пунктов

| Пункт | Реализация в коде/артефактах | Остаток |
|---|---|---|
| 1 | Матрица 349 строк содержит спецификацию, кандидаты путей, ограничения и статус; число факторов не сокращено | Персональная сверка каждого ID с реальным источником, UI, DB, ACL, cost и recheck не выполнена |
| 2 | 35 draft-контрактов с общим output/failure/provenance/limits/example shape | Вложенные схемы не точны для всех ветвей; runtime agreement и реальные timeout shapes не сделаны |
| 3 | Профильная форма и bounded импорт | CSV normalizers ограничены перечисленными сервисами; браузерное принятие не выполнено |
| 4 | Общий HTML/JS evidence panel, provenance, limitations, recheck link | PDF/все страницы кабинета и клиентская полезность не приняты браузером |
| 5 | Local exact-token `search_intent`, видимый evidence | Краевые states и матрица требуют выполнения проверок |
| 6 | Карта HTML pipeline зафиксировала различия и версии путей | Пайплайны пока не объединены: рефакторинг требует тестовой регрессии |
| 7 | Черновой rule registry для A/B/L/I/N и NOT_MEASURED принцип | Все 349 ID и рекомендации ещё не сверены с registry |
| 8 | В проекте остаются page set/graph/import реализации и явные ограничения в прежних отчётах | Проверка покрытия выборки и UI в сквозном цикле не выполнена; не полный crawl |
| 9 | Браузерные CSV normalizers, BOM, duplicate headers, numeric/bool parsing, provenance | Даты, units и service-specific duplicates частично проверяются сервером; нормализация каждого формата требует сверки |
| 10 | Каталог без выдуманной себестоимости; demo не превращён в тарификацию | Нет реальной себестоимости, TTL, uncertainty и quote acceptance; dispatch выключен |
| 11 | Новый link для анализа в текущем project; существующие Store/fix-verification сравнения остаются | Полная comparable-source/history UI и recheck acceptance не доказаны |
| 12 | Существующий DiagnosticReport уже несёт значительную часть полей рекомендации | Полнота полей и единый контракт по каждому сервису не сверены |
| 13 | PageScore уже версионирует восемь HTML факторов; описание методики добавлено | Другие readiness/score классы и версии требуют inventory; продуктовый score не изменялся |
| 14 | Зафиксирован projects-only ACL/response contract | Только статическое описание; MySQL HTTP acceptance не запускался |
| 15 | Добавлена MySQL 8 + phpMyAdmin установка и recovery runbook | Настоящая установка и миграции не выполнялись |
| 16 | Добавлена fail-closed policy; существующая provider diagnostics различает configured/not-tested | Не всякая поверхность проверяет SMTP/OAuth/PayPal/jobs; поведение не тестировалось |
| 17 | Новые строки есть в EN/RU/UA | Полный coverage/accessibility/mobile parity не принят браузером |
| 18 | Исторические снимки не переписывались; handoff обновлён | Цифры v492 по-прежнему относятся к коду до v493 и не проверяют v493–v501 |
| 19 | Сформированы 35×7 acceptance placeholders со статусом NOT_RUN | Запуск тест-кейсов отложен по инструкции пользователя |

## Честный статус

Изменённый код v501 не запускался. Не выполнялись тесты, lint, HTTP, браузер, MySQL/phpMyAdmin, проверки миграций и внешние вызовы. Черновые схемы и candidate paths не являются runtime-сертификацией. Статус остаётся **0/35 сервисов, 0/349 факторов E2E certified; NOT READY FOR CLIENTS**.

## Основные файлы

- `src/ServiceWorkbench/Executor.php`
- `src/ServiceWorkbench/FormSchemas.php`
- `src/ServiceWorkbench/Text.php`
- `src/ServiceWorkbench/View.php`
- `public/assets/js/service-workbench.js`
- `scripts/build_traceability_v500.py` (генератор v501 статических артефактов)
- `config/service_io_contracts_v501.json`
- `verification/v501/`

