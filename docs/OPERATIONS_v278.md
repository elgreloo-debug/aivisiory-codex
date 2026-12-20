# Installation and operational checks

This is an unfinished development build. Preflight is an environment check, never product production certification. Keep the mandatory349-factor scope and all35 services. Do not enable paid dispatch or claim live integrations from local tests.

## Web and environment

Serve only `public/` as the web document root with the application's `/aivisiory` base path. Do not expose `src/`, `config/`, SQL, tests, audit results, backups, logs or environment files. Configure environment variables through the server; account.example.env is documentation, not a loader. Disable display_errors for web requests; keep private, rotated logs. Enable HTTPS and verify secure sessions on the actual web SAPI. CLI ini checks cannot certify Apache/PHP-FPM configuration.

Set AIVISIORY_DSN, AIVISIORY_DB_USER, AIVISIORY_DB_PASSWORD, AIVISIORY_ENV=production, AIVISIORY_PUBLIC_URL=https://YOUR_HOST/aivisiory, and independent random secrets: AIVISIORY_RATE_SECRET (at least32 characters), AIVISIORY_MAIL_ENCRYPTION_KEY (64hex), AIVISIORY_PLATFORM_ENCRYPTION_KEY (64hex). Never reuse production secrets in tests, logs or archives. Preserve existing encryption keys when upgrading; changing them without migration makes existing data unreadable. Do not rotate by blindly generating replacements.

Use the actual compatible MySQL server administered through phpMyAdmin. The Compose file is a test example, not an Oracle-only restriction. Use a migration account for DDL and a dedicated minimally privileged runtime account. Verify actual SQL mode/timezone/version and all migrations on staging. phpMyAdmin is an administration tool, not the database version.

Run `php scripts/migrate.php --status`, review the plan, and apply migrations after a verified backup on staging. MySQL DDL auto-commits: inspect partial migration failure before retrying. `php scripts/deployment_preflight_v278.php --database` performs read-only connection/configuration checks and prints no secret values. A passing preflight is insufficient to launch.

## Monitor worker

The client monitor panel creates rules, lists the caller's rules and project alerts, and pauses/resumes a rule. Project and rule ownership are checked on the server. Run `php scripts/service_monitor_worker_v276.php` periodically from an operator-managed scheduler using the same environment. Each invocation processes at most one due rule. Size scheduler frequency and batch capacity for actual monitored projects; do not assume one tick processes all rules. Configure a private log/heartbeat and an alert when invocations fail or backlog grows. Repeated unchanged source reports do not emit new alerts. Resuming retains the last source ID.

The worker reads locally saved reports; no remote refresh or mail delivery is implemented. LOCAL_ONLY_NOT_DELIVERED means exactly that. The account mail exporter is development-only and does not replace SMTP. Keep AIVISIORY_ALLOW_LOCAL_MAIL disabled in production.

## Backups, restore and rollback

Before deployment use the target vendor's supported database dump tool with a private defaults/credential file outside the webroot, transactional consistency and preserved charset. Back up database, application version, private configuration and encryption keys through controlled storage. Do not put credentials on a command line or in a distributable archive. Retention and encrypted backup access must be configured for real customer data.

Perform an actual restore into an isolated database. Verify migration names, row counts, constraints and representative private records/wallet ledger consistency without exposing data in logs. Run login/ACL/read/history and wallet reconciliation checks against the restored application. Record backup/restore times and the exact code/schema version. A written procedure or successful export alone is not a successful recovery drill. No production backup/restore has been certified in this development environment.

Rollback code only when schema compatibility is confirmed; otherwise restore the verified pre-deployment database with its matching application/configuration and encryption keys. Never undo wallet operations by manually editing balances; use evidence-backed reconciliation.

## Final acceptance still required

Complete the task register, full source/algorithm/recommendation/recheck coverage, paid orchestration and payment handling before connecting deferred providers. Then run actual target MySQL, desktop/mobile browsers, provider sandbox and controlled live tests, cost/margin checks, penetration/config review, recovery drill and operational/support sign-off. Keep V8.13, EN/RU/UA and the single-URL/list/file workflow without a full-site crawl UI.

Both CLI preflights require PHP 8.1 or newer with PDO, PDO MySQL, DOM, mbstring, cURL, OpenSSL, JSON and zlib. Run `php tests/production_preflight.php` to exercise the configuration checks with disposable values. In production keep `AIVISIORY_DISPOSABLE_DB`, `AIVISIORY_GROQ_TEST_MODE`, `AIVISIORY_LARGE_DATASET_ENABLED` and `AIVISIORY_ALLOW_LOCAL_MAIL` unset. With `--database`, inspect any missing or mismatched migration hashes against the trusted release and the migration history. This command never writes a baseline. Check live DDL, web PHP settings and HTTPS separately.

For the 60-second pilot profile, run `php scripts/deployment_preflight_v278.php --database --pilot` in the target environment. This also checks that pilot import limits and the HTTP deadline are enabled with a configured deadline of 2–60 seconds (default 30). Verify web worker memory, effective request limits and actual termination separately.
