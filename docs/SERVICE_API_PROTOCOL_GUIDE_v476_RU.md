# Каталог сервисов и API-протоколы v476

Дата: 28.10.2026. Назначение — сделать разработку и будущую тестовую фазу воспроизводимыми. Это документация и офлайн-контракты; сетевые интеграции не включены.

## Статус и способ чтения

Источник списка — config/services.json (35 записей) и config/service_execution_contracts_v42.json. Код статуса контрактов «PLANNED»/«PARTIAL_UNVERIFIED» сохранён: наличие обработчика или схемы не подтверждает реальную функциональность. Полная приемка каждого сервиса по циклу request → algorithm → evidence → recommendations → persistence → customer display → recheck всё еще требует отдельного тестового этапа.

Для каждого сервиса реестр перечисляет вход, выход, исходные источники и возможные API-кандидаты. «Кандидат» означает только технически подходящий протокол; это не решение о поставщике, реализованном вызове, качестве источника или готовности. Локальные сервисы должны иметь отдельные зафиксированные входные образцы, алгоритм, детерминированные ожидания и evidence references. Любое отсутствие данных/ошибка провайдера должны отличаться от нулевого показателя.

Машиночитаемый реестр находится в config/provider_protocols_v476.json; исполнение контрактов — в src/Platform/ProviderProtocolContracts.php; синтетические ответы для будущего тестирования — в verification/v476/provider_fixtures/. Фикстуры только DEMO, не должны попадать в клиентский VERIFIED-отчет, оценку, стоимость или списание.

## Реестр 35 сервисов

| ID | Вход → контракт результата | Источник по текущему реестру | Протоколы-кандидаты | Статус |
|---|---|---|---|---|
| page_seo | url → page_report | local, providers | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| technical_seo | url → technical_findings | local | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| metadata | url → metadata_findings | local | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| content | url → content_findings | local, ai | groq.chat_completions, anthropic.messages | PARTIAL_UNVERIFIED |
| keyword_recommendations | url, topic → keyword_suggestions | gsc, dataforseo, ai | dataforseo.keyword_ideas_live, google.gsc_search_analytics, google.oauth_authorization, google.token_exchange, google.token_refresh, google.gsc_list_sites | PARTIAL_UNVERIFIED |
| gsc_queries | url, oauth → gsc_query_metrics | gsc | google.oauth_authorization, google.token_exchange, google.token_refresh, google.userinfo, google.gsc_list_sites, google.gsc_search_analytics | PARTIAL_UNVERIFIED |
| rank_tracking | keyword, location → rank_observations | dataforseo | dataforseo.google_organic_serp_live | PARTIAL_UNVERIFIED |
| competitor_analysis | url, competitor_urls → competitor_comparison | local, providers | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| content_gaps | url, competitors → gap_findings | local, ai | groq.chat_completions, anthropic.messages | PARTIAL_UNVERIFIED |
| search_intent | url, query → intent_assessment | ai | groq.chat_completions, anthropic.messages | PARTIAL_UNVERIFIED |
| ai_page_analysis | url → ai_recommendations | ai | groq.chat_completions, anthropic.messages | PARTIAL_UNVERIFIED |
| geo_readiness | url → readiness_report | local, ai | groq.chat_completions, anthropic.messages | PARTIAL_UNVERIFIED |
| ai_mentions | entity, prompts → mention_evidence | provider | dataforseo.ai_mentions_target_metrics_live | PARTIAL_UNVERIFIED |
| pagespeed | url → performance_metrics | pagespeed | google.pagespeed_run | PARTIAL_UNVERIFIED |
| mobile | url → mobile_findings | pagespeed, local | google.pagespeed_run | PARTIAL_UNVERIFIED |
| schema | url → structured_data_findings | local | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| images | url → image_findings | local | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| internal_links | url → internal_link_findings | local | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| broken_links | url → link_health | local | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| indexability | url → indexability_signals | local, gsc | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| robots_sitemap | url → crawl_configuration | local | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| backlinks | domain_or_url → backlink_summary | provider | dataforseo.backlinks_summary_live | PARTIAL_UNVERIFIED |
| gsc | oauth_property → gsc_metrics | gsc | google.oauth_authorization, google.token_exchange, google.token_refresh, google.userinfo, google.gsc_list_sites, google.gsc_search_analytics | PARTIAL_UNVERIFIED |
| ga4 | oauth_property → ga4_metrics | ga4 | google.oauth_authorization, google.token_exchange, google.token_refresh, google.userinfo, google.ga4_account_summaries, google.ga4_run_report | PARTIAL_UNVERIFIED |
| ctr_opportunities | gsc_metrics → opportunities | gsc, local | google.gsc_search_analytics | PARTIAL_UNVERIFIED |
| ranking_opportunities | gsc_metrics → opportunities | gsc, local | google.gsc_search_analytics | PARTIAL_UNVERIFIED |
| conversion_opportunities | gsc, ga4 → opportunities | gsc, ga4, local | google.gsc_search_analytics, google.ga4_run_report | PARTIAL_UNVERIFIED |
| decline_detection | history → alerts | local | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| growth_opportunities | history, keywords → opportunities | local, providers | dataforseo.keyword_ideas_live | PARTIAL_UNVERIFIED |
| action_plan | findings → prioritized_actions | local, ai | groq.chat_completions, anthropic.messages | PARTIAL_UNVERIFIED |
| fix_verification | url, baseline → verified_fixes | local, providers | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| post_fix_impact | baseline, gsc, ga4 → impact_comparison | local | google.gsc_search_analytics, google.ga4_run_report | PARTIAL_UNVERIFIED |
| history | project → analysis_history | local | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| monitoring | rules → notifications | local, smtp | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
| reports | report_id → pdf_report | php | нет внешнего API-кандидата | PARTIAL_UNVERIFIED |
## Внешние API: протоколы, данные и требования к будущему адаптеру

### Groq Chat Completions
- Официальный протокол: POST https://api.groq.com/openai/v1/chat/completions; Authorization: Bearer; JSON с model/messages. Ответ содержит choices и usage (prompt_tokens/completion_tokens/total_tokens). Список моделей и JSON/structured-output режимы должны оставаться конфигурируемыми: модельные возможности изменяются.
- Ограничения по RPM/RPD/TPM/TPD зависят от организации и модели; фиксировать ответные rate-limit заголовки и retry-after, не кодировать показанные в документах примеры лимитов как гарантии. Счетчик usage ответа — база учета токенов, но не прайс: цена модели должна быть актуальной и версионированной.
- Методы на сгенерированном тексте — интерпретация/рекомендация, не независимое наблюдение о поисковой выдаче. Хранить model/provider/prompt version, токены, schema-validation outcome и evidence inputs. Никаких автоматических повторных оплачиваемых генераций при неизвестном результате.
- OfflineProviderFixtureAdapter соединяет успешные Groq/Anthropic envelope fixtures с существующей схемой AIResultValidator и отдельно возвращает fixture ошибки HTTP 429. AI alias anthropic поддерживается наряду с историческим claude. Всё остается офлайн, live acceptance отсутствует. Официальные страницы: https://console.groq.com/docs/api-reference и https://console.groq.com/docs/rate-limits.

### Anthropic Messages
- POST https://api.anthropic.com/v1/messages; заголовки x-api-key и anthropic-version; body как минимум model, max_tokens, messages; ответ content blocks и usage.input_tokens/output_tokens.
- Проверять типы содержимого и stop_reason, не предполагать что content[0] всегда текст. Ошибки имеют структурированный JSON error type/message/request_id; различать invalid request/auth/billing/permission/not found/conflict/too large/rate limit/transient overload. Не повторять оплачиваемую генерацию автоматически без явной политики и учета бюджета.
- Официальные страницы: https://docs.anthropic.com/en/api/messages и https://docs.anthropic.com/en/api/errors. В runtime-проекте адаптер/приемка пока не подтверждены.

### DataForSEO API v3
- Base URL https://api.dataforseo.com/v3; Basic auth login/password; JSON POST array of task objects. Проверять и верхний status_code/status_message, и каждый tasks[].status_code/status_message; сохранять task id, запрос без секретов, размер, timestamp, стоимость из ответа и фактическую конфигурацию endpoint.
- Search volume: POST /keywords_data/google_ads/search_volume/live. До 1000 ключей в task, но сервис оплачивает запрос, а не количество ключей; live-ограничения и цены сверять с аккаунтом и документацией перед любой котировкой. Отсутствующие данные/агрегированные запросы Google Ads не равно нулевому спросу.
- Органический SERP: POST /serp/google/organic/live/advanced. Локация и язык влияют на наблюдение; device/depth увеличивают стоимость. Записывать географию, язык, устройство, глубину, дату, engine и итоговую цену.
- Keyword ideas: POST /dataforseo_labs/google/keyword_ideas/live. Сервис принимает seed keywords (до 200), может вернуть релевантные термины и связанные показатели; это category/relevance-based база DataForSEO, а не полный рынок или гарантированный список спроса. Для клиентского topic можно использовать topic как один seed, но нужно явно показать location/language и фактическую доступность метрик.
- LLM Mentions target metrics: POST /ai_optimization/llm_mentions/target_metrics/live. Endpoint агрегирует упоминания для одного или нескольких domain/keyword targets (до 10) в разрезе platform/location/language; live задача может выполняться до 120 секунд и оплачивается. Это полезный внешний источник для выбранного набора, но не выполнение заданных пользователем произвольных prompts и не доказательство общей видимости во всех LLM. Дизайн текущего ai_mentions (entity + prompts) не совпадает с ним один-к-одному; потребуется согласовать contract/UI, прежде чем связывать.
- Backlinks summary: POST /backlinks/summary/live. target может быть доменом, поддоменом или страницей; параметры include_subdomains и include_indirect_links влияют на смысл и стоимость. Четко показывать выбранную область.
- Live endpoint выбран для единичного интерактивного тестового сценария, но он тарифицируется. Для асинхронной обработки использовать только после отдельного проектирования task_post → task_get/ready callback, подписанного/аутентифицированного callback, дедупликации, TTL и reconciliation. Никогда не отправлять повторный платный вызов при timeout без выяснения исхода.
- Официальные страницы: https://docs.dataforseo.com/v3/keywords_data-google_ads-search_volume-live/, https://docs.dataforseo.com/v3/dataforseo_labs/google/keyword_ideas/live/, https://docs.dataforseo.com/v3/serp/google/organic/live/advanced/, https://docs.dataforseo.com/v3/backlinks-summary-live/, https://docs.dataforseo.com/v3/ai_optimization/llm_mentions/target_metrics/live/, https://docs.dataforseo.com/v3/appendix-errors/, https://docs.dataforseo.com/v3/appendix-user-data/.

### Google OAuth, Search Console и GA4
- OAuth: authorization code + state + PKCE S256; сверять state с пользовательской сессией, сроком и tenant/project; ограничить redirect URI; минимальные read-only scopes. Секрет клиента и refresh token шифровать вне репозитория. Обрабатывать отмену пользователем, повторный callback, истекший/отозванный token и отсутствие доступа к resource.
- Search Console: POST /webmasters/v3/sites/{siteUrl}/searchAnalytics/query с startDate/endDate, optional dimensions/filters/rowLimit/startRow; ответ может не включать rows при пустом результате. Google сообщает верхние строки, не гарантирует полный набор при любых группировках; recent data может быть неполной. Не смешивать property-level и page-level aggregation. Хранить siteUrl и выбранные параметры вместе с evidence.
- GA4: POST /v1beta/properties/{property}:runReport с dateRanges, dimensions, metrics и фильтрами; response header/value arrays должны быть сопоставлены по имени и позиции, чтение может требовать pagination/limit, есть property quotas. Если используем returnPropertyQuota, хранить доступную quota metadata, не выдавать её за денежный баланс.
- Обе системы — клиентские источники, требуют видимой связи ресурса с конкретным проектом, повторной проверки доступа после сетевого запроса и правильного различия нулевых значений/пустой выборки/отказа.
- Официальные страницы: https://developers.google.com/identity/protocols/oauth2/web-server, https://developers.google.com/webmaster-tools/v1/searchanalytics/query, https://developers.google.com/webmaster-tools/limits, https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport, https://developers.google.com/analytics/devguides/reporting/data/v1/quotas.

### PageSpeed Insights
- GET https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=...; strategy/category задаются query parameters. Успешный ответ содержит lighthouseResult; loadingExperience/originLoadingExperience могут отсутствовать. Это lab data плюс доступные field data, не единый показатель для всякого URL.
- Хранить URL after redirect, strategy, категории/аудиты, версию Lighthouse, время сбора, доступность field data и provider error. Оценка PSI не равна собственному SEO score; UI должен показывать источник и ограничения. Не подменять квотную ошибку показателем.
- Официальная схема: https://developers.google.com/speed/docs/insights/v5/reference/pagespeedapi/runpagespeed.

### PayPal (контракт отключен)
- Возможная схема для будущей sandbox фазы: OAuth client_credentials → POST /v2/checkout/orders → клиентское approval → POST /v2/checkout/orders/{id}/capture; возврат POST /v2/payments/captures/{capture_id}/refund. На поддерживаемых write-запросах PayPal-Request-Id помогает идемпотентности, но локальная бухгалтерская уникальность и reconciliation всё равно обязательны.
- Webhook проверяется по официальному verify-webhook-signature с webhook_id и полным набором transmission headers/event. Дедупликация по event id, проверка суммы/валюты/merchant/reference против локального topup, переход состояния в одной транзакции. Повтор webhook не должен кредитовать кошелек повторно. Сумма пополнения $10 minimum и финансовый ledger остаются требованиями продукта.
- В проекте договор лишь специфицирован; реальная интеграция и даже sandbox запросы отключены. PayPal не является поставщиком SEO данных и не учитывается в расходе на анализ.
- Официальные страницы: https://developer.paypal.com/api/rest/authentication/, https://developer.paypal.com/docs/api/orders/v2/, https://developer.paypal.com/docs/api/payments/v2/, https://developer.paypal.com/api/rest/webhooks/.

### Внутренние механизмы
- local: существующие PHP анализаторы/правила должны выдать наблюдения с URL, кодом проверки, фактическим источником, временной меткой/фрагментом evidence и ограничением. До проверки не считать весь фактор реализованным.
- smtp: локальная outbox/transport, не SEO API; тест должен подменять транспорт.
- php/pdf: локальный рендеринг отчета; нет внешнего API. Тестировать кодировку и содержимое после того, как будет дано разрешение на тесты.
- provider / providers: обобщенный source ID не говорит, какой endpoint и алгоритм реально вызывается; это пробел спецификации, зафиксированный как кандидат/blocked.

## Обязательные правила для тестовых адаптеров

1. Только детерминированный fixture transport по умолчанию; у live transport отдельный явно запрещенный флаг, allowlisted host/path, TLS verification, тайм-ауты и отсутствие редиректов.
2. Fixture transport возвращает status/body/headers одинаково для успеха, пустого ответа, 4xx, 429, 5xx, некорректного JSON, обрезанного ответа и тайм-аута. Во время текущей фазы эти случаи описаны, но не запускаются.
3. Для каждого вызова сохранять service_id, tenant/project IDs, run_id, provider operation/model/version, параметры без токенов/секретов, response hash, status, freshness, units/cost source и fixture/live flag. Фикстура никогда не создает резерв/списание.
4. Повторный запуск/дедупликация и сравнение baseline должны быть объяснены; при изменении исходной страницы или профиля провайдера cache invalidation обязателен.
5. SSRF-защита применяется до локального fetch любого пользовательского URL: DNS/IP/redirect revalidation и запрет private/link-local/reserved ranges. Google resource IDs проверяются отдельно; не использовать URL клиента как произвольный API URL.
6. Все внешние вызовы имеют tenant permission checks до запроса и после него, потому что доступ может быть отозван во время запроса.
7. Сохранять различие FACT, INTERPRETATION, RECOMMENDATION и FORECAST. LLM-предположение никогда не становится FACT без источника.
8. Ни один API/фикстура не доказывает эффективность рекомендации или завершенность фактора. Итоговое доказательство — полный индивидуальный сквозной сценарий после отдельной тестовой фазы.

## Проверяемые исходники этого изменения

- config/provider_protocols_v476.json — провайдеры, операции, сервисная связь, текущие блокировки и политики.
- src/Platform/ProviderProtocolContracts.php — структурированные endpoints и требования запроса/ответа, без сети.
- verification/v476/provider_fixtures/ — синтетические positive/empty/error/payment shape fixtures.
- verification/v476/no_tests_per_user_request.json — что именно отложено и почему.


## Текущий PHP путь исполнения и алгоритмические пределы

Это важная часть API-спецификации: транспорт провайдера не считать действующей интеграцией только из-за наличия класса. Фактический offline dispatcher — src/Services/OfflineServiceGateway.php; его readiness() различает локальные расчеты, подготовительные пути, fixture-only обработчики и отсутствие реализации. Перечень для каждого сервиса хранится в поле observed_code_path и offline_readiness_state файла config/provider_protocols_v476.json.

- LocalPageAnalyzer::run принимает URL как label и предоставленный вызывающей стороной HTML до 1 MiB; сам URL по сети не загружает. Считает наблюдения над DOM/markup (например title, description, headings, robots meta, canonical, links, images, JSON-LD, viewport). Это нельзя выдавать за live crawl: HTTP status, redirects, robots fetch, rendered DOM/JS, computed style, CWV и реальный Google index не получаются этим парсером. Фактическую точность нужно покрыть golden input/output fixtures.
- LocalDataProcessors::run получает уже собранные метрики/историю и применяет правила/эвристики. Например, decline_detection использует падение 20%, CTR/ranking opportunities используют пороги sample size/позиции/CTR, post_fix_impact считает delta и явно помечает attribution NOT_ESTABLISHED, growth_opportunities описывает динамику, не делает прогноз. Такие результаты зависят от корректности и полноты upstream данных.
- LocalAdditionalProcessors::run обрабатывает структурированные keywords/GSC/GA4 данные; это не соединяет систему с GSC/GA4 и не генерирует DataForSEO сведения само по себе.
- LocalOperationalProcessors::run описывает локальные action plan, content gaps, monitoring и report пути; он не подтверждает внешнюю доставку уведомлений или бизнес-эффект рекомендаций.
- OfflineEvidenceExecutors::runBound для rank_tracking, competitor_analysis, pagespeed и backlinks принимает только предметно связанные фикстуры. Эти ответы полезны для контракта renderer/normalizer, но не являются наблюдениями внешнего провайдера.
- OfflineGoogleMetricsAdapter валидирует синтетические GSC/GA4 заголовки и преобразует ответы через GoogleMetrics::normalizeGsc/normalizeGa4; OfflineServiceGateway::executeGoogleMetricsMock связывает GSC/GA4 fixture с contracts без OAuth/DB. OfflineServiceGateway::executePageSpeedMock привязывает PSI fixture к exact URL. Это демонстрационные пути, не пользовательские verification.
- DataForSeoAdapter::prepare / normalize и OfflineProviderTransport / OfflineServiceGateway::executeDataForSeoMock реализуют offline-контракт request → fixture → нормализация → DEMO domain result для rank_tracking, backlinks и keyword_recommendations. Network transport, persistence, billing и клиентская приемка не реализованы этой веткой.
- GoogleMetrics::fetch содержит реальные HTTP-вызовы GSC/GA4 с OAuth; они не вызываются в этой фазе и не считаются приемкой. Код DataForSeoAdapter строит inert request templates и нормализует синтетические ответы для Keyword Ideas, SERP, backlinks, search volume и LLM Mentions. OfflineProviderTransport читает только allowlist fixtures; OfflineServiceGateway связывает template → DEMO fixture → domain result для rank_tracking, backlinks и keyword_recommendations. HTTP transport, live billing, DB persistence и production acceptance не добавлены.
- Для ai_mentions обнаружен кандидат DataForSEO LLM Mentions target_metrics; это агрегированная выборка конкретного поставщика с ограничениями платформы/локации/языка. Она не эквивалентна списку произвольных prompts текущего сервиса; требуется согласованный входной контракт и точное описание evidence.

Для более точной тестовой постановки сверять конкретную функцию/поля в PHP с этим guide перед каждым сценарием. Изменение входа/выхода потребует обновления guide, provider manifest, fixture и будущего contract test одной транзакцией работы.

### Google connection APIs already used by code
- OAuth token exchange and refresh: POST https://oauth2.googleapis.com/token. Authorization-code exchange also sends code_verifier from PKCE; refresh uses refresh_token. Keep secrets out of logs and distinguish access-token expiry from refresh-token revocation. See https://developers.google.com/identity/protocols/oauth2/web-server.
- User identity: GET https://openidconnect.googleapis.com/v1/userinfo with bearer token; treat sub as stable identity key, email as display/contact identity only. Source GoogleOAuth::identity now uses this canonical documented URL. See https://developers.google.com/identity/openid-connect/reference.
- Search Console resource discovery: GET https://www.googleapis.com/webmasters/v3/sites, scoped webmasters.readonly; response siteEntry contains sites and permission levels. Do not treat an unverified site as owned. See https://developers.google.com/webmaster-tools/v1/sites/list.
- GA4 resource discovery: GET https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200&pageToken=..., scoped analytics.readonly; follow nextPageToken and preserve accessible property IDs only. See https://developers.google.com/analytics/devguides/config/admin/v1/rest/v1beta/accountSummaries/list.
