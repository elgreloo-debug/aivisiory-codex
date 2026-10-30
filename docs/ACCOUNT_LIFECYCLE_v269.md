# Account lifecycle v269 — implementation and operating contract

The customer account is distinct from the internal platform admin. No subscription, complimentary credit, external provider call or automatic analysis is introduced.

## Routes and flow

Registry: `config/app_clean_routes_v119.json`. Canonical clean routes: `/aivisiory/register`, `/login`, `/forgot-password`, `/resend-verification`, `/verify-email`, `/reset-password`. The public `/aivisiory/{en,ru,ua}/register` aliases enter the same registration logic. EN/RU/UA are supported; Ukrainian uses `uk` internally. Forms have no JavaScript dependency.

Registration atomically creates tenant, user, owner membership, zero-funded USD wallet, SHA-256 token digest and encrypted mail-outbox item. Duplicate email does not replace the account password or create a workspace. New password accounts cannot log in before email confirmation. Existing accounts keep their current verification policy after migration 024.

Verification lasts 24 hours; password reset lasts one hour. Links require an explicit CSRF-protected POST. GET never consumes tokens, to accommodate mail scanners. A token is purpose-bound and single-use. Resend invalidates earlier verification links. Reset requests invalidate earlier reset links. A weak or mismatched replacement password does not consume a valid token. Issuance and consumption lock the user before token rows to maintain a consistent lock order.

Recovery does not disclose whether an account exists in its response. It does not send reset links to pending/unverified signups; those can request verification again. Limits are five requests per action/IP in a 15-minute bucket, twenty confirmation/reset attempts per IP/bucket, and at most five queued emails per user/purpose during the last 15 minutes. User limits also apply across different IPs. They are not a distributed abuse-prevention certification.

Passwords require at least twelve Unicode code points and at most 1024 UTF-8 bytes. New hashes use Argon2id when supported. Bcrypt fallback refuses values beyond 72 bytes to prevent silent truncation. Existing hashes remain compatible with password_verify.

Login accepts email/password, with optional explicit account ID. Without ID it chooses the earliest active tenant membership. After password reset, credentials_version increments. Customer request guards compare the session version against the current database version and active tenant membership. Pre-v269 sessions without a version must sign in again. Linking/unlinking Google and account-security views use the same guard; Google login propagates the current version. Actual Google OAuth is not tested in this stage.

## Configuration and mail

Apply `sql/024_account_lifecycle.sql` through the existing migrator. Configure variables in `config/account.example.env` in the actual PHP process environment. The example is documentation, not a dotenv loader. Generate independent 32-byte secrets locally with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`; do not send them in chat. Retain the mail-encryption key securely: queued messages cannot be decoded if it is lost or changed without a migration.

Public URL is explicitly configured, never taken from the Host header. The current application mount is `/aivisiory`. HTTPS is required outside explicit development/test mode. HTTP is allowed only for localhost loopback in those modes. Registration/recovery fail closed with 503 if mail encryption or the trusted base URL is not configured; they do not create a partial account.

Mail payloads (including raw links) are AES-256-GCM encrypted in `account_mail_outbox`. Tokens in `account_tokens` are stored only as SHA-256 digests. The mail key stays outside the database and source. Token GET pages disable caching and referrer forwarding. Deployment logs must avoid retaining raw token query strings.

**Production SMTP delivery is not implemented or enabled by this package.** A queued item is not a delivered email. No external mail/API connection or credentials are requested. This is an open deployment requirement, not a completed delivery integration.

For local tests only: create a private directory outside the entire project; enable `AIVISIORY_ENV=test` or `development` and `AIVISIORY_ALLOW_LOCAL_MAIL=YES`; then run `php scripts/mail_outbox.php --export-local /absolute/private/directory`. Files are 0600 and the directory is 0700. Output reports `smtp_sent: 0`. The tool refuses project/public directories. Exported messages contain real local reset/verification links and must stay private and be removed after testing. Do not include them in a project archive. Local export does not mark a message as sent over SMTP.

## Validation

`python3 scripts/audit_v269.py` runs standalone PHP tests with assertions and lint. `bash scripts/run_audit_v269.sh` requires the exact disposable `aivisiory_integration_test` DSN and opt-in used by v268. The new HTTP test configures a temporary local mail key/URL itself, uses the actual web routes, reads private exports and tests reset replay/concurrency. It does not call providers or SMTP.

Queue tests need a separate `aivisiory_test_*` schema. The upgrade test needs a separate EMPTY `aivisiory_test_upgrade` schema via `AIV_TEST_UPGRADE_DSN`, plus `AIV_TEST_ALLOW_DESTRUCTIVE=YES`. It installs migrations 001–023, creates an account and funded wallet, then applies 024 twice and verifies data/login compatibility. That fixture schema must be recreated empty for another upgrade-test run. These tests are never appropriate for user or production databases.

Remaining verification: real email delivery and bounce handling, production TLS/Apache, browser/mobile/accessibility flows, large-scale limits, schema migration interruption recovery, token/outbox retention and mail key rotation. Existing local tests do not certify all 35 services or payments.
