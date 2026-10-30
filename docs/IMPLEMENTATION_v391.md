# v391 — offline SEO/GEO algorithm development and regression

## Implemented
- New `LocalDuplicateContentEvaluator`: bounded cross-page, caller-supplied visible-text comparison, five-token shingle Jaccard similarity, exact normalized match, per-page evidence and review candidates.
- New `OfflineServiceGateway::evaluateDuplicateContent()` provides an explicit, non-billable local entrypoint within the content-gap domain. No network, DOM, MySQL or external API required.
- B20 evidence is only emitted for explicit cross-page text comparisons; short texts remain NOT_MEASURED. Similarity does not prove plagiarism, search penalties or Google-selected canonical.
- Rejects duplicate/target URLs, credentials in URLs, oversized text, invalid UTF-8 and oversized page batches.

## Verification
- New v391 functional tests, gateway and content-gap regression, user-isolation SQL static contract, and selected financial regressions passed.
- PHP lint passed on 624 files; see verification/v391/php_lint.txt.
- No real DOM, MySQL, HTTP, browser, API or payment testing. This change does not establish complete 35-service or 349-factor readiness.

## Remaining priorities
- Integrate optional cross-page B20 evidence into the authenticated report workflow with project ownership checks; do not treat single-page HTML as duplicate-content evidence.
- Add further actual service algorithms and test fixtures; continue ACL and financial transition review.
- Perform real PHP DOM/mbstring, MySQL transaction/concurrency, browser and provider integration tests in a suitable environment.
