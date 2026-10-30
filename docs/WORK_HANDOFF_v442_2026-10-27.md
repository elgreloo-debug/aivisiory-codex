# AIVisiory v442 — Work handoff / передача в Work

**Статус: DEVELOPMENT, НЕ PRODUCTION READY.** Основа — пользовательская сборка v441; это не утверждение, что независимая Library v437 была сравнена. Изменения v442: только подготовка передачи, повторные тесты и документация; рабочие алгоритмы и V8.13 не менялись.

## Входные условия
- PHP 8.x, DOM, mbstring, PDO MySQL, Apache/XAMPP, MySQL через phpMyAdmin; проверить фактическую версию сервера.
- EN/RU/UA, V8.13, 35 сервисов, 349 факторов A–P, wallet USD pay-as-you-go, min $10, 70% целевая маржа.
- Не включать реальный Groq/Claude/DataForSEO/GSC/GA4/PayPal без нового явного согласования пользователя; сначала mocks и sandbox-план.
- Не вводить ключи в чат, репозиторий, архив, отчёты или тестовые логи.

## Последовательность в Work
1. Распаковать в отдельную рабочую папку, сохранить SHA256 архива; не перезаписывать исходник до сравнения.
2. Проверить `php -v`, `php -m`, MySQL server/version, `php -l`, переменные окружения без печати секретов.
3. Запустить `python3 scripts/work_acceptance_v430.py`, `python3 scripts/work_readiness_gate_v412.py`, `python3 scripts/service_readiness_v429.py` и `python3 scripts/work_handoff_gate_v442.py`.
4. Поднять локальный Apache/PHP/MySQL в тестовом окружении; создать ОТДЕЛЬНУЮ тестовую БД; миграции только после dry-run и backup. Не применять к production.
5. Тесты регистрации, авторизации, RBAC, CSRF, IDOR (перекрёстные user_id/project_id), reset, логирования и rate limit.
6. Wallet: reserve/charge/release, идемпотентность, двойные webhook, параллельные транзакции, rollback, сверка ledger и баланса; реальные платежи не выполнять.
7. 35 сервисов: положительный/негативный/oversize, кэш, лимиты, ошибки провайдеров, доступ, биллинг и результат. Довести 17 BLOCKED до воспроизводимых PASS или FAIL.
8. 349 факторов: реальный HTML -> парсер -> нормализованные сигналы -> evidence -> scoring -> recommendation -> сохранение -> UI -> recheck. Отсутствие данных = NOT_MEASURED, не OBSERVED.
9. Браузерные E2E в EN/RU/UA и mobile; сравнить с утверждённым V8.13, не менять эталон.
10. PDF, cron/queues, backup/restore, audit logs, конфигурация production, smoke; после исправлений полный повтор тестов и обновление матрицы.
11. Только после отдельного разрешения — sandbox/live интеграции API, OAuth и PayPal; секреты через защищённые переменные окружения.
12. Сформировать отчёт с фактическими PASS/FAIL/BLOCKED, исправлениями и новым ZIP; production gate оставить закрытым до подтверждения всех P0.

## Доказательства и ограничения
- `verification/v442/` — результаты повторного локального запуска; `verification/v441/` — сценарии предыдущего этапа.
- `docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt` — обязательный текст; `docs/MANDATORY_PROMPT_COMPLIANCE.md` — правила соответствия.
- Текущий автономный PHP не содержит DOM, mbstring, pdo_mysql. MySQL, браузер, платежи и внешние API здесь не проверены.
- Реестр 349 факторов не означает сертификацию 349 сквозных цепочек.
- Удалять исторические файлы только после проверки зависимостей; baseline V8.13 сохранять неизменным.
