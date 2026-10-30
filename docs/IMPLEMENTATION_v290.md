# v290 — HTML content structure diagnostics

Extended `Seo/HtmlSignals.php` with ordered H1–H6 sequence, heading-level jumps, and anchor-text observations (empty, image-only, generic labels). Existing output keys retained; new `content_structure` field is additive. The checks describe static supplied HTML only and do not claim Google ranking, crawl completeness, or live page rendering.

Verification: PHP lint passed. Functional DOM and full regression tests deferred to Work as requested; **not certified**. No external API, PayPal or production database used. The remaining 35-service/349-factor acceptance requirements remain open.
