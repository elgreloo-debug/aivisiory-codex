# v421 — SEO evidence presence and offline regression

## Actual changes
- B04: a zero-length heading jump list is NOT_MEASURED unless at least one analyzer heading count (on_page.h1_count or headings.total) is supplied. Zero headings can be a valid observed input; it is not a guarantee of SEO quality.
- A24: zero JSON-LD blocks is NEEDS_REVIEW rather than OBSERVED in both structural and legacy branches. It is not automatically an error or proof that structured data is required; it prevents a misleading positive status.
- Added tests/test_factor_presence_v421.php with 9 positive/negative checks.

## Executed tests
- Eight selected groups passed; see verification/v421/selected_tests.txt.
- PHP lint: 668/668 files passed; see verification/v421/php_lint.txt.
- 35 service empty-evidence controls and 349 factor empty-evidence controls passed. These are NOT 35 live service integrations or 349 fully implemented measurements.

## Launch blockers
- Remaining canonical factors need measured inputs and scoped evidence contracts.
- Browser/HTTP authentication, RBAC, CSRF, tenant isolation, UX and EN/RU/UA localization need end-to-end tests.
- MySQL concurrency/transactions and PayPal settlement need live integration verification.
- HTML DOM/mbstring-dependent positive service fixtures remain environment-blocked.
- Live external provider APIs are intentionally deferred by project policy.
- V8.13 public prototype preserved unchanged.
