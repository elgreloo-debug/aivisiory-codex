# v388 — Strict PDO billing amounts

Fixed a financial boundary in `OfflineJobBillingLink`: a database value for `quote_cents` was previously cast to integer without validation, potentially accepting malformed strings such as `250.99`, `2e2`, or overflowing amounts. `JobBillingPolicy::parseDatabaseCents` now accepts only positive native integers or canonical base-10 positive integer strings within `PHP_INT_MAX`. Invalid amounts fail closed before attaching a reservation to an offline job.

New regression `tests/test_billing_database_cents_v388.php` covers valid/invalid values and checks that the link calls the strict parser. Prior billing policy tests were rerun. This is a local pure-policy test, not a live MySQL transaction test. DOM, mbstring, MySQL and external API integration are not established by these tests. Other autonomous priorities remain open.
