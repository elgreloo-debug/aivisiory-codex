# Проверка перед удалением остальных веток — 2026-11-20

Целевая и default-ветка: `AIVisiory.com_work_last`. Проверенный HEAD до этого отчёта: `c1d1f67c050fb5ef8d793518e4adc0265d58a0de`.

**РЕШЕНИЕ: НЕ УДАЛЯТЬ ветки с уникальными коммитами до переноса/отклонения изменений и резервирования их SHA.** Сравнения ниже выполнены GitHub compare по направлению target...source. Уникальные коммиты не доказывают необходимость переноса; отсутствующие файлы и конфликтующие изменения требуют независимой проверки.

| Ветка | Коммитов только в ней |
|---|---:|
| audit/restore-historical-modules-20261119 | 5 |
| audit/restore-historical-modules-batch2-20261119 | 20 |
| ci/port-autonomous-tests-20261119 | 22 |
| ci/port-main-inventory-20261119 | 3 |
| ci/repository-inventory-audit-20261119 | 63 |
| ci/verify-autonomous-contracts-20261119 | 61 |
| ci/work-last-acceptance-20261119 | 1 |
| codex/aivisiory-r8-2026-11-04 | 213 |
| fix/restore-immutable-baseline-20261119 | 1 |
| fix/work-last-csv-and-evidence-20261119 | 4 |
| main | 60 |

Семь веток без уникальных коммитов относительно target: `codex/groq-actions-smoke-20261110`, `codex/groq-audit-scoped-20261111`, `codex/groq-forbidden-diagnostics-20261110`, `codex/groq-oss-model-20261110`, `codex/groq-quality-case-diagnostics-20261110`, `codex/groq-quality-suite-20261110`, `work/offline-audit-20261119`.

Особо проверить:
- Две ветки `audit/restore-historical-modules*`: отсутствующие в target PHP-модули резервного копирования, миграций, retention, retry и соответствующие тесты. Не переносить устаревшие версии поверх новых без проверки.
- `main` и `ci/*`: модификации Analytics, BatchImport, CsvDataset, Input, NativeImport, тесты v522/v523 и workflow; сравнить поведение и CI.
- `codex/aivisiory-r8-2026-11-04`: крупное историческое расхождение, 213 уникальных коммитов; отдельно проверить сохранность артефактов и функций.
- `fix/*`: CSV, traceability и baseline evidence; сравнить фактическое содержимое.
- Открытые PR: #11 (ci/work-last-acceptance -> target), #10 (ci/repository-inventory-audit -> main), #7 (work/offline-audit -> codex/groq-audit-scoped), #6 (codex/groq-audit-scoped -> main). Перед удалением решить их судьбу.

Условия безопасной консолидации:
1. Сохранить список SHA всех исходных refs и резервную копию/архив, доступный после удаления refs.
2. Сверить отсутствующие модули, зависимости и тесты; перенести только необходимые изменения в target.
3. Прогнать PHP/MySQL/CI/безопасность/регрессию на итоговом target.
4. Закрыть или разрешить PR, не теряя нужных изменений.
5. Повторить сравнения всех refs; только после этого удалять лишние ветки.
6. Проверить default branch и все automation/workflow refs.

**Ограничение:** доступный GitHub connector позволяет читать, создавать и обновлять refs, но не предоставляет удаления веток. Ветки в рамках этого аудита НЕ удалялись.
