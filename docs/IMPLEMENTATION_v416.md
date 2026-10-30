# v416 — Offline URL identity integrity

Changed `LocalContentGapEvaluator` and `LocalCannibalizationEvaluator` to compare supplied URL identities consistently. Scheme and host are case-insensitive, default HTTP/HTTPS ports are normalized, trailing slashes and fragments do not create distinct URL identities, and query strings remain distinct. No network requests are made.

Added `tests/test_url_identity_v416.php` covering target/competitor alias rejection, duplicate competitor aliases, duplicate page aliases, and distinct query-string URLs.

Verified: new test, existing content-gap test, existing snapshot/cannibalization test. PHP syntax lint and ZIP integrity recorded separately. This is not a full URL canonicalization or SEO canonical-tag decision: redirects, percent-encoding equivalence, IDNs, tracking parameters and site-specific URL rules require separate evidence.

Unverified: DOM/mbstring-dependent tests, MySQL transactions, browser/UI flows, live providers and payments, all 349 factor algorithms.
