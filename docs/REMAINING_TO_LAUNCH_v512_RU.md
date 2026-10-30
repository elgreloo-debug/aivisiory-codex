# Остаток работ до клиентского запуска — v512

Выполнять в изолированном стенде; внешние интеграции и реальные списания не включать без отдельного разрешения.

## P0 — обязательные блокеры

1. Утвердить коммерческие решения: включённые сервисы, цены, себестоимость/TTL/markup, возвраты, $10 minimum top-up и целевую маржу 70%.
2. Поднять PHP 8.x + DOM/mbstring/PDO MySQL, MySQL 8, Apache и phpMyAdmin/XAMPP; выполнить clean migration apply, повторный apply, ограничения и backup/restore для имеющихся миграций 001–032, 039–045. Разрыв 033–038 исследовать по истории, не заполнять заглушками.
3. Запустить PHP/JS/static regressions и устранить подтверждённые ошибки после каждой правки.
4. Принять HTTP безопасность: auth/session, CSRF, RBAC, IDOR, SQLi, XSS, user/project isolation, exports, admin routes, Table API, queues/workers.
5. Принять финансовый путь quote/reserve/run/charge/release/cancel/refund/replay, concurrency/race, rounding, caps, idempotency, ledger reconciliation и себестоимость.
6. Реализовать и принять связку Workbench report → billable job, сохраняя запрет на dispatch при неподтверждённой цене.
7. Сквозно принять все 35 сервисов: вход → алгоритм → provenance/evidence → рекомендации → persistence/read → client UI/PDF → ACL → recheck, включая пустые и ошибочные состояния.
8. Содержательно разобрать, затем сквозно принять все 349 факторов; `NOT_MEASURED` где нет источника. Не ставить PASS по классу, ID-ссылке или общей эвристике.
9. Принять все импортные форматы на fixtures и разрешённых данных, включая GSC/GA4/SERP, cross-page наборы, единицы, даты, дубликаты, лимиты и provenance.
10. Свести/принять общий HTML evidence extraction для единичной страницы и PageSet; сравнить одинаковые inputs.
11. Принимать unified evidence, recommendations, score/readiness, report history, comparison, recheck и PDF; отсутствие новых данных не равно исправлению.
12. Провести браузерную EN/RU/UA parity, keyboard/focus/screen-reader status, responsive/mobile, публичные формы, кабинет и админку; сравнить сайт с оригинальным V8.13 и сохранить evidence.

## P1 — production readiness

13. Проверить provider fail-closed, секреты, TLS, quotas, cache/dedup/retry/timeout, resource limits и отключённые состояния; реальные integrations только после отдельного разрешения.
14. Настроить worker/cron, health, мониторинг/alerts, backup/restore и rollback runbooks на production-like среде.
15. Выполнить полный release regression, выпустить свежие acceptance matrices/evidence, закрыть критические блокеры и только затем провести go/no-go.

## Текущий baseline

- Факторы: 349 в спецификации/конфигурации; 0/349 приняты end-to-end.
- Сервисы: 35; 0/35 приняты end-to-end.
- Миграции: 001–032, 039–045; 033–038 отсутствуют.
- Цены/cost basis: не подтверждены для безопасного оплачиваемого dispatch.
- Текущая среда: нет PHP и MySQL CLI, поэтому runtime-проверки не выполнены.
- Готовность: **NOT READY FOR CLIENTS**.
