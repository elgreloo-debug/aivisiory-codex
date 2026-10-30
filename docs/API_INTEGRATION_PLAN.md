# План интеграций после отдельного разрешения

Реальные Groq/Claude/DataForSEO/Google OAuth/GSC/GA4/PayPal и provider sandbox не запускались. Внешние SVG получены из публичного лицензированного asset package, не из платных API; runtime использует локальные файлы.

Сначала владелец выбирает providers/models/products, budgets/quotas/TTL, подтверждает cost/price/70% target economics и отдельно разрешает конкретный sandbox/API. Затем в environment settings добавляются только необходимые bindings/destinations; значения не вводятся в чат, Git или ZIP. Существующая platform Git authentication не заменяет credentials сторонних API.

Для каждого разрешённого провайдера: проверить auth/rotation, schema/version, success/empty/error/timeout/rate-limit, validation/provenance/freshness, idempotency/dedup/cache/retries/cost caps, корректную reservation/settlement/release цепочку и fail-closed. PayPal только sandbox после отдельного разрешения; replay/refund/capture/webhook checks без настоящих денег. Реальный production rollout — отдельное решение и разрешение.
