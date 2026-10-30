# v288 — HTML resource diagnostics

Base: v287. Added HTML-only resource_hints to Seo/HtmlSignals.php: external and inline JS, external and inline CSS, images lacking lazy loading, images with srcset, scripts lacking integrity, and target=_blank anchors lacking noopener. These are observations, not automatically SEO defects, speed measurements or security exploit confirmations. The SRI observation includes same-origin scripts, so it is not a vulnerability count. No API calls or payments.

Validation: PHP syntax checks PASS for implementation and test. `tests/html_resource_hints_v288.php` BLOCKED (exit 77) because PHP DOM extension is not installed here. Existing DOM-dependent tests remain unverified; this package must not be described as a fully tested release. All 35 services and 349 factors remain mandatory and are not certified as complete.
