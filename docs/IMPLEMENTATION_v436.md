# AIVisiory v436 — autonomous hardening and conservative clean build

## Corrected
- D06 Organization schema presence cannot be OBSERVED solely from a declared type; requires consistent positive entity counts and valid blocks.
- G15 Brand Consistency cannot be OBSERVED without an explicit confirmed brand reference and valid checked/matched title counts. Partial matches are NEEDS_REVIEW, impossible counts NOT_MEASURED.

## Added
- `tests/test_evidence_integrity_v436.php`: nine positive and adversarial assertions.
- `scripts/static_contract_gate_v436.py`: bounded offline contract smoke checks.
- `verification/v436/summary.json`: verification and limitations.
- A separate conservative CLEAN archive that excludes Python caches, temporary files and VCS metadata only. Historical verification/audit evidence is deliberately preserved because dependencies are not exhaustively established.

## Remaining gates
- 17 positive service tests blocked by DOM/mbstring; MySQL migrations/transactions; full RBAC/CSRF via HTTP; browser UI and PDF; live API sandbox after local acceptance.
- 349-factor registry is not equivalent to 349 fully measured factors. V8.13 visual equivalence not confirmed here.
- No claim of production readiness.
