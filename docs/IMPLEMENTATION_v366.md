# v366 — normalized internal link evidence

- Added `src/Seo/InternalLinkEvidence.php` and integrated `normalized_internal_link_evidence` into `HtmlSignals`.
- Deterministic single-page observations: relative URL resolution, dot-segment normalization, duplicate target counting, empty/generic anchors, internal nofollow and malformed URL rejection.
- Fragment identifiers ignored when aggregating targets; query strings retained to avoid conflating potentially different resources.
- Security: no outbound network access; bounds of 20,000 links; no userinfo URLs accepted.
- Verified PHP unit test `tests/test_internal_link_evidence_v366.php` and regression `tests/test_international_seo_evidence_v365.php`.
- Limitation: DOM extension availability not confirmed in this environment; full HtmlSignals runtime integration and browser/MySQL/API scenarios are not verified. No claim of complete 35 services or 349 factors.
