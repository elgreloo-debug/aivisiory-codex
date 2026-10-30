# v325 — Coverage on the authenticated client action page

- Read-only optional `factor_coverage` in existing `/action-progress` response from saved report; no new API or database table.
- Validated summary counts and category totals before exposing them; old reports without the summary remain supported.
- Localized EN/RU/UK coverage section with measured, missing, review and category counts, populated through safe DOM `textContent`.
- No false claim that measurement equals factor certification.

## Limits
- Full 349 algorithms and 35 services are not finished.
- PHP syntax and isolated tests are not browser, database, external API or payment tests.
- Browser integration of this UI is not verified here.
