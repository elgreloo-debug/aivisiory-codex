# v315 — HTTP factor evidence correctness

## Implemented
- A01: terminal 3xx, 4xx and 5xx no longer treated as successful responses.
- A26: checks all captured hops for errors, not only terminal status.
- A08: flags terminal redirects and redirect responses without Location.
- A09: normalizes URL scheme/host/default port/path before checking repeated URLs.
- A04: reads multiple X-Robots-Tag values, splits comma-separated directives, flags potential indexing/snippet restrictions; preserves scope limitations.
- Added `tests/test_http_factor_evidence_v315.php` covering the above and retained v314 compatibility.

## Verified
- PHP syntax of changed class PASS.
- v314 and v315 HTTP evidence tests PASS.
- No network calls, no DB connection, no paid APIs.

## Remaining
- 349 factor-specific algorithms are not complete. v315 refines 5 of 7 previously added HTTP observations, does not add new factor IDs.
- HTTP capture ingestion into persistent analysis flow remains incomplete.
- Real HTTP captures, MySQL and browser end-to-end verification deferred to Work.
- No claim of release readiness.
