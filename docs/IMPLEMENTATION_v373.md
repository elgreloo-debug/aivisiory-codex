# v373 — canonical semantics and actionable FAQ

- Fixed incorrect mapping: G15 is **Brand Consistency**, not FAQ/answer structure. It is now NOT_MEASURED absent a dedicated cross-source brand consistency algorithm.
- B19 (FAQ Content) now consumes the bounded HTML question/nearby-answer evidence. Missing answer candidates create an evidence-based recommendation surfaced by PageReportPresenter.
- D06 (Company Information) observes declared Organization/Corporation/LocalBusiness JSON-LD types; it does not validate identity, trustworthiness, address or contact details.
- Updated the v372 action test for canonical B19. Added v373 test for B19/G15/D06 semantics, action trigger, 349 catalog rows and absent FAQ behavior.
- No claim of complete 349-factor coverage or 35-service execution. Real DOM runtime, MySQL, browser and external API testing remain pending.
