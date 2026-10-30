# v356 — Financial recovery
Added OfflineJobRecovery: idempotent transactional release of failed/rejected linked jobs, including operations already RUNNING; success reconciles through verified fixed-price settlement. RUNNING or uncertain job statuses never auto-release or retry. The code is not wired to an automatic scheduler, and MySQL concurrency is untested.
Tests: pure recovery decisions and static transaction contract. No production payment or external API tests.
