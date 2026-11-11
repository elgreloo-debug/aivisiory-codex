# Groq: выполнено и оставшиеся критерии

Актуально на 11 ноября 2026. Проверяемая модель — `openai/gpt-oss-120b` через Groq. [Текущий аудит](GROQ_SCOPED_AUDIT_2026_11_11_RU.md) содержит результаты, ограничения и полный остаток. [Предыдущий аудит](GROQ_AUDIT_2026_11_11_RU.md) сохранён как история.

| Работа | Результат |
|---|---|
| Реальное подключение | Исторический smoke: 3/3 PASS, 955 токенов |
| Исходный benchmark | 38 PASS / 15 FAIL / 1 UNSTABLE; не принят |
| Scoped benchmark r1 | 75 PASS / 6 FAIL из 81, без retries, 42 429 reported tokens; история сохранена |
| Последние применимые результаты | 81/81 PASS: 72 неизменённых r1 + 9 исправленных ai_mentions r2; не один запуск81 на r2 |
| Шесть явно связанных с Groq услуг | По 9/9 PASS в узком синтетическом benchmark |
| Дополнительный ai_mentions | r2: 9/9 PASS, 5431 reported tokens; старые шесть FAIL сохранены и отклоняются regression-тестом |
| Privacy, контракт, transport и output budget | Адресные проверки PASS; гарантия полной анонимизации не предоставляется |
| Импорт search_intent и ai_page_analysis | Адаптер и клиентская форма, authenticated HTTP/CSRF/ACL, binding/receipt/replay/history, SSR/PDF; источник unverified |
| Проверки импорта | 100 unit + 96 MySQL assertions + 72 Chromium/HTTP/PDF checks PASS; синтетические envelope |
| UX импорта двух режимов | 125 Chromium/HTTP/MySQL/PDF checks PASS; loading/error/offline, EN/RU/UK/UA, повтор после потери ответа |
| Остальные customer adapters и live dispatch | Открыто |
| Расчёт и бюджетная защита | Integer microUSD, строгий снимок, input/output cap, request binding, 46 новых assertions PASS |
| Публичный тариф | Проверена официальная страница модели; reference estimate90 calls=$0.010889 без cache-discount |
| Atomic settlement и финансовая сверка | Открыто; reference usage estimate не является сверкой invoice, списания выключены |
| Реальные эксплуатационные отказы и runtime secrets | Открыто; GitHub Secret не означает настройку production |
| Ручная доступность и PDF/UA | Не приняты |

Все шесть назначенных услуг: `content`, `content_gaps`, `search_intent`, `ai_page_analysis`, `geo_readiness`, `action_plan`. Дополнительные кандидаты: `keyword_recommendations`, `ai_mentions`, `ctr_opportunities`; наличие общего OfflineAIService не доказывает production-интеграцию.

Workflow `.github/workflows/groq-manual-quality.yml` запускается вручную владельцем. `scenario=all` означает positive + negative + no_evidence; `both` — только positive + no_evidence. Новый suite несовместим со старыми checkpoints. Все 81 случая уже исполнены: не запускать весь набор повторно без изменения затронутого контракта или иных оснований. Секрет не помещать в чат, код или артефакты.

Исправление `ai_mentions` проверено ровно девятью запросами: [receipt](../verification/groq-mentions-r2-2026-11-11/receipt.json). Следующий шаг — расширенная смысловая приёмка, остальные customer adapters и фактический dispatch/стоимость/settlement. Production не включён; полная приёмка проекта **0/35 и 0/349**.


## Как импортировать ответ

1. В проекте откройте **Analysis Workspace → Импорт ответа Groq**. Выберите анализ страницы или поискового намерения.
2. Введите массив фактов, например ниже, заменив значение и время своими наблюдениями. Нажмите **Зафиксировать исходные факты**. Это не вызывает модель.
3. Вставьте полный ответ Groq `chat.completion` для этих фактов и модели `openai/gpt-oss-120b`: нужны `choices`, JSON findings внутри `message.content` и `usage`. Обычного текста ответа недостаточно. Ключи не вставляйте.
4. Укажите время ответа и нажмите **Проверить и сохранить**. После изменения фактов фиксируйте их заново. Отчёт остаётся непроверенным импортом. При потере ответа повтор сохранения использует тот же ключ; новая вкладка начинает новый запрос.

```json
[{"source":"USER_INPUT","observed_at":"2026-11-11T00:00:00Z","field":"page_description","value":"Замените своим наблюдением"}]
```

[Доказательства формы](../verification/groq-import-ui-2026-11-11/receipt.json). Новых внешних запросов для этого этапа не было.


## Расходы и ограничения

[Финансовая проверка](../verification/groq-cost-2026-11-11/receipt.json): публичные ставки взяты с [официальной страницы GPT-OSS120B](https://console.groq.com/docs/model/openai/gpt-oss-120b). Стандартный input$0.15, cached input$0.075, output$0.60 за1M tokens. Расчёт90 исторических scoped-вызовов по текущим стандартным ставкам, с округлением каждой строки вверх до microUSD, даёт$0.010889. Кэш, account credits, налоги и invoice rounding не сверены. Это не подтверждённый расход по счёту и не клиентский тариф.

Резерв должен содержать input/output limits, достаточный денежный cap и SHA256 точного запроса. Даже при полных метаданных gate сохраняет запрет live dispatch: DB-backed ownership, idempotent dispatch/settlement, runtime secret и сверка с provider invoice ещё не приняты. Публичная страница не превращается автоматически в активную тарифную конфигурацию.
