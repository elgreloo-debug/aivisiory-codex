# Что осталось до запуска клиентов — код v503, проверки v492

**Решение: NOT READY FOR CLIENTS.** v501 добавляет профильные поля Workbench и первоначальные контракты; v502 усиливает CSV-нормализацию; v503 обновляет статические матрицы 349/35, draft IO-контракты, отображение доступных полей рекомендаций и статические ACL/cost/fail-closed/HTML политики. HTML пайплайны всё ещё не объединены. Код v493–v503 не тестировался; полный аудит v492 предшествует текущему коду.

Статический аудит пробелов: [аудит v499](STATIC_DEVELOPMENT_GAP_AUDIT_v499_RU.md). Сводка v503: [реализация v503](IMPLEMENTATION_v503_RU.md) и [предзапускные контракты](PRELAUNCH_CONTRACTS_v503_RU.md). Актуальные матрицы v503 содержат все 349 факторов и 35 сервисов; их acceptance остаётся BLOCKED/NOT_RUN и они не являются приёмкой.

## Обязательные работы

1. Сверить каждую строку v503 35-сервисной матрицы с фактическим runtime контрактом; затем выполнить source-to-client E2E приёмку. Сертификация: **0/35**.
2. Сверить точные source/algorithm/UI/persistence/ACL/cost/recheck связи по всем строкам v503 349-факторной матрицы; затем выполнить факторные acceptance. Сертификация: **0/349**.
3. Проверить финансовый цикл: расчёт цены, резервирование, списание/освобождение, возврат, идемпотентность, параллельные операции, бюджет, сверка и себестоимость.
4. Запустить отдельный MySQL 8 и проверить миграции, повторное применение и восстановление; выяснить историю пропусков 033–038 без добавления фиктивных миграций.
5. Провести безопасность и HTTP приемку на Apache/MySQL: сессии, RBAC, CSRF, IDOR, SQLi/XSS, изоляция пользователей, отчёты, экспорт, очереди и админские операции.
6. Проверить публичный сайт, кабинет и админку в браузере: EN/RU/UA, мобильные размеры, доступность и визуальное сравнение с V8.13; проверить DB-backed блог.
7. Завершить production-операции: TLS, секреты, мониторинг, резервное копирование, восстановление, workers/cron и runbook.
8. Применить явно задокументированный projects-only контракт `/api/tables/{dataset}` только после MySQL HTTP acceptance. Другие наборы запрещены до tenant/user/project ACL и output contract. Страница `/admin/paypal` показывает статус и ничего не подключает; реальную интеграцию выполнять только после отдельного разрешения.
9. Завершить точные input/output схемы всех 35 сервисов: v503 отмечает нереконсилированные nested поля, но не заменяет сверку с каждым runtime branch и реальными error/empty/timeout shape.
10. Объединить `LocalPageAnalyzer`, `LocalPageBundle`, `Executor` и `PageReportPipeline` на общем parser/evidence/version contract после регрессионной проверки.
11. Доделать service/factor traceability строка-за-строкой: candidate code touchpoints в матрице не означают точного пути реализации. Не закрывать external/cross-page факторы без требуемых источников.
12. Сверить evidence view, PDF, history, recommendation contracts, локализацию, keyboard/focus/status semantics и responsive UI в браузере с прототипом V8.13.
13. Продолжить service-specific import нормализаторы и сверить schema validation для GSC/GA4/backlink/SERP/PageSpeed/AI/cross-page envelopes; v502 покрывает ограниченные CSV-шаблоны, а не все JSON/import branches. Однозначно показывать DEMO и USER_IMPORTED.
14. Получить vendor/local cost basis, TTL и uncertainty по себестоимости; до этого quote catalog пуст для реальной экономики, платное списание выключено.
15. Полностью принять XAMPP/MySQL8/phpMyAdmin migration, backup/restore, worker/cron and recovery runbook.

## Текущий предел доказательств

Аудит v492 зафиксировал PHP 394/394, offline 26/26, 734 PHP-файла без lint-ошибок, 96 Python AST-файлов и 620 JSON-файлов без синтаксических ошибок, HTTP 75 PASS / 0 FAIL / 3 DB-blocked. Эти результаты предшествуют коду v493 и не проверяют новую страницу. Тесты v493 намеренно отложены по указанию пользователя.

[Описание разработки v503](IMPLEMENTATION_v503_RU.md) · [Контракты v503](PRELAUNCH_CONTRACTS_v503_RU.md) · [Описание разработки v502](IMPLEMENTATION_v502_RU.md) · [Импорт данных](SERVICE_IMPORT_CONTRACT_v501_RU.md) · [MySQL8/XAMPP setup v503](LOCAL_MYSQL8_PHPMyAdmin_SETUP_v503_RU.md) · [Полный аудит v492](IMPLEMENTATION_v492_RU.md) · [matrix 349](../verification/v503/FACTOR_349_TRACEABILITY_v503.csv) · [matrix 35](../verification/v503/SERVICE_35_TRACEABILITY_v503.csv) · [factor acceptance cases](../verification/v503/FACTOR_ACCEPTANCE_CASES_v503_NOT_RUN.csv) · [service acceptance cases](../verification/v503/SERVICE_ACCEPTANCE_CASES_v503_NOT_RUN.csv).
