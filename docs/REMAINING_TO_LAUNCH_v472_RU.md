# Осталось до запуска AIVisiory для клиентов — v472

Работы сгруппированы по зависимостям. Следующий технический блокирующий шаг — запуск отдельной среды с настоящим Oracle MySQL 8, phpMyAdmin, Apache и браузером; локальная sandbox-среда не разрешает обязательные сокеты и не имеет Docker daemon.

## P0 — до любых платящих клиентов

1. Поднять воспроизводимую изолированную среду на XAMPP/Windows или Docker-хосте: Oracle MySQL, phpMyAdmin, PHP с нужными расширениями, Apache и Chromium. Не подключать production БД.
2. На чистой disposable MySQL применить миграции, повторить запуск, проверить FK/unique/index/transactions и rollback/restore. Исследовать отсутствующие 033–038 по истории, не добавлять фиктивные файлы.
3. Пройти authenticated HTTP security сценарии с двумя пользователями: сессии, RBAC, CSRF, IDOR, SQLi, XSS, SSRF, uploads, queues, admin, exports и project isolation; исправлять каждый подтверждённый дефект.
4. Проверить кошелёк на MySQL: QUOTE → RESERVE → RUN → CHARGE → RELEASE, повторные и конкурентные события, idempotency, refunds, budgets, rounding, reconciliation и себестоимость. Сохранить $10 minimum top-up; подтвердить, достижима ли 70% маржа.
5. Для каждого из 35 сервисов завершить браузерный цикл: вход → расчёт цены → запуск → evidence → рекомендация → сохранение → UI → исправление → recheck.
6. Для каждого из 349 факторов документировать применимость, источник/период/качество, алгоритм, доказательство, ограничения, оценку, сохранение, клиентский вывод, action, repeat-check, ACL и стоимость. Обновить матрицу PASS/FAIL/BLOCKED по фактическим прогонам.
7. Сохранить один интерфейс EN/RU/UA; проверить public site, dashboard, admin, mobile, accessibility, SEO маршрутов и визуальное соответствие утверждённому прототипу V8.13.

## P1 — перед широким публичным запуском

8. Проверить Apache HTTPS/configuration, backup/restore, migrations/rollback, cron/queue workers, monitoring/health checks, rate limits, timeouts/retries, caching/dedup и resource caps.
9. Выполнить ограниченные load tests 1/10/50/100 пользователей в тестовой среде и измерить latency, errors, locks, memory, CPU, queue completion и cost.
10. Закрыть незавершённые административные маршруты/локализацию и полные клиентские empty/error/loading states.
11. Сделать release security review и повторить регрессию всего затронутого функционала.

## P2 — перед масштабированием продукта

12. После закрытия P0 провести клиентские интервью и узкий пилот; измерить time-to-value, понимание рекомендаций, долю исправлений и rechecks, повторное использование, себестоимость и готовность платить.
13. При отдельном разрешении владельца провести sandbox acceptance Groq/Claude/DataForSEO/Google OAuth/GSC/GA4/PayPal. До этого реальных вызовов и платежей не выполнять.
14. Финализировать цены, unit economics, поддержку, инцидентный процесс и production release checklist по результатам пилота.

**Сейчас:** локальные PHP/fixture проверки проходят, но 0/349 факторов имеют full E2E сертификацию; production-ready статус запрещён. См. `docs/FULL_AUDIT_v472_RU.md` и `verification/v472/`.
