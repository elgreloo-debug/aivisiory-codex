# v418 — offline evidence boundaries and adversarial wallet tests

- A22 (hreflang): empty declaration arrays no longer count as an observed hreflang audit; they remain NOT_MEASURED. Nonempty declarations are observations of markup, not verification of reciprocal links.
- B18 (content formatting): reject contradictory counts where list items exist but the page has zero lists.
- Added `tests/test_factor_evidence_boundary_v418.php` with positive and negative fixtures.
- Added `tests/test_wallet_adversarial_v418.php` covering valid settlement, duplicate settlement, foreign ledger, mismatched deltas, reserve imbalance, overcharge and malformed numeric inputs. No database transactions were run.
- Regressions: factor measurements v411, factor integrity v414, security regression v383, systematic no-evidence 35 services / 349 factors v402.
- PHP syntax audit in `verification/v418/summary.json`.

These are offline checks, not full coverage of 349 factors or real-world security/finance certification. V8.13 design remains unchanged. No external APIs, XAMPP or MySQL were used.
