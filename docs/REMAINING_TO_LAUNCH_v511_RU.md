# Порядок завершения до клиентского запуска — v511

Все проверки ниже остаются неисполненными. Запускать последовательно на изолированной среде, не на production.

## P0 — блокеры запуска

1. Утвердить включённые сервисы, внешний provider список, цены, $10 минимальное пополнение, правила возврата и целевую маржу 70%; подтвердить себестоимость/TTL/markup по реальным источникам.
2. Поднять disposable MySQL Server 8.x + phpMyAdmin + Apache + PHP 8.x с DOM, mbstring, PDO MySQL. Снять чистый снимок, применить миграции 001–032 и 039–045 в их порядке; не создавать 033–038; проверить повторный apply и restore.
3. Запустить все тесты/lint/static checks и исправить ошибки; после каждой правки сделать нужную регрессию.
4. Пройти реальные HTTP security tests: auth/session/CSRF/RBAC/IDOR/SQLi/XSS, tenant/user/project isolation, admin, report/history/export, queue/workers/table API. Использовать разные учётные записи и проекты.
5. Принять финансовый цикл quote/reserve/run/charge/release/cancel/refund/replay, race/parallel transactions, rounding, ledger reconciliation, budget caps and margin. До этого реальный dispatch выключен.
6. Связать Workbench report с однозначным billable job flow, определить input snapshot, cost quote and actual-unit settlement. Это ещё не реализовано как report-to-job linkage. Не допускать списания при неverified цене или неработающем signing secret.
7. Полностью принять все 35 сервисов по contract success/empty/error/timeout, evidence, persistence/read, authorization, recheck and price. Сейчас 0/35 accepted.
8. Завершить ручную содержательную сверку всех 349 факторов: каждый source, algorithm, applicability, evidence, recommendation, persistence, UI, recheck, ACL, cost and missing-source semantics. Затем сквозная приёмка; сейчас 0/349.
9. Принять GSC/GA4/SERP/cross-page JSON/CSV fixtures и разрешённые импорты; подтвердить датировки, валюты/units, duplicates, bounds, provenance, PDF/client view. Внешние вызовы до разрешения запрещены.
10. Вынести единое HTML evidence extraction/DTO между local page, bundle and PageSet; сравнить одинаковые HTML inputs и зафиксировать версии/ограничения.
11. Принять evidence/recommendation/score/history/PDF полные циклы; отделить readiness от measured outcome; отсутствующие данные не трактовать как исправление.
12. Пройти EN/RU/UA браузерную parity, ошибки, mobile, keyboard, focus, status announcement and accessibility checks. Сравнить публичный сайт с оригинальным V8.13 прототипом и сохранить screenshots/evidence.

## P1 — production operations

13. Проверить provider/SMTP/OAuth/PayPal/worker disabled states, secrets, TLS, rate/resource limits, deduplication/cache/retries/timeouts, logs and health endpoints. Реальные сторонние интеграции включать только с отдельным разрешением и sandbox.
14. Настроить monitored worker/cron, backup/restore runbook, deployment rollback, alerts and incident recovery.
15. Финальная регрессия по release candidate, сверка миграций/assets/config, сборка чистого архива, release evidence, go/no-go и развёртывание под контролем владельца.

## Текущий статус v511

- Новые изменения: `FIXED_UNVERIFIED`.
- Test cases: 524 `NOT_RUN`.
- Сервисы: 0/35 accepted.
- Факторы: 0/349 accepted; 132 exact ID mentions в исходниках — только статические подсказки, 217 не найдены.
- Billing prices: 0 configured; paid dispatch disabled.
- Production: **NOT READY FOR CLIENTS**.
