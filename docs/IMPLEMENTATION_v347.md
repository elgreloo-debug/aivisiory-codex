# v347 — Trusted offline job runner

## Delivered
- `OfflineJobRunner::evaluate` executes a verified local service only when a validated job is RUNNING; returns a safe failure marker on processor errors, with no fake success.
- `OfflineJobRunner::runStored` reads tenant-scoped job from MySQL, executes locally, atomically stores successful results and SUCCEEDED state via `OfflineJobResultStore`, or atomically marks FAILED via `MySqlOfflineJobRepository`.
- No external APIs, no wallet charging, no user-provided result payload.
- Deterministic success, failure, invalid-state and unsupported-service tests.

## Important remaining gaps
- `runStored` is a trusted server-side primitive, **not** an HTTP route or background queue. Never call it with untrusted client-supplied inputs. Input persistence, authenticated worker identity, claim/lease, scheduler, crash recovery and job retries remain to be implemented.
- RUNNING state must be established by trusted server orchestration, not the client.
- Real MySQL transactions, browser scenarios and wallet integration remain untested/unimplemented.
- All 35 services and 349 SEO/GEO factors are not complete; registry coverage does not equal verified measurement.
