# Changelog — v500

- Added a localized evidence panel for `search_intent` in saved and dynamically rendered service reports, showing exact term matches/misses and coverage across title, description, H1 and body.
- Added the same evidence summary to service PDF exports; raw detail remains available in the expandable report data and CSV export.
- All user-provided terms are emitted via escaped HTML or DOM `textContent`. No tests, lint, HTTP, browser, database or external API calls were run.

# Changelog — v499

- Added a localized EN/RU/UA query input to the shared service workbench, shown only for `search_intent`; it supplies the query with user-provided HTML to the existing local processor.
- Imported JSON query values populate the visible field. The submission requires a query and HTML for this local analysis; no provider call or live crawl was added.
- No tests, lint, HTTP, browser, database or external API calls were run.

# Changelog — v498

- Added EN/RU/UA labels for the local search-intent query-term and title/description/H1/body coverage metrics.
- Bumped ServiceWorkbench execution version to v280.
- No tests, lint, HTTP, browser, database or external API calls were run.

# Changelog — v497

- Added an optional local `search_intent` path for explicitly supplied query+HTML. It reports case-insensitive exact-token overlap in title, meta description, H1 and visible body text, with coverage evidence and limitations; it does not classify intent, model semantics, SERPs or rankings.
- Routed missing body terms through the existing content-gap recommendation path. Bumped the service-workbench execution version to v279.
- No tests, lint, HTTP, browser, database or external API calls were run.

# Changelog — v496

- Paused the customer-facing Google account-linking and resource-sync screens in EN/RU/UA; kept local unlinking available. Disabled Google metrics controls in the SEO action workspace. No API calls or tests were run.

# Changelog — v495

- Added central `ExternalIntegrationPolicy` with no approved providers, blocking Google OAuth/API requests and direct Groq transport until separate user approval. Kept local fixtures and config-only checks. No tests or live calls were run.

# Changelog — v494

- Disabled live Groq/Anthropic probes in the provider admin page; removed the active UI form and made direct POST requests return a local disabled message. Kept local configuration diagnostics and provider credential management. No tests or external calls were run.

# Changelog — v493

- Added a protected, read-only PayPal integration status page in EN/RU/UA and registered `/admin/paypal` in the route map. No provider calls, credentials, or payments were added. Tests were deferred as requested; v492 evidence does not validate this change.

# Changelog — v492

- Audited 2,257 project files by inventory, SHA-256, type, currentness category and available integrity checks; no integrity failures.
- Refreshed unversioned launch/security/test/currentness documents and synchronized 35 service rows in SERVICE_CROSSWALK.csv with the current development matrix.
- Preserved replaced historical summaries as versioned snapshots.
- Rechecked 394 PHP test files, offline 26/26, all-PHP lint 734, Python AST 96, JSON syntax 620, public HTTP 75 PASS/0 FAIL/3 DB-blocked, migration parser 39 files with zero issues.
- MySQL server could not bind TCP because the sandbox prohibits UNIX socket creation; no migrations were executed. Services/factors remain 0/35 and 0/349 E2E-certified.

# Changelog — v491

- Corrected root README current handoff and removed obsolete/conflicting integration statements.
- Reran public route HTTP and migration static checks; 75 public routes pass, three DB-backed blog routes remain environment-blocked; 39 migrations parse without issues and gaps 033–038 remain untouched.
- Attempted isolated MySQL 8 apply environment. `mysqld` initialization works, but sandbox denies UNIX socket creation before TCP starts; no database was modified and no migrations were applied.
- Published a deep audit and prioritized remaining-to-launch plan; service/factor E2E certification remains 0/35 and 0/349.

# Changelog — v490

- Fixed localized price-draft unavailable and owner-access messages; fixed support not-found/access states.
- Preserved selected ticket on support locale changes and locale on operations/readiness return links.
- Added 94 admin locale/navigation source-contract assertions. No database or provider actions were invoked.

# Changelog — v489

- Added shared EN/RU/UA localization for platform admin sign-in, overview, support, provider settings, and price drafts.
- Preserved locale across admin links and form submissions; kept provider probes and price drafts as explicit, guarded actions.
- Added 80 localization/source-contract assertions; current PHP suite 394/394, offline gate 26/26, lint 732 clean. No live APIs, MySQL, Apache, or browser were invoked in this change.

# Changelog — v476

- Added offline DataForSEO adapter and service-level mock paths with request/response subject binding.
- Added PageSpeed, Google metrics and AI provider fixture adapters; added Anthropic alias support.
- Added synthetic fixtures for Google token/resource listing, DataForSEO Keyword Ideas/LLM Mentions and provider errors.
- No tests, lint, HTTP, DB, OAuth or live API calls; see docs/IMPLEMENTATION_v476_RU.md.

# Changelog — v475

- Added official API protocol guide, offline provider operation contracts and machine-readable mappings for all 35 services.
- Added synthetic mock fixtures for success, empty-data and provider error/payment shapes; these are explicitly DEMO only.
- Blocked blind automatic retries for paid LLM, DataForSEO and PayPal operations.
- No tests/lint/HTTP/browser/MySQL/API calls run; see docs/IMPLEMENTATION_v475_RU.md.

# Changelog — v458

- Removed Business/Professional/Agency selector, mode parameter, URL query behavior, and mode-specific interface text per the latest user instruction.
- Kept one localized EN/RU/UA dashboard and common navigation to the five existing workflow areas; the same client feature set is presented to all clients.
- Added `tests/dashboard_shared_ui_v458.php` covering removal of persona modes and shared navigation across locales.
- Corrected audit claims using the more complete v453 historical evidence: all 35 service local-input, save/read and recommendation tests passed; browser render/recheck remain blocked. The previous 17 positive test blockers recorded in v449 were resolved by v453.
- Corrected prototype status: approved V8.13 file exists; visual parity remains unverified because browser comparison did not run.
- Added full client-value/readiness assessment with criterion ratings and ordered remaining-work plan.
- No live integrations, payments, production deployment, or destructive migrations were used.
