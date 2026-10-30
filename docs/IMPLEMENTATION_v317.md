# v317 — HTTP capture integration

## Delivered
- `SafePageFetcher::fetch` now collects a restricted set of response headers (`X-Robots-Tag`, `Location`, `Content-Type`) and cURL TTFB/total duration from the **same** pinned, no-redirect request.
- `PageReportPipeline::analyze` accepts optional trusted `httpCapture` and passes it to `FactorReportAssembler`, retaining backward compatibility with existing 3-argument calls.
- Manual `public/page_check.php` and background `scripts/seo_worker.php` pass the capture to the pipeline.
- Pure unit test verifies canonical 349-factor output and HTTP evidence integration.

## Not claimed
- No redirects are followed; redirect chain factors are not site-wide measurements.
- No live network, database, browser or external API test performed. Runtime PHP DOM and cURL support remain deployment prerequisites.
- 349 factor algorithms are not all implemented or certified. Full project readiness is NOT established.
