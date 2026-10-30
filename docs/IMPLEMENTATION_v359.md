# v359 — quote consent and JSON-LD structural evidence

Implemented:
- `src/Finance/QuoteConfirmation.php`: expiring HMAC-SHA256 fixed-quote consent bound to user, project, job, service and USD cents. Requires a secret of >=32 bytes. Pure module; not yet integrated into customer-facing quote/reserve endpoint. No assertion of complete financial flow.
- `src/Seo/StructuredDataDiagnostics.php`: bounded JSON-LD parsing and structural observations for @graph and embedded entities; reports JSON errors, missing top-level @context and invalid types/ids. This does NOT validate Schema.org semantics or Google rich-result eligibility.
- `src/Seo/HtmlSignals.php` now exposes `structured_data_diagnostics` while retaining original `structured_data` contract.

Unfinished: authenticated server-side quote issuance and client confirmation endpoint, atomic reserve+link+enqueue workflow, real MySQL concurrency and recovery tests, all 35 services and all 349 factors, end-to-end UI and admin ACL audit. Do not enable external providers or charge on unverified evidence.
