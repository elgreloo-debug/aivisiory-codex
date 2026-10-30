# v365 — local international SEO declaration diagnostics

Added `InternationalSeoEvidence` to HTML analysis: validates canonical declarations, URL schemes, duplicate hreflang language tags, x-default, basic language-tag syntax and invalid URLs. Integrated into `HtmlSignals` and canonical factor evidence A07/A22. Does not fetch target pages or verify reciprocal hreflang, search-engine indexing or Google-selected canonical. Language-tag syntax is deliberately basic, not a complete BCP47 registry validator.

Test: `php tests/test_international_seo_evidence_v365.php`. MySQL, browser, external APIs and full 35-service/349-factor completion remain unverified.
