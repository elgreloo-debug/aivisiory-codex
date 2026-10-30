# v395 — trusted page text and canonical cross-page factors

- `TrustedVisibleText::extract` extracts content-tree text from fetched HTML, excluding scripts/styles/nav/footer/forms and hidden containers. Uses DOM with no network fetching. DOM is missing in this execution environment, so runtime extraction has **not** been verified here.
- `public/page_check.php` attempts a secondary, scoped snapshot write after the authenticated page check has been saved. The repository rechecks URL ownership and active tenant/project memberships in SQL. A snapshot write failure does not invalidate the saved primary page check; response exposes `snapshot_saved`. Real MySQL integration remains untested.
- `CrossPageFactorIntegration::attach` maps explicit local keyword overlap to canonical **B26 Keyword Cannibalization** and explicit competitor keyword gap to **B27 Content Gap**. Input evidence is caller supplied, not verified rankings; integration must be invoked by a trusted caller after selecting/authorizing the project.
- `FactorEvidence` now maps HTML-only normalized internal link observations to **E01 Internal linking**, without asserting that targets are reachable. Recommendation and action plan for E01 are evidence triggered.
- Full SEO/GEO factor coverage, complete 35 service execution, database/browser tests and external API tests are **not** established.
