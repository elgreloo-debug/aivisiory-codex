# v417 — Evidence provenance for local SEO comparisons

- Content Gap entries now expose user-supplied competitor URL provenance and explicitly mark SERP verification false.
- Cannibalization page pairs now expose their shared keyword evidence and explicitly mark SERP overlap verification false.
- Recommendations require independent intent/SERP review rather than presenting keyword overlap as proof.
- New regression test `tests/test_evidence_provenance_v417.php` passes, as do URL identity and 35/349 no-evidence tests.
- The 349-factor catalog is **not** a claim that 349 independent measurements are implemented.
- Browser, MySQL, DOM, mbstring and live API integrations remain unverified in this environment.
