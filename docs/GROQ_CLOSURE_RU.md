# Groq: актуальная готовность

11 ноября 2026. Production-вызовы и клиентские списания выключены.

| Работа | Проверенный результат | Остаток |
|---|---|---|
| Клиентские адаптеры | Все9 AI-контрактов: импорт, строгий envelope/refs, receipt, Store/ACL/повтор/история/UI/PDF | Это imported advice, не native-измерения или live-анализ |
| Интерфейс | EN/RU/UK/UA, 517 Chromium/HTTP/PDF checks PASS | Ручная доступность, Safari, PDF/UA не приняты |
| Реальные клиентские previews через Actions | 9/9 EN/positive PASS,5480 tokens; реальные ответы→9 adapters→HTML/PDF generation | Без DB persistence,визуальной PDF/human/full semantic acceptance |
| Автоматический проход | Durable MySQL queue, API quote/confirm/status/cancel, CLI worker, один claim, восстановление; синтетическая проверка | Реальный runtime-dispatch, клиентская форма quote/consent, supervisor и production-приёмка не завершены |
| Runtime-секрет | ENV/private-file loader, ownership/permissions, безопасная диагностика, тесты PASS | Реальный worker: GROQ_SECRET_NOT_CONFIGURED |
| Атомарное списание | Новый GroqJobService сохраняет отчёт, wallet/ledger и SUCCEEDED в одной транзакции; подписанный снимок серверной цены; rollback и дубликат provider ID проверены | Только синтетический тариф; реальные условия и ручное разрешение REVIEW_REQUIRED не приняты; списания выключены |
| Счёт провайдера | Canonical matcher/CLI: raw или hashed request ID, суммы/токены/дубликаты/пропуски | Нет настоящего счёта/usage-export; реальная сверка не выполнена |
| Стоимость | Integer microUSD, строгий снимок/лимиты/request binding; публичный reference90 calls=$0.010889 | Не invoice, не активный клиентский тариф; cache-discount в оценке не применялся |
| Три конкретных замечания | По последним применимым r3/r4/r5:27/27 EN/RU/UK positive/negative/empty PASS | Только bounded benchmark, не универсальная проверка импортов |
| Смысловое качество | Старый81-case benchmark сохранён;новые критерии target/source/verification проверены адресно | Полный смысл услуг и независимая human-приёмка открыты |

Девять контрактов: content, keyword_recommendations, content_gaps, search_intent, ai_page_analysis, geo_readiness, ai_mentions, ctr_opportunities, action_plan. Новая импортная ветка имеет собственную версию методики и не создаёт native-factor evidence. Прежние native-режимы и история не переписываются. Из9 контрактов только6 ранее явно назначены Groq; общая поддержка кандидатов не означает production-маршрут.

[Runtime, запуск и сверка](GROQ_RUNTIME_AND_RECONCILIATION_RU.md), [новые доказательства](../verification/groq-client-completion-2026-11-11/receipt.json), [предыдущий аудит](GROQ_SCOPED_AUDIT_2026_11_11_RU.md). Полная приёмка проекта остаётся0/35 и0/349.

## Импорт через интерфейс

В проекте откройте Analysis Workspace → Импорт ответа Groq, выберите один из9 анализов, введите1–20 source facts и зафиксируйте снимок. Вставьте полный chat.completion envelope для этих фактов и модели openai/gpt-oss-120b, укажите время и сохраните. Обычного текста ответа недостаточно. После изменения фактов фиксируйте их заново. Не вставляйте API-ключи или личные данные.

Пример только структуры факта — значение и время нужно заменить собственными наблюдениями:

```json
[{"source":"USER_INPUT","observed_at":"2026-11-11T00:00:00Z","field":"page_description","value":"Замените своим наблюдением"}]
```

Отчёт остаётся непроверенным импортом. Сохранение не вызывает API и не списывает средства. Повтор после потери ответа использует тот же ключ в той же форме; новая вкладка создаёт новый запрос.


Последний реальный запуск: [43015849243](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/43015849243). [Доказательства](../verification/groq-live-clients-2026-11-11/receipt.json), [замечания к смыслу](../verification/groq-live-clients-2026-11-11/semantic-review.json). Только9 новых EN positive requests,без retries; предыдущие81 не повторялись. Наличие9 технических PASS не устранило неподтверждённый campaign-контекст CTR и два замечания к конкретности рекомендаций.


Адресный пакет качества: [матрица27](../verification/groq-detail-r3-2026-11-11/matrix-current.json),[receipt](../verification/groq-detail-r3-2026-11-11/receipt.json). История39attempts включает1HTTP429,2старых automated quality FAIL и дальнейшие исправления;24327reported tokens известны для38ответов. Неизменённые успешные группы не повторялись. В RU/UK исправлен обнаруженный английский verification;осталось редакторское замечание к UA search_intent,не полная смысловая приёмка. Критерии применяются к scoped Actions-промптам;произвольные импорты остаются unverified/human review required.


## Новый исполнитель и финансовая связка — 11 ноября

Код: `GroqJobService`, `GroqJobRuntime`, `GroqJobRequest`, `GroqQuoteConsent`, `scripts/groq_worker.php`; миграции055/056 применены только к disposable MySQL. [Доказательства](../verification/groq-job-core-2026-11-11/receipt.json). Предыдущий SandboxExecution сохранён как исторический тестовый путь; он по-прежнему не имеет общей транзакции отчёта и settlement.

Новый путь: QUOTED → QUEUED (подтверждение HMAC полного снимка + резерв) → RUNNING (единственный claim) → SUCCEEDED (общая транзакция отчёта/списания/job). До запуска разрешена отмена с возвратом резерва. Неопределённость и потеря worker → REVIEW_REQUIRED, без автоматического повторного вызова или списания. Истёкшее задание, которое не запускалось, отменяется. Восстановленный поздний ответ не списывает деньги. Прямые wallet-маршруты не обходят очередь. Один provider request ID не может оплатить два отчёта.

Политика lifecycle обновлена: активный Groq блокирует удаление, связанные финансовые операции требуют отдельной retention-процедуры; создание/переходы синхронизированы с lifecycle mutex. Автоматическое удаление не включено.

### Что остаётся по шести блокам

1. Исполнитель: реальная проверка worker с Groq, клиентская форма подтверждения/статуса/отмены, supervisor/health/alert; отдельный процесс ручного разрешения REVIEW_REQUIRED с аудитом и доказательствами. API и CLI реализованы, это не приёмка клиентского запуска.
2. Runtime: настоящий ключ процессу worker не предоставлен; текущая диагностика GROQ_SECRET_NOT_CONFIGURED. GitHub Secret не извлекается из Actions.
3. Финансы: утверждённые коммерческие условия и действительный серверный тариф отсутствуют. В тестах20центов — fixture. Production и списания выключены.
4. Сверка: нужен подлинный счёт и полный соответствующий usage-export. Cache, налоги и округления реального документа не приняты.
5. Качество: независимые примеры по полному смыслу девяти контрактов, редактура UA и human-приёмка. Прежние27/27 — ограниченная историческая выборка.
6. Эксплуатация: реальные квоты, отзыв/ротация, timeout/429/5xx, длительная нагрузка и ручные UI/PDF/Safari/screen-reader. Новый тест двух worker не заменяет эти проверки.
