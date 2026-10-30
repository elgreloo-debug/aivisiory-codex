# API Integration Plan

## Current policy

No live external calls occurred. Mocks/contracts only. The latest direct instruction still requires separate approval before paid APIs, real Google OAuth/GSC/GA4, PayPal or production deployment. Preserve all integration code and configuration; do not replace with demo output.

| Provider | Existing code/config evidence | Current acceptance | Next safe work |
|---|---|---|---|
| Groq | `src/AI/Groq*`, provider vault/diagnostics | BLOCKED; no live calls | Contract/schema/cost tests; later live test only after separate approval. |
| Claude/Anthropic | Provider registry/profiles/contracts | PARTIAL; no live acceptance | Complete typed mock/contract/error/retry tests. |
| DataForSEO | Service/provider config references | PARTIAL; dedicated full adapter not confirmed | Map requests to services, cost/timeout limits and fixture contracts. |
| Google OAuth/GSC/GA4 | Google OAuth/connections/metrics classes and routes | IMPLEMENTED_UNVERIFIED; no current OAuth test | Validate state/PKCE/scopes/token storage with mocks, then live only after separate approval. |
| PayPal | Local top-up contract only | Live adapter MISSING | Design order/capture/refund/webhook idempotency; sandbox requires explicit approval. |

Prepare per-provider health, allowed domains, timeout, budgets, PII minimization, audit trail and mock fixtures. Do not call credentials found in config files.
