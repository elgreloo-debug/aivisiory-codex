# AIVisiory — Codex handoff v512

This is the current source handoff. Read these first, in order:

1. `AGENTS.md` — working constraints and handoff rules.
2. `docs/CURRENT_CODEX_HANDOFF_v512_RU.md` — current audit, package policy, blockers, and next steps.
3. `docs/MANDATORY_PROMPT_COMPLIANCE.md` — status against the required customer specification.
4. `docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt` and `docs/FINAL_MASTER_PROMPT_2026-10-28_SOURCE.txt` — immutable source specifications.
5. `docs/FULL_DEEP_AUDIT_v512_RU.md` and `docs/REMAINING_TO_LAUNCH_v512_RU.md` — current findings and ordered release work.

## Current status

The package preserves the PHP 8.x, MySQL/PDO, Apache, Bootstrap 5.3, vanilla JavaScript architecture; the public site, customer cabinet, administration, EN/RU/UA localization, and approved V8.13 design source. The source has not passed a current runtime acceptance: this handoff records 0/35 services and 0/349 factors accepted end to end. It is **not ready for client production**.

Static inventory found 349 configured factor rows, 35 services, and migrations 001–032 and 039–045. The 033–038 gap is intentional/undocumented in the supplied source history and must not be filled with fabricated migrations. Both required prompt files and the V8.13 prototype match their recorded hashes. See the current audit for limits of these checks.

## Stack and safety requirements

- PHP 8.x, MySQL 8 with PDO, Apache, Bootstrap 5.3 and vanilla JavaScript.
- No Laravel, Symfony, WordPress, Composer, Node, React, Vue, Angular, Tailwind or jQuery in the product.
- One shared client interface for all customers; do not split Business/Professional/Agency modes.
- Do not enable real external providers, OAuth, GSC/GA4, PayPal or paid dispatch without separate authorization and verified cost/price settings.
- Preserve the $10 minimum top-up and 70% target margin. Do not enable charges when pricing/cost basis is unverified.
- Historical `verification/v*/` evidence is version-specific and is not proof that the current source works.
