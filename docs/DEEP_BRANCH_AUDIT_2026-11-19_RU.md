# AIVisiory.com — branch-wide audit, 2026-11-19

## Canonical development line
`AIVisiory.com_work_last` created from `work/offline-audit-20261119`. All future development PRs target this branch. The prior `main` autonomous PASS is **not** a full PASS of this line.

## Branch comparison (against main at 4c2d1fc)
- work/offline-audit-20261119: 180 ahead / 60 behind; selected baseline.
- codex/aivisiory-r8-2026-11-04: 213 ahead / 70 behind; diverged, not blindly merged.
- codex/groq-audit-scoped-20261111: 136 ahead / 60 behind; 44 commits behind work branch.
- four groq topic branches are ancestors of main.
- CI branches are auxiliary; not canonical.
- Work branch contains updated AGENTS.md, CODEX_PROGRESS.md and offline/MySQL regression workflows.

## Real GitHub Actions results
Run: https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/44534391139
- import-mysql-integration: PASS
- wallet-mysql-integration: PASS
- tenant-scope-mysql: PASS
- offline-regression: FAIL

Failure: `tests/pilot_full_gate_traceability_20261117.py` references `verification/local-completion-matrix-saved-metrics-2026-11-10/matrix.json`, missing from selected branch. `config/local_acceptance_overlay_20261116.json` requires SHA-256 `8639ed958b68401d77970a6b85a818d07b5229c0f81f4e98251ce707409233ff`. The file must be recovered with matching bytes or the full gate remains blocked. Do not synthesize evidence, bypass assertion, or claim CI PASS.

Earlier in same offline-regression run, fixture tests reported 80 checks and service contract tests 247 assertions; 4 service fixture processors, 31 contract-only services; E2E verified 0.

## Readiness
- Full services certified: 0/35
- Full factors certified: 0/349
- Authorized local task registry: 8/31 complete
- Production: NO-GO
- No live API, payment, production deploy or real OAuth certification.

## Unresolved
1. Recover immutable pilot matrix by expected hash; rerun full CI and fix subsequent failures.
2. Audit the 213 unique codex/r8 commits and 60 main-only commits for compatible fixes before cherry-pick, avoiding regressions.
3. Complete EN/RU/UA UI, admin, PDF-UA and browser acceptance.
4. Complete service/factor E2E, finance recovery, access controls, deployment and API prerequisites with real evidence.
5. Repository branch comparison does not establish sync with uncommitted local files or private archives.

No automatic promotion of readiness gates is authorized by these scoped PASS results.


## Дополнение — регрессия и исправления 19 ноября, 13:50 UTC
- PR #12 объединён в каноническую ветку, squash SHA `3010014cb366bdc31450783032599f816acb6cc9`.
- Полный прогон https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/44536608918: offline-regression PASS, import-mysql-integration PASS, wallet-mysql-integration PASS, tenant-scope-mysql PASS.
- Отдельный immutable-evidence-gate FAIL (ожидаемая безопасная блокировка): отсутствует `verification/local-completion-matrix-saved-metrics-2026-11-10/matrix.json` с SHA-256 `8639ed958b68401d77970a6b85a818d07b5229c0f81f4e98251ce707409233ff`.
- Исправлен GA4 CSV-контракт отсутствующей валюты. Диагностика missing/mismatched baseline теперь явная. Проверка доказательств сохранена и выделена в отдельный обязательный CI job; весь CI пока НЕ PASS.
- Не удалять ветки, содержащие неперенесённые изменения: `main` и `codex/aivisiory-r8-2026-11-04`. Сохранить все ветки до завершения безопасной консолидации.
- Никакие live API, production, платежи не включались. Full acceptance 0/35 и 0/349, NO-GO.


## Дополнение — 19 ноября, 14:07 UTC
- PR #13 (перенос из `main` двух независимых инструментов инвентаризации) успешно объединён: `b669e7e7c57690127f8977df926ba9f3eddf4785`.
- Проверен PR CI https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/44539881367: offline-regression PASS, import-mysql-integration PASS, wallet-mysql-integration PASS, tenant-scope-mysql PASS, immutable-evidence-gate FAIL из-за отсутствующего оригинального `matrix.json`.
- Новая проверка `scripts/verify_inventory_contracts.py` включена в offline-regression и прошла. Подсчёт записей не равен полной сертификации сервисов/факторов.
- Сверены SHA PHP `Analytics.php`, `Input.php`, `BatchImport.php`, `NativeImport.php`: файлы в `main` и канонической ветке различаются, автоматическое перезаписывание запрещено до диффа и регрессии.
- Удаление остальных веток и production release по-прежнему запрещены до полного учёта уникальных изменений, восстановления доказательств и E2E-приёмки.


## Итог проверки 19 ноября, 14:46 UTC — восстановление оригинала
- Оригинальный `verification/local-completion-matrix-saved-metrics-2026-11-10/matrix.json` восстановлен из исторического Git blob `65e2bca02a0764219913ce902ca41d1961f0b600` ветки `codex/aivisiory-r8-2026-11-04`, без изменения содержания или контрольной суммы.
- PR #14 https://github.com/elgreloo-debug/aivisiory-codex/pull/14 объединён в `AIVisiory.com_work_last` (squash `cdc365af86b033df821101cb81e02c3994a47a75`).
- Проверочный CI https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/44546501969: **все 5 заданий PASS** — offline-regression, import-mysql-integration, wallet-mysql-integration, tenant-scope-mysql, immutable-evidence-gate.
- Этот PASS означает прохождение данного набора проверок, **не** полную E2E-сертификацию 35 сервисов/349 факторов, браузерного UX, live API или production.
- Уникальные изменения всё ещё есть в `main`, `codex/aivisiory-r8-2026-11-04`, а также других divergent ветках; без построчного анализа не удалять. В доступном GitHub-коннекторе отсутствуют операции смены default branch и удаления веток. Не утверждать, что они выполнены.
