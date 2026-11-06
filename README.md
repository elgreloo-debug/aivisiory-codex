# AIVisiory

Локальный PHP 8 / MySQL / Apache проект: единый интерфейс, EN/RU/UA, 35 сервисов и реестр 349 факторов. Composer и Node не являются зависимостями продукта.

Начинайте с [текущего состояния](docs/CURRENT_STATUS_RU.md), [очереди](docs/EXECUTION_QUEUE_RU.md) и [правил работы](AGENTS.md). Операционные команды: [локальные операции](docs/OPERATIONS_CURRENT_RU.md), [восстановление](docs/RESTORE_RUNBOOK_2026_11_06_RU.md). Статусы документации определены в `config/documentation_index.json`; исторические отчёты не заменяют текущие инструкции.

Локальное окружение: `bash scripts/cloud_dev_v513.sh install|up`. Перед запуском изучите операции и приватную конфигурацию `.local/`; не выводите секреты и не добавляйте их в Git. Целевые PHP-проверки: `python3 scripts/run_php_unit_with_environment_report.py --only tests/<сценарий>.php --out verification/<новый-файл>.json`. Полный прогон запускается по необходимости, исторические результаты не перезаписываются.

Текущее ограничение: внешние API/OAuth, реальные платежи и production не активированы. Полная приёмка остаётся 0/35 сервисов и 0/349 факторов; 142 фактора имеют ограниченные независимые доказательства, 207 ещё не доказаны. Это не готовый публичный релиз.

Неизменяемые требования: `docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt`, `docs/FINAL_MASTER_PROMPT_2026-10-28_SOURCE.txt`; утверждённый дизайн — `docs/design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html`. Полный план владельца: `docs/USER_WORK_PLAN_RU.md`.
