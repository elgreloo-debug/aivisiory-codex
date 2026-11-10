# Ручной тест Groq через GitHub Actions

Workflow: `.github/workflows/groq-manual-smoke.yml`. Он использует Repository Secret `GROQ_API_KEY` только в шаге отправки. Ключ не читается из Codex, не попадает в Git или артефакты. Ранее опубликованный ключ должен быть отозван; в Secret нужен новый.

## Запуск

1. Добавить этот workflow, script и offline tests в default branch `main` через проверенный PR. GitHub показывает workflow_dispatch в Actions после появления файла в default branch. Сам PR и его слияние запросы Groq не отправляют.
2. В репозитории открыть **Actions → Groq manual smoke → Run workflow**. Выбрать `main`, оставить малую модель `llama-3.1-8b-instant` и явно включить `authorize_requests`. Запускать должен владелец репозитория; для других actor job пропускается.
3. Запуск означает разрешение на максимум3 реальных запроса, по256 выходных токенов каждый, input body≤4096байт. Нет повторов, автоматического fallback модели, schedule, push или PR trigger. Отмена/повторный ручной запуск может создать дополнительные расходы; caps действуют на один запуск.
4. При необходимости заранее установить доступный в аккаунте Groq spending limit. Ограничения запросов/токенов не являются денежным лимитом; тариф и доступность модели нужно проверять у провайдера. Скрипт не вычисляет цену по выдуманному тарифу. При недоступной модели — остановка, не покупка другой.
5. После завершения открыть job и artifact `groq-smoke-<run>-<attempt>`, файл `report.json`. Хранение7дней. При отсутствии/невалидности Secret или отказе авторизации артефакт может отсутствовать — смотреть фиксированный BLOCKED code в log; не выводить Secret для диагностики.

## Что проверяется

Три синтетических кейса EN/RU/UK (клиентский UA соответствует украинскому): JSON/schema, ровно10 clicks/200impressions/5% CTR, conversions/revenue=null, точная локализованная инструкция и игнорирование враждебной инструкции внутри текста. Ответ должен завершиться finish_reason=stop. Отчёт содержит только разрешённые поля, числовой token usage ивремя; generated text/raw bodies/headers/errors не сохраняются. HTTP errors, invalid JSON, truncation, schema/usage errors завершают тест без retries.

Это connection/contract smoke, не оценка свободного качества SEO-рекомендаций, не приёмка prompt-injection защиты для всех атак и не интеграция клиентского приложения. PASS не повышает0/35 или0/349, не включает production/billing и не доказывает изоляцию customer workflows. Новый script — отдельный операторский тест; существующие PHP transport/execution gates не меняются. Следующий этап после реального PASS — независимые semantic fixtures, provider failure cases и привязка к продуктовым save/UI/PDF путям с прежними ACL.

## Локальная проверка без API

`python3 -m unittest tests/test_groq_actions_smoke_20261110.py`

Только стандартная библиотека Python; mock transport не делает сеть. Workflow запускает offline guards до шага с секретом. HTTPS использует стандартную проверку сертификата; redirects запрещены, response≤64KiB, timeout25sec наоперацию, job≤5min. API credential находится только в Authorization заголовке fixed Groq endpoint. GITHUB_TOKEN имеет contents:read, checkout credentials не сохраняются, Actions pinned by commit SHA. Нельзя расширять artifact path до всего workspace или печатать env/raw provider output.

## Дополнительная модель по запросу владельца

В списке Run workflow также доступна `openai/gpt-oss-120b`, обслуживаемая Groq. Это не OpenAI API: остаются Groq endpoint иGROQ_API_KEY. Для этой модели выбран reasoning_effort=low, caps прежние3×256 output tokens, без retries/fallback. Reasoning model может не уложиться в256токенов — тогда тест завершится ошибкой контракта/truncation, а не скрытым увеличением бюджета. Доступность ицена модели не подтверждены локальными тестами. Предыдущий live run42826121221 остановился наHTTP403 после одного запроса;смена модели не доказывает устранение account/region/IP restriction. Не запускать многократно приповторном403.

## Диагностика HTTP403

Клиент отправляет явный `User-Agent: AIVisiory-Groq-Smoke/1.1 (+https://aivisiory.com)` вместо стандартного Python-urllib. Это прозрачная идентификация клиента, не обход региональных или аккаунтных ограничений; результат требует live-проверки. Только для403 читается максимум4096байт error body и преобразуется в фиксированную метку:EDGE_1010/EDGE_REJECTION/REGION_RESTRICTION/MODEL_PERMISSION/API_REJECTION_UNCLASSIFIED/UNCLASSIFIED. Сырые body, message, headers иcredentials не выводятся и не сохраняются. Метки — диагностические подсказки по ответу, не доказательство происхождения блокировки. Остальные ошибки по-прежнему не читаются. При повторном403 остановиться и разбирать diagnostic;не менять модели и не запускать retries вслепую. Успех Playground не доказывает работоспособность конкретного GitHub Repository Secret илиAPI-доступа с runner.

## Подтверждённый запуск

[Run42829677512](https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/42829677512):openai/gpt-oss-120b,EN/RU/UK3/3PASS,955tokens(735prompt+220completion). Подтверждение относится только кэтимsynthetic contract probes,не кSEOquality илиproduct integration. При чтенииотчёта новыхмодельныхзапросов не было. Production не включён,тарифнеподтверждён. Доказательства сохранены в`verification/groq-live-smoke-2026-11-10/`.

Следующий отдельный этап: [Groq manual quality и полный остаток](GROQ_CLOSURE_RU.md). Этот workflow не заменяет smoke и не запускается автоматически.
