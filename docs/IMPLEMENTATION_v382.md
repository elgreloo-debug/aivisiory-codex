# v382 — SSRF and response budget hardening

- Fixed `src/Seo/SafePageFetcher.php`: verify the connected peer IP against the DNS-pinned address. A mismatch now fails closed (`HTTP_PEER_MISMATCH`).
- Enforced a 16 KiB response-header budget in addition to the existing 2 MiB body budget. Oversized responses now fail with `HTTP_RESPONSE_LIMIT`.
- Added `tests/safe_page_fetch_limits_v382.php`. The test is static because network access is deliberately not used and the runtime may lack cURL.
- Kept disabled proxy use, automatic redirects, and untrusted DNS addresses.

Limitations: No real HTTP, DOM, MySQL, browser or external API test was performed. This is one security fix, not closure of the full autonomous backlog.
