# v369 — JSON-LD entity evidence

Added bounded `EntityEvidence` inspection of JSON-LD typed entities, name and identifier declarations, author/publisher field presence, and a list of declared types. Connected to `HtmlSignals`, canonical G09, and a conservative recommendation for unnamed entities. All observations are HTML-only and do not validate semantic correctness, Google entity recognition or AI visibility. JSON-LD missing means G09 NOT_MEASURED.

Test: `php -d zend.assertions=1 -d assert.exception=1 tests/test_entity_evidence_v369.php` PASS. PHP lint run across the project with zero syntax errors. Live MySQL, browser, and external API tests were not run. The 35 services and 349 factors are not complete.
