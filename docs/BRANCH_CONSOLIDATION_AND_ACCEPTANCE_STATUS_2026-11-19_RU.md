# AIVisiory.com — консолидация веток и статус приёмки (2026-11-19)

## Проверенный канонический baseline
- Рабочая ветка: `AIVisiory.com_work_last`.
- PR #15 объединён, squash SHA `1f4f74b660eb319ecf5e4833c7e83f88bbc2d21b`.
- Последний проверенный SHA после переноса дополнительных материалов: `05739095be748f620b69d712cb99adc4066dbfa0`.
- Offline audit regression: GitHub Actions #44556003694, SUCCESS.
- Autonomous PHP contracts: GitHub Actions #44556003689, SUCCESS.
- Эти CI проверяют ограниченные offline/MySQL сценарии; они НЕ являются полной сертификацией всех сервисов/факторов или внешних API.

## Что перенесено
- 10 независимых unit-контрактов и исправления для Analytics, CSV, Input, NativeImport в PR #15.
- Workflow `.github/workflows/autonomous-contracts.yml` для канонической ветки.
- `scripts/audit_repository_inventory.py` и отдельные исторические документы `verification/ci/*`.
- Существующие код и тесты не удалялись ради прохождения CI.

## Анализ исторической ветки
Сопоставлены GitHub Git Trees `codex/aivisiory-r8-2026-11-04` и `AIVisiory.com_work_last` по путям файлов. В исторической ветке обнаружено 6165 файлов, отсутствующих по тем же путям в канонической, включая 12 PHP-файлов в src, 252 теста и 5798 файлов verification. Это инвентаризация путей, НЕ доказательство отсутствия функций в канонической ветке и НЕ основание для массового копирования.

12 отсутствующих по пути PHP-файлов:
- `src/DataLifecycle/RetentionInventory.php`
- `src/Http/BoundedRetry.php`
- `src/MigrationIntegrity.php`
- `src/Operations/BackupAlert.php`
- `src/Operations/OperationsConfig.php`
- `src/Operations/PrivateOperationsPath.php`
- `src/Operations/SnapshotDdl.php`
- `src/Operations/SnapshotMemoryBudget.php`
- `src/Operations/StreamBackupRotation.php`
- `src/Operations/StreamSnapshot.php`
- `src/ServiceWorkbench/DatasetComparison.php`
- `src/ServiceWorkbench/DatasetComparisonStore.php`

Перед переносом каждого модуля требуется проверить его использование, зависимости, совместимость с новой архитектурой, ACL, финансовые инварианты, существующую реализацию и тесты. 5798 исторических evidence-файлов не следует без разбора переносить в рабочее дерево.

## Что ещё не выполнено
1. Провести семантическую и зависимостную сверку 12 исходных модулей и 252 исторических тестов; переносить только обоснованные изменения через PR и CI.
2. В GitHub Settings вручную сменить default branch с `main` на `AIVisiory.com_work_last` (текущее значение `main`); затем проверить настройки Codex Cloud.
3. Не удалять другие ветки до подтверждения сохранения нужных изменений, ссылок и результатов тестирования.
4. Реальная сквозная приёмка 35 сервисов и 349 SEO-факторов: input → алгоритм → evidence → рекомендации → сохранение → PDF → история → повторный анализ; фактор не сертифицировать без измерений.
5. Полная проверка wallet QUOTE→CONFIRM→RESERVE→RUN→CHARGE→RELEASE, конкурентных транзакций, идемпотентности, отказов и восстановления.
6. Отдельная разрешённая пользователем интеграционная приёмка внешних API (Groq, GSC, GA4, DataForSEO, PayPal) с реальными ключами, ограничениями и расходами; offline CI не заменяет её.
7. Проверить браузерные EN/RU/UA сценарии, дизайн v8.13, права tenant/ACL, миграции MySQL и продакшн-развёртывание.

## Ограничения
Сохранять PHP 8.x/MySQL/PDO/Apache/Bootstrap 5.3/vanilla JS, утверждённый дизайн v8.13, EN/RU/UA, 35 сервисов и 349 факторов, модель wallet pay-as-you-go. Не выдавать мок-тесты за живую интеграцию, не отключать падающие тесты, не подключать реальные API без разрешения.
