# v280 — incremental local algorithm implementation

Base: full v279 archive. No live API, PayPal, SMTP or remote providers used.

## Changed
- `src/ServiceWorkbench/Analyses.php`: backlink import now computes separate supplied follow/nofollow counts and missing anchor text counts, while retaining the existing backlink/referring-domain metrics and strict input validation.
- `tests/backlink_evidence_v280.php`: asserts aggregate counts and rejects string-typed `nofollow`.

## Verification
- PHP syntax check: PASS.
- New backlink evidence test: PASS.
- Existing `tests/service_workbench_v276.php`: BLOCKED at `PHP_DOM_EXTENSION_REQUIRED`; this environment lacks PHP DOM, so no full-regression claim is made.

## Limitations
These counts describe only imported data, not a live backlink crawl, verified link attributes, link quality, rankings or SEO outcomes. This patch does not complete the 35 services / 349 factors or certify production readiness.
