# v310 — factor evidence corrections and expansion

- Corrected B18 Content Formatting: no longer misclassifies `html_lang` as formatting evidence; counts structural HTML elements instead.
- Added A23 Pagination: inspects static `rel=prev/next` declarations without claiming live crawl/indexing.
- HTML signal extractor now emits `content_formatting` and `pagination_links`.
- FactorEvidence covers 14 canonical IDs, none certified as complete.
- Added regression tests and updated v309 fixture.
- External API, database, browser and payment integrations not tested.
