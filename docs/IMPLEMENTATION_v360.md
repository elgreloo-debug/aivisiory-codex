# v360 — Content evidence integrated into page-local analysis

Added `src/Seo/ContentEvidence.php` and integrated bounded deterministic observations into `HtmlSignals::inspect` as `content_evidence`: repeated normalized sentences (4+ words), duplicate heading text, empty headings, question-form headings, and average sentence length. These do not claim rankings, Google eligibility or AI citation probability. No external API required.

Verified: PHP CLI lint on 574 PHP files (zero syntax errors), new functional test, and prior quote confirmation, structured data and atomic-start contract tests. One additional test filename requested during verification did not exist and was not counted as passed. DOM extension is absent in local PHP CLI, so full HTML DOM integration was not executed. MySQL, browser, payment and API integration tests remain pending. Quote confirmation is not yet wired to authenticated reserve flow. Full 35-service and 349-factor coverage incomplete. V8.13 untouched.
