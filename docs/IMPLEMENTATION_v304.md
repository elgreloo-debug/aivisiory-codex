# AIVisiory v304 — expanded observed HTML recommendations

## Changes
- Extended existing HtmlRecommendationBridge rather than introducing duplicate recommendation stores.
- Added rules for empty meta descriptions, empty H1 headings, heading-level jumps, internal nofollow links, and repeated raw internal hrefs.
- All rules require observed numeric or structural HTML_ONLY evidence. Heading jumps and repeated links are review cues, not proven ranking defects.
- Existing output contract and provenance remain unchanged.

## Locally verified
- PHP lint on changed module and test: PASS.
- tests/test_html_recommendation_bridge_v304.php: PASS.
- tests/test_html_recommendation_bridge_v295.php: PASS.

## Not verified
- Full regression, DOM-backed HTML capture, MySQL persistence, browser workflow, 35-service and 349-factor completeness, external integrations and payments. Reserve end-to-end testing for Work.
