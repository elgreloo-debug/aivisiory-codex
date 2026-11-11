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
| Импорт search_intent и ai_page_analysis | Серверный адаптер, binding, receipt, Store/ACL/replay/history, SSR/PDF; источник unverified |
| Проверки импорта | 100 unit + 96 MySQL assertions + 72 Chromium/HTTP/PDF checks PASS; синтетические envelope |
| Остальные customer adapters, UX и live dispatch | Открыто |
| Тарифы, settlement и финансовая сверка | Открыто; списания выключены |
| Реальные эксплуатационные отказы и runtime secrets | Открыто; GitHub Secret не означает настройку production |
| Ручная доступность и PDF/UA | Не приняты |

Все шесть назначенных услуг: `content`, `content_gaps`, `search_intent`, `ai_page_analysis`, `geo_readiness`, `action_plan`. Дополнительные кандидаты: `keyword_recommendations`, `ai_mentions`, `ctr_opportunities`; наличие общего OfflineAIService не доказывает production-интеграцию.

Workflow `.github/workflows/groq-manual-quality.yml` запускается вручную владельцем. `scenario=all` означает positive + negative + no_evidence; `both` — только positive + no_evidence. Новый suite несовместим со старыми checkpoints. Все 81 случая уже исполнены: не запускать весь набор повторно без изменения затронутого контракта или иных оснований. Секрет не помещать в чат, код или артефакты.

Исправление `ai_mentions` проверено ровно девятью запросами: [receipt](../verification/groq-mentions-r2-2026-11-11/receipt.json). Следующий шаг — расширенная смысловая приёмка, остальные customer adapters и фактический dispatch/стоимость/settlement. Production не включён; полная приёмка проекта **0/35 и 0/349**.
