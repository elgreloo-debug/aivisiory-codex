# v413 — Offline factor evidence integrity

Improved `src/Seo/FactorEvidence.php` to reject inconsistent counts for internal link factors B16/E01, FAQ evidence B19, and JSON-LD A24. Invalid diagnostic JSON-LD counters fall back to consistent legacy evidence if present, otherwise NOT_MEASURED. Added `tests/test_factor_consistency_v413.php` with positive and contradictory fixtures.

No external API, database, or browser calls. Environment extensions DOM/mbstring/pdo_mysql remain missing; no full integration certification.

Test logs: `verification/v413/selected_tests.txt` and `php_lint.txt`.
