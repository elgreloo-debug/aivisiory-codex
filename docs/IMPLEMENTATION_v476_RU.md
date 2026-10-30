# AIVisiory v476 — offline provider adapters и service mock paths

Дата: 28.10.2026

## Выполненная разработка

1. Добавлен src/Platform/DataForSeoAdapter.php:
   - безопасно строит инертные v3 POST templates без credentials и отправки;
   - поддерживает Keyword Ideas, Google Ads search volume, Google Organic SERP, backlinks summary и LLM Mentions target metrics;
   - проверяет входы/лимиты, task-level/top-level ошибки, cost и response shape;
   - не подменяет null search_volume нулем, сокращает длинные строки, фильтрует опасные provider URLs и маркирует все offline результаты DEMO.
2. Добавлен src/Platform/OfflineProviderTransport.php: фиксированный список DEMO fixtures, безопасный путь файла, размер/JSON/status check, возможность представить HTTP 429 из fixture. В классе отсутствует HTTP-клиент.
3. OfflineServiceGateway получил полный provider fixture путь для rank_tracking, backlinks и keyword_recommendations: request builder → fixture → проверка task.data against request → normalizer → ожидаемый service output contract. Результаты не могут создавать расходы и явно остаются DEMO_NOT_LIVE.
4. Добавлен путь PageSpeed fixture, связанный с точным URL (несовпадающий URL отвергается).
5. Добавлен OfflineGoogleMetricsAdapter для GSC/GA4: проверяет колонные заголовки, даты, границы CTR/значений и использует уже существующие GoogleMetrics normalizers. Gateway может создать service-level DEMO ответы без OAuth или DB.
6. Добавлен OfflineProviderFixtureAdapter для Groq/Anthropic: успешные ответы идут через существующий AIResultValidator; синтетические 429 ответы возвращаются как DEMO_ERROR. Поддержан alias anthropic в запросе, preflight/model registry и нормализации рядом с историческим claude.
7. Зафиксированы и добавлены fixtures Google OAuth token exchange/refresh, UserInfo, GSC sites, GA4 account summaries, PayPal token/refund, ошибки провайдеров и DataForSEO keyword ideas/AI mentions. Все токены и платежные события фиктивные и не действительны.
8. В реестре отражены точные provider-кандидаты для каждого сервиса. DataForSEO LLM Mentions является агрегированным кандидатом, но не исполняет произвольный список prompts текущего ai_mentions; это contract mismatch, не скрытый как готовая функция.
9. Справочник v476 обновлен с реальными dispatcher paths и документацией DataForSEO Keyword Ideas/LLM Mentions.

## Ограничения и статус

- Ни один настоящий HTTP/API, OAuth, PayPal sandbox/live, кошелек или внешние credentials не использовались.
- Новые provider adapters исключительно offline contract/mock code; HTTP transport, live pricing/reservation, DB persistence, клиентское отображение и recheck не добавлены этим изменением.
- 35 сервисов остаются PARTIAL_UNVERIFIED. Mock path добавлен только для rank_tracking, backlinks, keyword_recommendations, pagespeed, gsc/ga4 result normalization и общего AI envelope normalizer.
- 349 факторов: индивидуально сквозная сертификация 0/349.
- По инструкции этапа тесты, PHP lint, HTTP, browser, MySQL и API вызовы не выполнялись. Весь новый код требует проверки в согласованной Codex тестовой фазе.

## Файлы

- config/provider_protocols_v476.json
- docs/SERVICE_API_PROTOCOL_GUIDE_v476_RU.md
- src/Platform/DataForSeoAdapter.php
- src/Platform/OfflineProviderTransport.php
- src/Google/OfflineGoogleMetricsAdapter.php
- src/AI/OfflineProviderFixtureAdapter.php
- src/Services/OfflineServiceGateway.php
- verification/v476/provider_fixtures/
- verification/v476/no_tests_per_user_request.json
