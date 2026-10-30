# v307 — canonical factor/service implementation backlog

This release adds a reproducible, **non-certifying** implementation inventory from `config/factors.json` (349) and `config/services.json` (35), joined to `audit/v278/factor_matrix.csv`. It checks IDs, detects duplicate/missing factor rows and rejects unknown service mappings. Run `python scripts/build_implementation_backlog_v307.py` to regenerate `verification/v307/implementation_backlog.json` and `.csv`.

## Honest baseline

The v278 historical audit reports 114 PARTIALLY_IMPLEMENTED, 198 NOT_IMPLEMENTED, 36 NEEDS_CONNECTION, and 1 MOCK_ONLY. These are *historical baseline classifications*, not current v307 re-audit verdicts. Newer versions have implemented individual enhancements; none is automatically upgraded to VERIFIED. All 349 factors and 35 services are **not yet independently certified**. Existing service registry status is `planned` for all 35; this does not mean there is no working code.

## Completion gate per factor

1. Define exact input data source, timestamp, period, units, limitations and no-data behavior.
2. Implement deterministic factor-specific algorithm; do not infer live observations from missing API connections.
3. Return evidence, confidence/limitations, actionable recommendation and safe next action.
4. Persist/version result; render in the existing single-page analysis with EN/RU/UA support.
5. Add negative, edge and functional tests, then validate integration in Work.

## Completion gate per service

Verify request validation, authorization/tenant isolation, actual algorithm and data source, report contract, UI integration, billing quote/reserve/charge/release (where relevant), error paths, idempotency, and full integration tests. Do not mark complete until all pass.

## Work sequence

1. Implement missing and partially implemented factors in small cohesive service batches, using the generated backlog as the work queue.
2. Wire each batch into existing saved reports and unified results/recommendations UI; do not create parallel registries or a second task store.
3. Finish client dashboard navigation, report/task lifecycle, access boundaries and translations.
4. Finish internal operations admin (users, projects, provider health, cost/margin, queues, audit), not a public-page CMS.
5. Finish wallet/payment accounting and robust idempotency; leave live PayPal off until Work.
6. In Work: enable DOM/mbstring/MySQL, execute full PHP/browser/ACL/financial tests, then connect API providers and PayPal with explicit authorization.

## Checks this release

Script executed and generated full 349-row backlog, 35-service coverage map. This does **not** implement the missing algorithms or complete the SaaS, and does not substitute for full regression tests.
