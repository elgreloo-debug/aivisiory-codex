# v377 — Conservative brand-consistency evidence

- Added bounded pure `BrandConsistencyEvidence` to compare a separately confirmed brand label against HTML title, Open Graph title, and Twitter title declarations.
- Wired extracted HTML metadata to the evidence producer. The pipeline deliberately passes no assumed brand, so G15 remains `NOT_MEASURED` until an authenticated/configured brand reference is supplied through a future validated interface.
- Connected G15 to factor evidence and an evidence-triggered recommendation only when a reference exists and at least one declared title does not include it.
- Tested explicit and missing reference, mismatch, matching declaration, factor mapping and recommendation suppression.
- Current runtime lacks PHP DOM and mbstring: real HTML parse end-to-end, UI/browser, MySQL and external API tests not performed. This does not complete 35 services or 349 factors.
