# v415 — Cross-analyzer evidence integrity (offline)

Changes:
- B19: question/answer counts must reconcile when nearby answer counts are supplied.
- A24: JSON-LD legacy and structural analyzers must agree on block and invalid-JSON totals; contradictory results become NOT_MEASURED.
- G09: named + unnamed entities must equal typed entities; valid blocks cannot exceed independently counted JSON-LD blocks.
- New positive/negative test `tests/test_factor_cross_analyzer_v415.php`.

Verified with PHP CLI: v415 cross-analyzer test, v414 integrity test, v411 factor measurements, v410 matrix integrity, v368 JSON-LD factor, v370 trust mapping, v372 unified factor actions, v402 35/349 no-evidence safety. 661 PHP files pass syntax lint. These tests use synthetic supplied evidence, not live HTML crawling or search-engine data.

Unverified: DOM and mbstring-dependent positive scenarios, MySQL/PDO transactions, HTTP/browser flows, live providers and payments, complete measured coverage of all 349 factors. Approved V8.13 prototype not modified.
