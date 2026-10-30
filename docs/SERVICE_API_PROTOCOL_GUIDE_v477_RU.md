# API и service mock paths — v477

Дата: 28.10.2026. Этот документ — дельта к полному протокольному каталогу [`SERVICE_API_PROTOCOL_GUIDE_v476_RU.md`](SERVICE_API_PROTOCOL_GUIDE_v476_RU.md). Он не означает live-интеграцию или проверку.

## GSC page query path

`OfflineServiceGateway::executeGoogleQueryMock()` выбирает только allowlisted `google.gsc_query_analytics` fixture. `OfflineGoogleMetricsAdapter::prepareQueryRequest()` строит POST-модель с `query,page`, точным page filter, периодом fixture и row limit. `normalizeQueries()` подтверждает synthetic GSC envelope, URL совпадение каждой строки, валидные даты и метрики. `ctr` на строках преобразуется из доли в проценты; итоговый CTR считается как clicks / impressions, а позиция взвешивается по impressions. Список запросов может быть неполным и не доказывает отсутствие спроса.

Gateway возвращает `DEMO_NOT_LIVE`, `fixture_only=true`, `network_called=false`, `billing_eligible=false`, а `oauth` поле проверяется только как наличие ограниченного идентификатора. Токен не читается и не используется. Требуются последующие проверки property access, OAuth, tenant binding, DB persistence, UI и recheck.

## AI mentions target metrics

`executeAiMentionsTargetMetricsMock()` готовит DataForSEO `/v3/ai_optimization/llm_mentions/target_metrics/live` с одним domain или keyword entity и `platform=google`, затем требует точный task echo. Для синтетической фикстуры ожидается `example.invalid`; mismatch для другого entity корректно блокируется до появления подходящей фикстуры. Вход `prompts` ограничен и валидируется, но не отправляется провайдеру.

Ответ содержит `AGGREGATED_TARGET_METRICS`, `service_contract_completed=false` и пустой список `prompt_level_observations`. Это принципиально не подтверждает ответы LLM по пользовательским prompts и не закрывает контракт `mention_evidence`. Перед изменением UI/контракта нужно выбрать между агрегированным мониторингом сущности и реальным prompt-level сбором с отдельным источником.

## PayPal offline checkout

`executePayPalTopUpMock()` принимает сумму строкой через `WalletTopUpRepository::amount()`, включая ограничение minimum $10, и передает cents в `PayPalOfflineContract::mockCheckout()`. Контракт формирует order/capture request metadata с PayPal-Request-Id и валидирует валюту, точную сумму, order ID и одиночный completed capture по synthetic fixtures. Все outgoing metadata имеют `send_allowed=false`, `network_called=false`; результат явно `money_moved=false`, `wallet_changed=false`.

Этот путь проверяет форму контракта внутри будущего сценария, но не является checkout/payment integration, не пишет в ledger и не проверяет webhook, refund flow или reconciliation.

## Источники и артефакты

- Полный каталог API, ограничений, статусов 35 сервисов и первичных документационных ссылок: `docs/SERVICE_API_PROTOCOL_GUIDE_v476_RU.md`.
- Актуальная матрица service→protocol и блокировки: `config/provider_protocols_v477.json`.
- Только синтетические fixtures: `verification/v477/provider_fixtures/`.
- Инструкция не выполнять тесты: `verification/v477/no_tests_per_user_request.json`.
