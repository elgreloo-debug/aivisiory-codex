# API стоимость, остатки, токены — проверка документации 2026-10-20

**Доступы пока не предоставлены; реальных значений балансов нет.** DEMO-цифры не являются тарифами провайдеров.

| Провайдер | Фактическая стоимость операции | Баланс / остаток | Токены / лимиты | Реализация |
|---|---|---|---|---|
| DataForSEO v3 | `tasks[].cost` у выполненной задачи; `appendix/user_data` возвращает прайс (базовый, доп. платные параметры могут не учитываться) | `GET /v3/appendix/user_data` → `money.balance` | `rates.limits` и `rates.statistics` для ограничений, токены только в некоторых LLM-операциях | можно подключить после выдачи логина/API-пароля в локальной среде |
| OpenAI API | response `usage.input_tokens`, `usage.output_tokens` × актуальная цена модели; `GET /organization/costs` — агрегированные расходы, не точный счёт на отдельный запрос | единый гарантированный API endpoint «остаток кредитов» не подтверждён; не показывать выдуманный баланс | usage в каждом ответе; usage API агрегаты, rate limits отдельно | нужен API key для реальных запросов; admin key для org-costs при наличии прав |
| Google Search Console | пользовательские данные, квоты, нет общедоступного per-call платного тарифа | денежный баланс не применим | квоты по сайту/проекту, Google Cloud Console; не «остаток токенов» | Google OAuth read-only пользователя |
| Google Analytics Data API (GA4) | квоты, не цена за обычную операцию | денежный баланс не применим | `returnPropertyQuota` в ответе API, при запросе quota | Google OAuth read-only пользователя |
| Google PageSpeed Insights | API quota, без per-request денежного баланса | денежный баланс не применим | квоты в Google Cloud | API key по необходимости |
| PayPal | fees в транзакциях/отчётах, зависит от merchant agreement | balance/reporting API при наличии прав, это **merchant** деньги, не бюджет SEO-операций | токенов LLM нет | Sandbox OAuth + webhooks и сверка; не смешивать с расходами на анализ |

Официальные источники:
- https://docs.dataforseo.com/v3/appendix-user-data/
- https://help.openai.com/en/articles/10478918-reviewing-api-usage-and-costs
- https://developers.openai.com/api/reference/resources/admin/subresources/organization/subresources/usage/methods/costs
- https://developers.google.com/webmaster-tools/limits
- https://developers.google.com/analytics/devguides/reporting/data/v1/quotas
- https://developer.paypal.com/docs/api/transaction-search/v1/

**Безопасность:** не отправляйте ключи в чат. Для тестов в локальной среде: DataForSEO login/password, OpenAI API key и при необходимости admin key, Google OAuth client configuration, PayPal Sandbox credentials. Не запрашивать все одновременно: сначала DataForSEO и OpenAI для себестоимости.

**Правило финансов:** preview из DEMO запрещено CONFIRM/RESERVE/CHARGE. Для платной версии необходимы VERIFIED тарифы, учёт доп. параметров, срок годности котировки, резерв по максимальной цене, ограничения затрат и атомарная бухгалтерия.
