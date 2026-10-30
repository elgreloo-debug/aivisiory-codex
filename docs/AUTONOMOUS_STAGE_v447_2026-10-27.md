# AIVisiory v447 — autonomous input contract hardening

## Confirmed defect and fix
`SiteInternalLinkGraph::analyze()` previously silently accepted malformed `is_root` flags (non-boolean) and associative `links` arrays. Both now fail closed with `InvalidArgumentException`. This prevents silently incorrect root/depth evidence and inconsistent graph input shapes.

## Verified
10/10 selected PHP test suites PASS, including 15 new assertions in `tests/test_graph_input_contract_v447.php`; existing SEO, finance, security and wallet suites remained PASS. The mandatory source-prompt integrity check in v442 work handoff gate PASS.

## Not verified
No actual HTTP session, browser rendering, MySQL transactions, production ACL isolation, external providers or payments were tested. No end-to-end certification of 349 factors or 35 services is claimed. Preserve V8.13; visual comparison is outstanding.

## Work handoff
Follow `docs/WORK_HANDOFF_v442_2026-10-27.md`, run the v447 test first, then provision isolated MySQL and HTTP/browser test environment. Do not activate live APIs or payments without approval.
