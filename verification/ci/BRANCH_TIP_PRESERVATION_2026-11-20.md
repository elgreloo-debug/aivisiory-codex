# Branch preservation inventory — 2026-11-20

Canonical/default: `AIVisiory.com_work_last`. The SHA references below are **identifiers only**, not a durable Git bundle or guaranteed retention after ref deletion. DO NOT delete divergent refs before independent backup, semantic review, current CI and PR cleanup.

| Source branch | Recorded tip SHA | Source-only commits at audit |
|---|---|---:|
| `main` | `4c2d1fc785221092376f21e6ac74c6025740e2ad` | 60 |
| `codex/aivisiory-r8-2026-11-04` | `b0ed6be886cc37b899854dde2ff7e5d84176d5e8` | 213 |
| `audit/restore-historical-modules-20261119` | `966abcc7d068fc79e664150252e250c312855590` | 5 |
| `audit/restore-historical-modules-batch2-20261119` | `616ec39476ee3f74b99e4d3b845ebe9086b78ab4` | 20 |
| `ci/port-autonomous-tests-20261119` | `e815139e88963ae63e55f633a1cf1bf9f4e5f95c` | 22 |
| `ci/port-main-inventory-20261119` | `bd13c9ff81630de84e8a7e4b0ebfc883cc926414` | 3 |
| `ci/repository-inventory-audit-20261119` | `3464c9cf3e2fa12fe66ec998fd096760511878f9` | 63 |
| `ci/verify-autonomous-contracts-20261119` | `b1efd06419bee31cc831299d28c5fe11b16615f7` | 61 |
| `ci/work-last-acceptance-20261119` | `2f430538943b15b35dabc0a1b2fee544424371d0` | 1 |
| `fix/restore-immutable-baseline-20261119` | `53baf46831c2af9bd5a339ede3f5717415bdba27` | 1 |
| `fix/work-last-csv-and-evidence-20261119` | `a1d9af66b8bfd46592d2ba0ca2ad58bf76b552f5` | 4 |

## Pending gates
- Compare code semantics and tests, not only paths/commit counts. In particular inspect historical r8's 241 tests and 44 scripts and its 5798 verification files.
- Preserve historical tree with an independently accessible Git bundle or archive before deleting refs.
- Re-run all CI on current canonical HEAD; earlier PASS does not certify later commits.
- Resolve open PR #6, #7, #10, #11; update any workflows and scheduled automation refs.
- Do not claim 35/35 services, 349/349 factors, live API or production readiness based on offline tests.

No source branch was deleted or merged by this inventory.
