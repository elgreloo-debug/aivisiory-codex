# Branch tree comparison — 2026-11-20

Target: `AIVisiory.com_work_last` at `38e8a510be4a5f1b7d7aef46f6e2b0880a123f90`.

Compared full, non-truncated GitHub Git Trees by file path and Git blob SHA. **All 11 divergent branches have zero paths missing in target under src/, public/, sql/.** This is not semantic equivalence or evidence that all historical tests are dispensable.

| Branch | Paths missing from target | Same-path blobs different | Different src/public/sql blobs |
|---|---:|---:|---:|
| main | 0 | 145 | 103 |
| codex/aivisiory-r8-2026-11-04 | 6142 | 48 | 19 |
| audit/restore-historical-modules-20261119 | 0 | 7 | 0 |
| audit/restore-historical-modules-batch2-20261119 | 0 | 9 | 2 |
| ci/port-autonomous-tests-20261119 | 0 | 6 | 0 |
| ci/port-main-inventory-20261119 | 0 | 11 | 4 |
| ci/repository-inventory-audit-20261119 | 0 | 145 | 103 |
| ci/verify-autonomous-contracts-20261119 | 0 | 145 | 103 |
| ci/work-last-acceptance-20261119 | 0 | 11 | 4 |
| fix/restore-immutable-baseline-20261119 | 0 | 11 | 4 |
| fix/work-last-csv-and-evidence-20261119 | 0 | 11 | 4 |

Historical r8 missing paths: 5798 verification, 241 tests, 44 scripts, 53 docs, 5 config, 1 DOWNLOAD_RU.md. Historical r8 has 19 different blobs in src/public/sql and no missing paths there.

**Decision: NO-GO for deleting all divergent branches.** Remaining requirements: review differing implementation semantics, preserve historical evidence/tests/scripts independently, rerun final canonical CI, resolve open PRs, and verify automation references. A file path or Git blob inventory cannot prove functional equivalence.

This document records findings; it does not merge code, execute tests, create a Git bundle, or delete refs.
