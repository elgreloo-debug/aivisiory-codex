# v374 — canonical content readability evidence

- Added B22 Content Readability as a bounded, descriptive measurement from supplied page text: sentences with at least four words and average sentence length. No readability grade or ranking claim.
- Removed the obsolete overwritten B16 factor assignment; normalized internal-link evidence remains the sole B16 assignment.
- Explicitly do not map repeated sentences from one page to B20 Duplicate Content, which requires cross-page comparison.
- Added a functional test for B22 mapping, missing-data status, B20/G15 unmeasured state and canonical registry report.
- No real DOM, MySQL, browser or external API integration testing in this environment.
