# v393 — Project-scoped text snapshot reads

Implemented `ProjectTextSnapshotRepository` for membership-scoped reads of up to 26 page text snapshots (one target, 1–25 comparisons). Both tenant and project membership must be active, URL records must belong to the requested tenant/project, and missing or inaccessible records fail closed. `attachToReport` delegates to the existing B20 report integration. Added `sql/039_page_text_snapshots.sql` for the storage schema.

**Verification:** PHP lint and the repository contract test and B20 integration test passed. MySQL PDO integration, migration execution, trusted snapshot ingestion, Content Gap/Cannibalization/Internal Linking repository integration, and browser tests remain outstanding. The repository is not exposed as an authenticated HTTP route and does not claim to authenticate a caller on its own. External APIs were not used.
