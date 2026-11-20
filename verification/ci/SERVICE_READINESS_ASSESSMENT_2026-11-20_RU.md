# AIVisiory.com — аудит полноты тестирования и реальной готовности (2026-11-20)

Проверенный HEAD: `53e4173cc717ea2bec5ad3f5cdb532bdfdc26065`. Каноническая ветка `AIVisiory.com_work_last`.

## Прямые результаты CI на HEAD
- Actions 44731188990: Autonomous PHP contracts — SUCCESS (php-contracts).
- Actions 44731189067: Offline audit regression — SUCCESS; jobs: tenant-scope-mysql, wallet-mysql-integration, import-mysql-integration, immutable-evidence-gate, offline-regression, p05-disposable-mysql — все SUCCESS.
- Пройдены bounded checks, включая PHP lint, P05 oracles, wallet reservation/idempotency, tenant isolation, import replay/rollback и inventory 35/349.
- Эти проверки не эквивалентны полной live/production сертификации.

## Существующая расширенная evidence v520
- `verification/v520/gates.json`: 10 зарегистрированных команд, exit_code=0.
- `verification/v520/final-checks.json`: 12 зарегистрированных команд, exit_code=0.
- `verification/v520/release-checks.json`: static/integrity only, 35 services, 349 factors, 42 migrations, immutable hashes; наличие и lint не доказывают бизнес-семантику.
- `docs/AUDIT_v520_RU.md`: исторический локальный стенд — 415 root PHP suites PASS, 51 MySQL import checks, 70 HTTP checks, 246 Chromium/Apache/MySQL checks. Это сохранённые receipts, **не повторный запуск на HEAD**.

## Текущий доказанный уровень готовности
- Все 35 сервисов присутствуют в реестре и проходят ограниченные локальные пути; **полностью сертифицированы 0/35**.
- Все 349 факторов присутствуют; 58 имеют ограниченные независимые наблюдения, 291 не имеют; **полностью сертифицированы 0/349**.
- MySQL/PHP локальные сценарии имеют частичное успешное покрытие, но не полный per-service oracle, E2E и adversarial corpus.
- Внешние API, OAuth scopes/revocation, реальные расходы, PayPal sandbox/live, provider refunds, production deployment — **NOT_ACCEPTED**.
- UI EN/RU/UA и PDF имеют частичные браузерные/текстовые проверки, но не все сервисы, visual/accessibility и реальные end-to-end потоки.
- Ключевые пределы v520: браузерный native JSON <=16 MiB, 50k строк/32MiB canonical data, 500 строк/512KiB batch; 32MiB край и >16MiB streaming не испытаны/не реализованы.

## Порядок для полной сертификации
1. Для каждого из 35 сервисов завести независимые expected-result fixtures и покрыть success/empty/invalid/timeout/limit/error, provenance/freshness, ACL, persist/history/replay, UI/PDF, реальную себестоимость и billing.
2. Для каждого из 349 факторов связать requirement ID, исходный источник, единицы, алгоритм, ожидаемый результат, evidence, recommendation, recheck и PDF; `NOT_MEASURED` не повышать до PASS без измерения.
3. Закрыть сначала один пилотный сервис полностью по всем автономным критериям, затем применять тот же gate к остальным.
4. Расширить wallet MySQL concurrency/failure/recovery и провести PayPal sandbox acceptance по отдельному разрешению.
5. Провести live-provider acceptance по отдельному разрешению с лимитами расходов, scopes, timeout/retry/revocation.
6. Выполнить полную browser/security/backup/restore/load/production проверку на целевой среде.

**Решение:** GO для продолжения разработки на `AIVisiory.com_work_last`; NO-GO для коммерческого запуска. Нельзя объявлять 100% готовность по числу зелёных CI jobs.
