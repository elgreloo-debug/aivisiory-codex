# v363: customer quote and confirmation API (offline code)

Added `POST /api/job-billing.php` with `action=quote` and `action=confirm`, both authenticated, CSRF-checked and project-scoped. `quote` issues an expiring HMAC token for a server-derived fixed-price quote. `confirm` verifies token and invokes atomic reservation/binding. Price and quote fields from request JSON are not accepted as pricing authority. Explicit server pricing allowlist `config/verified_fixed_prices.json` is empty by default; no chargeable service is enabled without independently verified prices. Set a strong random `AIVISIORY_QUOTE_SIGNING_SECRET` (>=32 bytes) in server environment before use. No API keys stored in source.

Operational limitation: quote is not persisted; server pricing changes invalidate existing quote tokens, requiring the client to request a new quote. A customer-facing UI for explicit price acceptance is not yet wired. PHP CLI lint and local static/unit tests do not establish MySQL transaction correctness or concurrency safety. Test on real MySQL in Work before enabling prices or billing. Do not treat this as production-ready.

Remaining priorities: UI confirmation and wallet balance UX; MySQL integration and concurrency tests; post-run charge/release and reconciliation end-to-end; 35 services and 349 factors; admin ACL/browser testing.
