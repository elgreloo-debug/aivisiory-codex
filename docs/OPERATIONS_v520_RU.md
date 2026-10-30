# Эксплуатация v520

Базовая установка, очереди, backup иexpiry: OPERATIONS_v519_RU.md. НовыхSQL-миграций нет; всего42 с сохранённым пропуском033–038.

- `/batch-imports`: CSV, канонический JSON и supplied Google JSON. Оболочка native: provider=google_gsc/google_ga4, period, request_context, response. Нужны поддержанные dimensions/headers; голый API response без контекста не дополняется выдуманными данными.
- File change вызывает защищённый inspect без загрузки всех строк и автозаполняет параметры. Это не Google API probe. Header≤64KiB, source context≤16KiB; общий файл вUI≤16MiB.
- В native manifest фиксируются adapter version/header digest/expected file rows. Каждый пакет должен соответствовать manifest. Нельзя смешивать canonical/CSV с native или завершать файл до всех declared rows.
- rowCount относится ко всему файлу. Больший provider total отмечает неполноту; меньший отвергается. Sampling, thresholding иdata loss не повышают complete. Конфликт timezone отвергается. Неполный/неизвестный контекст нельзя выдать за сопоставимый.
- Новые сессии используют reader200kB с запасом подescaping/header; legacyv519 без_reader сохраняют400kB. Не редактировать persisted metadata/hash вручную. Смена workbench/batch version наv520 требует нового анализа длястарого paid prepare; старые отчёты остаются читаемыми.
- Размеры/квоты,TTL/cancel,гарантии atomic replay/dedup иtrusted CLI expire_batch_imports.php остаются прежними. Cron не устанавливался. Reports сохраняют агрегаты/20 preview rows, не полный файл.
- Аудит: run_increment_v520.py внутриrunner; browser: bash scripts/run_browser_audit_v520.sh; final: check_final_v520.py внутриrunner. Developer tests: node tests/batch_import_reader_v519.js и node tests/native_batch_reader_v520.js. Node не нужен продукту.
- Не удалять .local, исходники, старые архивы иMySQL volume. Cleanup_failed_http_v520.php разрешён только дляизолированной тестовойБД и удаляет лишь fixtures сmatching synthetic tag/native-batch-v520; не использовать какproduction cleanup.

Production/API/OAuth/PayPal/коммерческие цены не включены. Полный отчёт и оставшиеся задачи:AUDIT_v520_RU.md.
