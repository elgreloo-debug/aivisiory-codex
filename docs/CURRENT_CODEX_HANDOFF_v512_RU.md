# Текущий handoff AIVisiory для Codex — v512

Дата статической проверки: 2026-10-29. Цель сборки — передать Codex полный источник без старых ZIP-дубликатов и с одним актуальным указателем статуса.

## Вердикт

Проект **не подтверждён как полностью соответствующий требованиям и не готов к запуску клиентам**. Пакет сохраняет требования и исходники, но текущая сквозная приёмка: 0/35 сервисов и 0/349 факторов. Архив — полный кодовый handoff, не production release.

## Что включено и сверено статически

- Сохранена исходная архитектура и полный код проекта: PHP, SQL, JS/CSS/assets, конфигурации, скрипты, тесты и проверочные артефакты.
- Сохранены неизменные обязательные промпты и утверждённый файл прототипа V8.13.
- Статический инвентарь: 2,400 файла, 741 PHP, 15 JS, 39 SQL, 35 сервисов и 349 факторов.
- Все найденные JSON-файлы успешно разобраны парсером; Python-файлы прошли AST-разбор; выявлено 0 файлов с типичными именами приватных ключей/локального `.env`.
- Список миграций: 001–032 и 039–045. Пропуск 033–038 сохранён и не заполнен фиктивными файлами.
- Дубликаты старых release ZIP из активной папки `deliverables/` вынесены из чистой сборки в соседний каталог `AIVisiory_pre_v512_archives/`, чтобы сохранить историю и не спутать Codex старым архивом.

Файл v8.13 находится в `docs/design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html`; SHA-256 совпадает с предоставленной эталонной копией. Это доказывает целостность файла, но не визуальное совпадение готового сайта.

## Ограничения аудита

В среде отсутствуют `php` и `mysql`; поэтому 741 PHP-файл не прошёл `php -l`, PHP-тесты не запускались, миграции не применялись. Не были запущены Apache, phpMyAdmin, HTTP/browser сценарии и production-like окружение. JavaScript-синтаксис, UI и accessibility не принимались. Эта статическая проверка выявляет ошибки формата некоторых артефактов, но не доказывает отсутствие логических, runtime, security, SQL или финансовых дефектов.

## Важные известные пробелы

1. 349 факторов не сверены содержательно по каждому источнику, алгоритму, доказательству, рекомендации, persistence, UI, recheck, ACL и цене.
2. 35 сервисов не приняты сквозно; вложенные output/error/timeout ветви не все уточнены и не имеют принятых реальных примеров.
3. Workbench не связан подтверждённым report-to-billable-job путём; нет подтверждённых цен/себестоимости для безопасного dispatch.
4. Остались непроверенные форматы импортов, общий HTML extraction pipeline, единый evidence/history/PDF путь, рекомендации и методики score.
5. Не приняты безопасность, wallet/ledger конкуренция, миграции/restore, локализация и доступность в браузере, визуальное сравнение с V8.13 и операционная готовность.

Подробные источники: `docs/FULL_DEEP_AUDIT_v512_RU.md`, `docs/REMAINING_TO_LAUNCH_v512_RU.md`, `docs/MANDATORY_PROMPT_COMPLIANCE.md`, `verification/v512/audit_summary.json`.

## Archive contents and cleanup

The ZIP contains the full source tree, required prompts, migrations, tests, scripts, current v512 report/matrices and historical verification records. It excludes the old `deliverables/` ZIP collection; those unchanged v479-v492 packages were moved to the sibling `AIVisiory_pre_v512_archives/` folder for archival reference. No source migrations, application modules, required prompts, tests or verification history were deleted. Current top-level instructions point to v512 only.
