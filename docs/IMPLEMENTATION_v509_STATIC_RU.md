# Статические исправления аудита v509

Без запуска тестов исправлены источниковые несоответствия Service Workbench и GA4 import:

- Form schema reader использует v507 contract, а не v505.
- GSC/GA4 wrapper rejects unmodeled and duplicate dimensions/headers, avoiding silent loss of row granularity.
- GA4 `totalRevenue` is converted to integer ISO currency minor units using `Intl.NumberFormat` fraction digits; unsupported nonzero precision is rejected instead of rounded.
- Currency must come from `response.metadata.currencyCode`; arbitrary root-level fallback removed.
- `revenue_cents` legacy field receives localized EN/RU/UA input label that explains its currency minor-unit meaning; provider-context errors now mention currency precision.
- Contract generator references v507 schema documents; JSON import acceptance inventory contains the additional currency/exponent cases as `NOT_RUN`.

Подробности — `docs/FULL_DEEP_AUDIT_v509_RU.md` и `verification/v509/STATIC_AUDIT_FINDINGS_v509.csv`. Все эти исправления остаются `FIXED_UNVERIFIED`. Ни один тест, lint, браузер, HTTP, PHP server, MySQL/phpMyAdmin, migration, queue, payment или внешний API не запускался. Сертификация остаётся 0/35 сервисов и 0/349 факторов.
