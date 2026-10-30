# Сохранение функциональности v513

До изменений: verification/v513/baseline_inventory.json. Полная file-by-file таблица: verification/v513/FUNCTIONAL_PRESERVATION_FILES_v513.csv; текущие routes/pages/providers/SQL: inventory-current.json. Hash-preservation не считается functional PASS.

| Было | Изменено | Стало | Проверено |
|---|---|---|---|
| 35 service IDs, keyword rows ломали workflow | Добавлена совместимая imported-keyword ветвь | Все 35 ID сохранены, URL/topic path тоже доступен | 35 bounded pipelines, HTTP/PDO и browser reads |
| 349 canonical rows, полный report не сохранялся | Размерный cap и exact URL SQL binding | Все 349 rows/evidence/recommendations roundtrip | actual MySQL, 349 comparisons; full factor E2E NOT_RUN |
| V8.13 только как источник; другая главная | ApprovedHome + localized fragments/runtime JS/CSS | Реальные links, все прежние home sections/tool links сохранены | 12 screenshots, mobile/locale/navigation browser |
| Разные text extraction rules | Один versioned static extractor | Общие text/scope/hash для single/PageSet/local paths | Hidden/ambiguous/inline cases и regressions |
| Admin crumbs с ?lang ломались | Узкий query allowlist | Локализованные breadcrumbs без разрешения произвольных query | unit + TOTP/admin/support HTTP |
| Google/Groq код и запрещённые реальные calls | Pure planning и порядок preflight validation | Интеграции сохранены, approval gate не снят | PKCE/isolation/replay/transport boundary tests |
| SQL 001–032,039–045 | SQL не изменён | Пробел сохранён, фиктивных migrations нет | Clean/repeat/schema/restore |
| Кошелёк/USD/$10/70% target | Реальные цены не добавлены | Денежная политика сохранена, live payment не активирован | Wallet/concurrency/reconciliation/mocks |
| Исторические audits и prompts | Новые current docs и v513 evidence | Original historical evidence сохранены; старые current docs скопированы в history | Manifest/hash checks |

Ни один сервис, route, исходная спецификация, SQL migration или approved prototype не удалён. Новый сохранённый файл не считается доказательством полезности всех его функций.
