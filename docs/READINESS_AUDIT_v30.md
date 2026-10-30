# AIVisiory.com v30 — audited readiness (2026-10-20)

## Verified source inventory
- v29 original route registry: **9 routes**, inadequate. v30 target registry: **46 routes**, many explicitly PLANNED, not implemented.
- Service registry: **35 groups**, all require detailed contracts, implementation, billing and tests. A landing for each is a proposed target, not an existing page.
- Blog: SQL table exists; **0 verified published posts**; v30 contains **18 editorial drafts** across 6 topics and 3 locales, **0 actual images**. Drafts are not seeded to MySQL.
- Public URL prefix changed to `/ua/` in route resolver. Internal language remains `uk` by design. Public link generation, hreflang, redirect, SEO and DB preferences still need end-to-end tests.
- Pagination: one proposed PDO pager and client fetch helper; **not wired to routes**. Other tables unimplemented.
- PHP modules present but XAMPP/MySQL/Apache integration unverified.

## Critical blockers
1. Existing public V8.13 design must be sourced, visually compared and implemented, without editing baseline.
2. Complete page inventory with explicit data/actions/roles and all 35 service-to-landing-to-report contracts.
3. Complete normalized MySQL schema, migrations, seeds and reproducible integration tests.
4. SSRF-safe HTTP client with IP pinning, redirect revalidation, egress firewall and response limits.
5. Security: strong login throttling, session revocation, OAuth state/PKCE, CSRF, XSS, tenant isolation, audit log, backup restore and webhook idempotency.
6. Wallet and PayPal reconciliation, immutable quotes, reservation/settlement and pricing/margin checks.
7. GSC/GA4/DataForSEO provider integration and honest missing/stale status.
8. Blog editorial and illustration completion, 18 verified localized publications and migration-based DB import.
9. Browser, mobile, localization, SEO, load and accessibility tests.

## Decisions
- No public CMS; public content/translations are version-controlled. Blog is DB-backed and seeded from reviewed version-controlled content.
- No full-site crawl, subscriptions, trial, affiliate or agency mode.
- No fake metrics, rankings, AI citations or guaranteed traffic.
- Keep all services in roadmap; label unimplemented functions honestly.
- Use server-side pagination in PHP/MySQL; async fetch requests new DB slices, not client-only pagination.
- Client value: action-specific content advice with intent, missing entities, suggested paragraph, evidence, priority, implementation and verification; GSC/GA4 before-after comparisons with no causal claims.

## Readiness assessment (engineering judgment, not measured product score)
Architecture specification: medium; executable PHP skeleton: early; public site: not integrated; admin: not integrated; customer dashboard: partial; service integrations: absent; security: incomplete; commercial launch: NOT READY. Enough information to continue building locally; not enough to assert full production readiness.
