# v294 — Internal linking page-local observations

Added `internal_linking` to `Seo\\HtmlSignals::inspect` output. The existing `links` counters and other return keys remain intact. Metrics: total internal links, unique and repeated raw internal href values, internal `nofollow`, empty-text anchors, image-only anchors, generic anchor text, and external links. Does not crawl targets or assert orphan pages, broken links, or SEO impact. Relative href variants are deliberately **not** deduplicated to canonical URLs.

Validation: PHP lint and ZIP integrity only. DOM-dependent functional/integration tests deferred to Work as requested. Do not interpret this as certification of 35 services / 349 factors.
