# v414 — Offline evidence consistency

Added validation for contradictory internal link totals (unique + repeated must equal total when repeated count is supplied), and inconsistent FAQ question counts from two local extractors. Hardened the sentence length proxy to reject zero and nonfinite values. These changes avoid promoting contradictory evidence to OBSERVED; they do not certify search ranking or Google outcomes.

New regression test: `tests/test_factor_integrity_v414.php`. Test logs: `verification/v414/selected_tests.txt`, `verification/v414/php_lint.txt`.

Remaining: missing DOM/mbstring/PDO MySQL, real DB/browser/API tests; full 349 factor measurement coverage is not achieved. Approved V8.13 design is unchanged.
