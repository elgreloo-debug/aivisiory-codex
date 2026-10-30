# v281 — Performance evidence completeness

Base: v280. No live APIs, PayPal or SMTP invoked.

- `src/ServiceWorkbench/Analyses.php`: field-sample Core Web Vitals assessments now include minimum and maximum observed sample values and explicit good/poor threshold boundaries alongside existing p75, sample count and band. This improves evidence traceability without implying representative CrUX measurements.
- `tests/pagespeed_evidence_v281.php`: checks nearest-rank p75, min/max, sample count, thresholds, band and rejection of string-valued samples.

Verification: PHP syntax PASS; new test PASS; v280 backlink test PASS; v279 AI entity boundaries test PASS. Full suite not certified in this environment (PHP DOM extension unavailable). No claim that 35 services or 349 factors are complete.
