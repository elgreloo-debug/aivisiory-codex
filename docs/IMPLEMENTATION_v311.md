# AIVisiory v311 — transport and URL evidence

Added 4 factor evidence mappings: A10 HTTP/HTTPS input URL scheme, A11 mixed-content candidates in supplied HTML, A12 URL path structure, A13 URL query parameters. This is static evidence only, not TLS, network, rendered DOM, Google indexing or search rankings.

Updated HtmlSignals with transport_hints, linked through existing PageReportPipeline -> FactorEvidence; no external API access or database required for the new pure evidence test. Canonical registry IDs validated against v307 backlog. Total mapped factors: 18 / 349; certified 0.

Regression tests v308-v310 used brittle exact factor counts and were updated to minimum counts to allow additive factor evidence without weakening checks for their original factor statuses. Tests v308-v311 pass. DOM-dependent HTML parser execution unavailable in this runtime because PHP DOM extension is not installed. Browser, MySQL and external integrations remain untested.
