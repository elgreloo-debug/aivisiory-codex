# Readiness Apache и сохранения PHP-сессии

Локальный этап 16 ноября 2026: **4/4**, не полная приёмка сервисов или production rollout. [Receipt](../verification/web-session-readiness-2026-11-16/receipt.json).

Старый `DB_READY` + HTTP200 страницы входа давал ложную готовность: при полном `/tmp` PHP генерировал CSRF, но не сохранял новую сессию. Два запроса с одной cookie возвращали разные токены. Baseline сохранён как ожидаемый FAIL; критерии не ослаблялись.

Base Compose и pilot overlay теперь используют `php scripts/web_ready.php` из `/var/www/html`:

- DB connection и `SELECT 1`.
- Два HTTP200 GET на фиксированный `http://127.0.0.1/aivisiory/login?lang=en` с cookie engine только в памяти libcurl.
- Валидный CSRF64hex и совпадение токена между запросами.
- Только `WEB_READY` в stdout/exit0 или `WEB_NOT_READY` в stderr/exit1. Внутренние ошибки, HTML, cookies и токены не печатаются.
- Без proxy/redirects; connect timeout1s, total timeout2s **каждого HTTP-запроса**, response≤64KiB. Это не общий deadline для DB; Docker health timeout10s ограничивает процесс снаружи.

В собственном временном Apache с tmpfs128MiB воспроизведены full→отказ readiness→удаление только собственного файла→готовность и стабильный CSRF. Дополнительно проверены отсутствие расширений, неверная DB-конфигурация, недоступный Apache; base/overlay health и негативные изменения policy. DB/operations/queue и чтение463 runtime-исходников исправны. Обычный auth workspace/report/replay smoke остаётся частью адресного профиля.

Тестовая CLI-оснастка требует явный drill opt-in и точно свой tmpfs128MiB/noexec. В Docker STDIO `stream_set_timeout` не поддерживается: hold ограничен nonblocking чтением и monotonic deadline≤20s; silent-controller тест использует1s и открытый stdin. При release/EOF/deadline удаляется только её случайный файл. Это механизм теста, а не продуктовая очистка данных.

Новая health делает обычные анонимные PHP-сессии на стороне Apache, как страница входа; отдельного cookiejar/token файла нет. Частота15s может создавать session-файлы: retention/GC и inode monitoring остаются открыты. Проверка не исправляет пользовательский UX при ENOSPC и не доказывает отсутствие других ошибок writable storage.

Не приняты этим этапом: login с реальными credentials, все схемы/миграции/сервисы, inode exhaustion и low-watermark monitoring, максимальные uploads/reports, session retention, persistent/MySQL disk, HTTP CPU deadline/DB-loss, TLS/reverse proxy, Safari/screen-reader/PDF-UA и эксплуатационный SLA. Health в Compose не является restart-политикой при unhealthy.

Действующие контейнеры не перезапускались; конфигурация — кандидат. Production, реальные API и списания выключены. Полная приёмка **0/35 и0/349**, пилот **NO_GO**.

Последующее расширение: [ранний bytes/inode preflight](WEB_TEMP_STORAGE_RU.md) теперь проверяет LOW/UNKNOWN до DB/HTTP. Сохранённый receipt этого документа описывает предыдущую версию;новые runtime hashes — в receipt storage-signal.
