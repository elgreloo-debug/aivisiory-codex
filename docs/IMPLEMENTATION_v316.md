# AIVisiory v316 — canonical factor report integration

## Implemented
- Added `FactorReportAssembler::build()` to join the existing HTML factor observations to the canonical 349-factor registry.
- Wired `canonical_factor_report` into the real `PageReportPipeline::analyze()` result, which is used by the page check endpoint.
- HTTP evidence can be supplied explicitly to the assembler but is **not** inferred from HTML or from the numeric HTTP status. The existing fetcher does not yet provide a complete trusted HTTP capture.
- Missing measurements remain `NOT_MEASURED`; factor observations are not certified as complete implementations.
- Added isolated test for 349 rows, HTML evidence, optional HTTP capture, unknown timings and collision rejection.

## Not completed
- Not all 349 factor algorithms exist. The new integration does not increase the number of implemented measurements.
- Full DOM-based pipeline, MySQL storage, browser, provider, financial and end-to-end tests were not executed.
- Follow-up: connect trustworthy HTTP response capture without weakening SSRF protections, then implement further evidence modules and factor-specific recommendations.
