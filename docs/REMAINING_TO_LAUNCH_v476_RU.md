# Осталось до тестовой приемки и запуска — v476

## Можно продолжить разрабатывать без внешних подключений
1. Спроектировать entity/platform/location input для AI mentions и затем связать его с DataForSEO агрегатами, не выдавая это за user prompt execution.
2. Завершить API-to-service normalizers и service result mapping для оставшихся сервисов; текущие мок-пути охватывают только 3 DataForSEO сервисных сценария, PageSpeed result и GSC/GA4 normalization.
3. Закончить tenant-scoped persistence/recheck и единый клиентский экран для каждого результата.
4. Закончить PayPal ledger/webhook processing код за отключенным feature gate, не выполнять sandbox запросы.
5. Доделать перечисленные в прежних audit client/admin gaps: подробные отчеты, project/client management, settings, support inbox, notifications, pricing controls.

## Codex verification phase (не запускалась в v476)
6. Выполнить lint и имеющиеся suites; написать/запустить контрактные cases для success, empty, malformed, 429, 5xx, timeout, bad cost, wrong subject/task echo, duplicate event.
7. Проверить PHP 8.x + MySQL 8.x/PDO MySQL, все миграции без создания 033–038, транзакции и persistence.
8. Безопасность: HTTP auth/RBAC/CSRF/IDOR/SSRF/OAuth state, tenant isolation, jobs/admin, API errors.
9. Финансы: preview → reserve → execute → settle/release/refund, конкурентность, идемпотентность, ledger reconciliation, $10 minimum, актуальная 70% target margin.
10. Пройти полный цикл каждого из 35 сервисов и индивидуально заполнить 349 факторов PASS/FAIL/BLOCKED. Сейчас 0/349 certified.
11. Браузерная приемка public site/client cabinet/admin EN/RU/UA, responsive, exports/forms/a11y и V8.13 parity.
12. Production hardening: secrets, HTTPS, backup/restore, monitoring, rollback, legal/service terms.

Новые offline adapter methods не вызывают API и не списывают средства, но сами не являются проверенными тестами. Тестирование остается для Codex-фазы. Не подключать live интеграции, OAuth клиентов и PayPal sandbox/live без отдельного разрешения.
