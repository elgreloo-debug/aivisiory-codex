# Current handoff — v515

Read README.md, docs/FULL_PROJECT_AUDIT.md, docs/DEFECT_REGISTER.md, docs/TEST_RESULTS.md, docs/LAUNCH_BLOCKERS.md and verification/v515/gates.json. Current evidence is local and bounded. NO-GO for client production; zero fully certified services/factors. Never infer factor functionality from an ID, file or registry row.

Preserve PHP 8.x, MySQL/PDO (not MariaDB), Apache, Bootstrap 5.3 and vanilla JavaScript; no Composer/Node/frameworks in the product. Keep one shared client interface, EN/RU/UA, all 35 services and 349 factors, USD pay-as-you-go, $10 minimum top-up and 70% target margin. Do not add Business/Professional/Agency modes. The latest user's explicit instruction supersedes historical mode descriptions in the immutable master prompt.

Immutable requirements: docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt and docs/FINAL_MASTER_PROMPT_2026-10-28_SOURCE.txt. Immutable approved design: docs/design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html. See docs/ORIGINAL_PROMPT_COMPLIANCE.md for hashes. Do not replace the prototype or fabricate migrations 033–038. Keep historical verification unchanged; the v513 regression wrapper preserves overwritten historical artifacts separately before restoring them.

Each cloud task is already isolated: use the existing checkout and extracted source; do not create a Git worktree unless requested. Setup/start/validation: bash scripts/cloud_dev_v513.sh install|up|test|browser-install|browser. .local contains disposable local secrets and must stay outside archives/Git. Never print credentials or env dumps. No production DB/data/deploy, real external providers, OAuth or payments without separate explicit authorization. Existing credentials are not approval. Do not activate prices without verified costs and owner approval.

Current local fixes and their tests are in docs/CHANGELOG.md. Source status, static checks, bounded executable acceptance and full end-to-end certification must remain distinct. Read remaining local implementation work and external prerequisites in docs/REMAINING_TO_LAUNCH.md before planning the next increment.

Latest audit/fixes and cleanup: docs/AUDIT_v514_RU.md, docs/CLEANUP_v514_RU.md. Preserve the test DB volume and current .local credentials. Remove test browser/runner containers after runs; do not rebuild images unnecessarily. Full E2E acceptance remains incomplete.

Current increment: docs/AUDIT_v515_RU.md and OPERATIONS_v515_RU.md, verification/v515. Workbench report-* jobs use reserved IDs and immutable input validation, never accept arbitrary HTTP enqueue envelopes. Fixed price registry stays empty. Refund is internal wallet credit, not PayPal refund. 38 bounded independent local factor tests do not certify full factors. Shared V8.13 chrome covers content-backed public pages; blog/customer/admin exact visual parity remains open.
