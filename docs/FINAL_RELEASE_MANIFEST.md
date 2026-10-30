# Manifest v513

Полный проект выпускается как AIVisiory_v513.zip с SHA-256 sidecar. Внутри — существующие исходники, SQL, public assets/locales, обязательные неизменные prompts и approved V8.13, тесты/скрипты/конфигурации, исторические verification и новый v513 evidence. Решение production: NO-GO.

Перед упаковкой проверяются SHA исходников требований, 35 уникальных services, 349 уникальных factors, 39 SQL; разбираются JSON/Python, lint всех PHP и проверяется ZIP integrity. Точные результаты/список файлов/хэши сохраняются в verification/v513/release-checks.json и FILE_MANIFEST_v513.json; перечень изменённых исходных файлов — CHANGED_FILES_v513.json и отдельный patch рядом с ZIP. Исходный v512 ZIP остаётся неизменным вне release.

Исключения только для генерируемых/локальных данных:

- .local/, .env, *.local.env: локальные test credentials, никогда не распространяются.
- __pycache__/ и *.pyc: сгенерированный Python bytecode; исходные .py сохранены, приложение не импортирует эти cache paths как обязательные данные.
- verification/v513/prototype-rendered.json: временный браузерный export для builder. Исходный V8.13 и готовые localized fragments сохранены; export воспроизводится scripts/export_approved_home_v513.py в browser-контейнере, затем scripts/build_approved_home_v513.py (tooling Selenium/lxml).
- Вложенные deliverables/ZIP не добавлялись к исходному проекту; внешние резервные/новые архивы не вкладываются сами в себя.

Исторические отчёты не удалены и не переписаны результатами v513; previous current docs сохранены в docs/history/v512-before-v513. Никакие функции/миграции/сервисы/исходные спецификации не исключались по возрасту. Логи тестов содержат только DEMO scopes/IDs и результаты, не runtime secret values. Snapshot/публикация/свежая задача не считаются проверенными по самому факту создания ZIP.
