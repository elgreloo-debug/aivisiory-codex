# v367 — Local SEO/GEO factor evidence

Implemented actual wiring of normalized internal link observations into canonical B16, question-form headings into B19, and duplicate/empty heading evidence into G14. Added a conditional recommendation for repeated G14 headings. Observations are limited to the supplied HTML and do not establish Google indexing, external page availability, semantic FAQ completeness, AI citations, or rankings. Missing input is NOT_MEASURED.

Tests: `php tests/test_factor_local_signals_v367.php`, `php tests/test_factor_recommendations_v319.php`, `php tests/test_factor_merge_v314.php`, PHP CLI lint. Real MySQL, browser and external API tests were not run.

Unfinished: verified fixed-price registry, live financial chain integration testing, 35 service end-to-end coverage, 349 factor measurement coverage, ACL/browser validation.
