# v398 — Cross-page URL comparison hardening

- Added `ComparisonUrl::key` to compare absolute HTTP(S) URL identities consistently (scheme/host case, default ports, fragments, dot segments), while preserving query strings while treating trailing slashes as equivalent within the selected-page graph. This is a comparison key, **not** a claim about Google's canonical URL.
- `SiteInternalLinkGraph` uses the shared comparison key for nodes and links, preventing duplicate edges and false orphans caused by URL presentation differences.
- `ProjectGraphFactorIntegration` rejects reports whose target is absent from the authorized selected-page graph and compares zero-incoming/zero-outgoing evidence with normalized URL identities.
- Added complex fixtures for equivalent URLs, distinct query strings, invalid URLs, graph deduplication and duplicate page detection.
- SQL ACL contract, keyword factor integration, and selected older regressions rerun; full HTTP/MySQL/DOM runtime remains untested.
- Existing 35-service and 349-factor catalogs are not claimed fully implemented; no external API calls made.
