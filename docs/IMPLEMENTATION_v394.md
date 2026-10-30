# v394 — Offline project text storage and keyword overlap

- Added `ProjectTextSnapshotRepository::storeAnalyzedText()` with SQL membership, project, URL ownership and matching analyzed URL checks. Only call from a trusted in-process HTML capture workflow after job authorization. The report array alone is not cryptographically authenticated, so this method MUST NOT be exposed directly to user input.
- Added `LocalCannibalizationEvaluator` as a bounded local keyword-target overlap comparison, reachable from `OfflineServiceGateway::evaluateCannibalization()`. The service registry does not contain a standalone cannibalization service; this is an auxiliary analysis under the existing `content_gaps` capability.
- Added negative-input and algorithm tests. No Google ranking or search intent data is inferred.

## Outstanding work
- Connect trusted capture worker to the repository; use existing HTML extraction rather than accepting arbitrary submitted text.
- Run migration 039, test MySQL INSERT/UPDATE permissions, zero-row behavior, concurrent writes, revoked memberships and URL uniqueness in an actual MySQL environment.
- Connect keyword overlap to canonical factor mapping only after verifying the correct factor ID and evidence contract.
- Expand content gap and internal link processors, check all 35 services and 349 factors; these remain incomplete.
- DOM/mbstring, PDO MySQL, browser, and live external API tests are not available in this environment.
