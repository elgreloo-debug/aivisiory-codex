# Blog v32: implemented versus pending

- Implemented: PDO repository fetching only six published rows plus one sentinel per request; deterministic order; SQL bound LIMIT/OFFSET; editorial gate; server-side HTML escaping; async fetch appends HTML returned by PHP backed by MySQL; public locale `ua` maps to internal `uk`; CLI draft importer is idempotent for drafts.
- Not implemented: public PHP blog listing page rendering first six cards, production route integration, images, final editorial review and publishing workflow. The AJAX endpoint path is a temporary XAMPP path; integrate with canonical router and base path before use.
- The 18 existing draft translations are NOT approved for publishing. The importer intentionally stores them as drafts and `published_at=NULL`. A blog with zero approved posts shows zero posts; never silently publish unreviewed content.
- Security review needed before production: CSP and HTML sanitizer for trusted seeded article body, content review, error logging, automated SQL integration tests, rate limiting if abused, canonical/hreflang/sitemap/JSON-LD, cache headers, images with license provenance and ALT, no user-controlled sort columns.
- The JS error message must be localized; the endpoint currently returns escaped server-generated HTML. Do not accept arbitrary HTML from external content or clients.
- For large datasets prefer keyset pagination, with deterministic tie-breaks and cursor. Current offset approach is bounded but can grow slow for deep pages; benchmark in MySQL.
