# v405 — Internal Linking sample coverage

- `SiteInternalLinkGraph` now exposes `unselected_same_origin_targets` and `external_targets` per source page, deduplicated by comparison URL identity.
- Targets outside the supplied page sample are not classified as broken; external URLs are not verified. Existing selected-page edge, depth, and cycle metrics remain unchanged.
- New test: `tests/test_graph_unselected_targets_v405.php`.
- Scope: selected local graph tests and PHP syntax. No MySQL, DOM, browser, external API or full 35-service end-to-end verification.
- Still open: complete positive/negative test matrix for 35 services, 349-factor evidence mapping, HTTP/ACL, financial and integration tests.
