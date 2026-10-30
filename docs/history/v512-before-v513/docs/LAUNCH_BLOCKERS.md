# Current Launch Blockers — v500 code update (tests deferred)

**NOT READY FOR CLIENTS / production.** Detailed test evidence is from v492 and predates all v493–v500 code changes. No tests were run for those changes. The current static gap review v499 predates the v500 report-view change; see `IMPLEMENTATION_v500_RU.md`.

## P0

1. Individual full-cycle acceptance is **0/35 services** and **0/349 SEO factors**.
2. A fresh MySQL 8 migration/apply/repeat/restore run is blocked by the sandbox UNIX socket restriction. Do not fabricate migration numbers 033–038.
3. Authenticated MySQL/Apache acceptance remains outstanding for security, billing, reports, exports, queues and admin actions.
4. Browser/mobile EN/RU/UA and accessibility acceptance plus comparison with the V8.13 prototype have not run.
5. Three public blog landing pages return environment-blocked 503 without MySQL-backed data.

## P1

- Verify production operations: Apache/PHP configuration, TLS, secrets, observability, backups/recovery, workers/cron, timeout/retry and resource limits.
- Complete financial acceptance for quotes, reservation, settlement, release/refund, idempotency, concurrency, reconciliation and cost accounting.
- Decide whether /api/tables/{dataset} needs datasets beyond the currently allowed projects. The /admin/paypal status page is read-only; live payment integration remains disabled and requires separate approval. Groq/Anthropic live probes are now blocked in the provider UI and POST handler; Google OAuth/API and Groq transport are also blocked centrally until approved. These changes remain untested; customer Google connection and metrics controls are paused in the interface.
- External APIs and live payments remain disabled until separately authorized.

See the ordered remaining work. The prior v470 snapshot is preserved in LAUNCH_BLOCKERS_v470.md.
